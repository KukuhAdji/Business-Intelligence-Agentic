from __future__ import annotations

import json
import math
import time
from datetime import date, datetime, timedelta
from typing import Any

import numpy as np
import pandas as pd
import psycopg

from app.config import get_settings
from app.db import create_notification, fetch_business_rules, record_audit_log
from app.forecasting.nhits_model import (
    SeriesForecastOutput,
    forecast_series_nhits,
    get_pretrained_ensemble,
)
from app.integrations.outreach import dispatch_supplier_messages, generate_confirmation_token
from app.integrations.pdf_po import generate_po_pdf


def run_nhits_forecast_30d(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    horizon_days: int = 30,
    ingredient_ids: list[int] | None = None,
    triggered_by: int | None = None,
) -> dict[str, Any]:
    """Run pretrained N-HiTS Multi-Quantile 3-seed ensemble (30d rollout) and evaluate stock alerts."""
    started = time.perf_counter()
    settings = get_settings()
    model_dir = settings.resolved_model_dir()
    rules = fetch_business_rules(conn)
    default_lead = int(rules.get("default_lead_time_days", 2))

    # 1. Load confirmed reservations/events (WIB / Asia/Jakarta) for future event pax covariate.
    event_pax_map: dict[date, float] = {}
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT DATE(start_time AT TIME ZONE 'Asia/Jakarta') AS d, SUM(party_size) AS pax
            FROM reservations
            WHERE status IN ('awaiting_confirmation', 'confirmed', 'pending_approval')
              AND start_time >= NOW() - INTERVAL '90 days'
            GROUP BY DATE(start_time AT TIME ZONE 'Asia/Jakarta')
            """
        )
        for row in cur.fetchall():
            event_pax_map[row["d"]] = float(row["pax"] or 0.0)

    # 2. Load daily revenue time-series from Supabase PostgreSQL (grouped in Asia/Jakarta).
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT DATE(sold_at AT TIME ZONE 'Asia/Jakarta') AS d, SUM(total_idr) AS rev
            FROM sales_transactions
            WHERE sold_at >= NOW() - INTERVAL '180 days'
            GROUP BY DATE(sold_at AT TIME ZONE 'Asia/Jakarta')
            ORDER BY d ASC
            """
        )
        rev_rows = cur.fetchall()

    if not rev_rows:
        today = date.today()
        rev_dates = [today - timedelta(days=i) for i in range(14, 0, -1)]
        rev_vals = np.zeros(len(rev_dates), dtype=np.float32)
    else:
        df_rev = pd.DataFrame(rev_rows)
        df_rev["d"] = pd.to_datetime(df_rev["d"])
        full_idx = pd.date_range(df_rev["d"].min(), df_rev["d"].max(), freq="D")
        df_rev = df_rev.set_index("d").reindex(full_idx, fill_value=0.0)
        rev_dates = [d.date() for d in df_rev.index]
        rev_vals = df_rev["rev"].astype(float).to_numpy(dtype=np.float32)

    # 3. Load active ingredients and daily BOM consumption history.
    with conn.cursor() as cur:
        ing_sql = """
            SELECT i.id, i.sku, i.name, i.unit, i.current_stock, i.reorder_point,
                   i.unit_cost_idr, i.shelf_life_days, i.category,
                   i.preferred_supplier_id, i.fallback_supplier_id,
                   COALESCE(s.lead_time_days, %s) AS lead_time_days
            FROM ingredients i
            LEFT JOIN suppliers s ON s.id = i.preferred_supplier_id
            WHERE i.is_active = TRUE
        """
        params: list[Any] = [default_lead]
        if ingredient_ids:
            ing_sql += " AND i.id = ANY(%s)"
            params.append(ingredient_ids)
        ing_sql += " ORDER BY i.id ASC"
        cur.execute(ing_sql, params)
        ingredients = cur.fetchall()

        cur.execute(
            """
            SELECT rb.ingredient_id, DATE(st.sold_at AT TIME ZONE 'Asia/Jakarta') AS d,
                   SUM(st.quantity * rb.quantity_required) AS qty_used
            FROM sales_transactions st
            JOIN recipe_bom rb ON rb.menu_item_id = st.menu_item_id
            WHERE st.sold_at >= NOW() - INTERVAL '180 days'
            GROUP BY rb.ingredient_id, DATE(st.sold_at AT TIME ZONE 'Asia/Jakarta')
            ORDER BY d ASC
            """
        )
        bom_usage_rows = cur.fetchall()

    usage_by_ing: dict[int, dict[date, float]] = {}
    for r in bom_usage_rows:
        ing_id = int(r["ingredient_id"])
        usage_by_ing.setdefault(ing_id, {})[r["d"]] = float(r["qty_used"] or 0.0)

    # Always forecast full 30 days internally so 7d/14d/30d views & monthly stock alerts stay consistent.
    effective_horizon = max(30, int(horizon_days))

    ingredient_specs: list[dict[str, Any]] = []
    ing_by_id: dict[int, dict[str, Any]] = {}
    for ing in ingredients:
        ing_id = int(ing["id"])
        day_map = usage_by_ing.get(ing_id, {})
        if not day_map:
            continue
        ing_vals = np.asarray([day_map.get(d, 0.0) for d in rev_dates], dtype=np.float32)
        if float(np.sum(ing_vals)) <= 0.0:
            continue
        ing_by_id[ing_id] = ing
        ingredient_specs.append({
            "id": ing_id,
            "sku": str(ing["sku"]),
            "category": str(ing["category"]),
            "lead_time_days": max(1, int(ing["lead_time_days"] or default_lead)),
            "shelf_life_days": ing.get("shelf_life_days"),
            "unit_cost_idr": int(ing["unit_cost_idr"] or 0),
            "reorder_point": float(ing["reorder_point"] or 0.0),
            "values": ing_vals,
        })

    # 4. Run Pretrained NeuralForecast N-HiTS Ensemble from artifacts/models/ (fallback only if missing).
    ensemble = get_pretrained_ensemble(model_dir)
    using_pretrained = ensemble.is_ready()

    ing_forecasts: dict[int, SeriesForecastOutput] = {}
    if using_pretrained:
        rev_fc, ing_forecasts = ensemble.forecast_all(
            rev_dates=rev_dates,
            rev_values=rev_vals,
            ingredient_specs=ingredient_specs,
            horizon=effective_horizon,
            event_pax_map=event_pax_map,
        )
        model_used_label = rev_fc.model_used[:80]
        notes_text = (
            f"Inferensi model artefak terlatih {model_used_label} (horizon {effective_horizon} hari, "
            f"native h=14 + rollout rekursif, histori {rev_dates[0]}..{rev_dates[-1]} = {len(rev_dates)} hari)."
        )
    else:
        rev_fc = forecast_series_nhits(
            dates=rev_dates,
            values=rev_vals,
            horizon=effective_horizon,
            event_pax_map=event_pax_map,
            seed=42,
        )
        for spec in ingredient_specs:
            ing_id = int(spec["id"])
            ing_forecasts[ing_id] = forecast_series_nhits(
                dates=rev_dates,
                values=spec["values"],
                horizon=effective_horizon,
                event_pax_map=event_pax_map,
                seed=42 + ing_id,
            )
        model_used_label = "PyTorch N-HiTS Fallback [14,7,1]"
        notes_text = (
            f"Mode fallback scratch N-HiTS {effective_horizon} hari (artefak model belum tersedia, "
            f"{len(rev_dates)} hari transaksi Supabase)."
        )

    run_code = f"NHITS-{datetime.now().strftime('%Y%m%d-%H%M%S')}"
    with conn.cursor() as cur:
        cur.execute(
            """
            INSERT INTO forecast_runs
                (run_code, horizon_days, model_used, wape, mae, mape, confidence_status, status, triggered_by, notes, run_at, created_at, updated_at)
            VALUES
                (%s, %s, %s, %s, %s, %s, %s, 'completed', %s, %s, NOW(), NOW(), NOW())
            RETURNING id
            """,
            (
                run_code,
                effective_horizon,
                model_used_label,
                rev_fc.wape,
                rev_fc.mae,
                rev_fc.mape,
                rev_fc.confidence_status,
                triggered_by,
                notes_text,
            ),
        )
        forecast_run_id = int(cur.fetchone()["id"])

    # Collect all revenue + ingredient multi-quantile rows to bulk-insert in minimal round-trips.
    result_rows_to_insert: list[tuple[Any, ...]] = []
    for idx, fc_date in enumerate(rev_fc.dates):
        result_rows_to_insert.append(
            (
                forecast_run_id,
                "revenue",
                None,
                fc_date,
                float(rev_fc.q10[idx]),
                float(rev_fc.q50[idx]),
                float(rev_fc.q90[idx]),
                None,
                rev_fc.confidence_status,
            )
        )

    ing_forecast_count = 0
    for spec in ingredient_specs:
        ing_id = int(spec["id"])
        ing_fc = ing_forecasts.get(ing_id)
        if ing_fc is None:
            continue
        lead_days = max(1, int(spec["lead_time_days"]))

        # Dynamic ROP aligned with train_nhits_brise.ipynb & PRD Section 5.2
        lead_slice_q50 = float(np.sum(ing_fc.q50[:lead_days]))
        safety_stock = float(np.sum(np.maximum(0.0, ing_fc.q90[:lead_days] - ing_fc.q50[:lead_days]))) * 1.15
        avg_daily_q50 = float(np.mean(ing_fc.q50[:14]))
        rop_suggested = round(lead_slice_q50 + safety_stock + avg_daily_q50, 3)

        for idx, fc_date in enumerate(ing_fc.dates):
            result_rows_to_insert.append(
                (
                    forecast_run_id,
                    "ingredient",
                    ing_id,
                    fc_date,
                    float(ing_fc.q10[idx]),
                    float(ing_fc.q50[idx]),
                    float(ing_fc.q90[idx]),
                    rop_suggested,
                    ing_fc.confidence_status,
                )
            )
        ing_forecast_count += 1

    if result_rows_to_insert:
        chunk_size = 120
        with conn.cursor() as cur:
            for start in range(0, len(result_rows_to_insert), chunk_size):
                chunk = result_rows_to_insert[start : start + chunk_size]
                placeholders = ", ".join(
                    "(%s, %s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW())" for _ in chunk
                )
                flat_params: list[Any] = []
                for row_tuple in chunk:
                    flat_params.extend(row_tuple)
                cur.execute(
                    f"""
                    INSERT INTO forecast_results
                        (forecast_run_id, target_type, target_id, forecast_date, q10, q50, q90, rop_suggested, confidence_status, created_at, updated_at)
                    VALUES {placeholders}
                    """,
                    flat_params,
                )

    # 5. Trigger Supply Chain Agent alert evaluation (with deduplication & Reliability Gate).
    alert_summary = evaluate_stock_alerts_and_orders(
        conn,
        forecast_run_id=forecast_run_id,
        triggered_by=triggered_by,
    )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="run_nhits_forecast_30d",
        actor_type="agent",
        actor_id=triggered_by,
        tier=1,
        input_summary={"horizon_days": effective_horizon, "history_days": len(rev_dates), "pretrained_artifact": using_pretrained},
        output_summary={
            "run_code": run_code,
            "forecast_run_id": forecast_run_id,
            "model_used": model_used_label,
            "wape": rev_fc.wape,
            "mae": rev_fc.mae,
            "mape": rev_fc.mape,
            "ingredients_forecasted": ing_forecast_count,
            "alerts_created": alert_summary["alerts_created"],
            "alerts_updated": alert_summary["alerts_updated"],
            "orders_auto_dispatched": alert_summary["orders_auto_dispatched"],
        },
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "forecast_run_id": forecast_run_id,
        "run_code": run_code,
        "horizon_days": effective_horizon,
        "model_used": model_used_label,
        "nhits_artifact_loaded": using_pretrained,
        "wape": rev_fc.wape,
        "mae": rev_fc.mae,
        "mape": rev_fc.mape,
        "confidence_status": rev_fc.confidence_status,
        "ingredients_forecasted": ing_forecast_count,
        "alerts_created": alert_summary["alerts_created"],
        "alerts_updated": alert_summary["alerts_updated"],
        "orders_created": alert_summary["orders_created"],
        "orders_auto_dispatched": alert_summary["orders_auto_dispatched"],
    }


def evaluate_stock_alerts_and_orders(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    forecast_run_id: int | None = None,
    triggered_by: int | None = None,
) -> dict[str, Any]:
    """Supply Chain Agent: detect next-month stock deficits, deduplicate active alerts, enforce Reliability Gate."""
    started = time.perf_counter()
    rules = fetch_business_rules(conn)
    auto_plafon = int(rules.get("auto_restock_po_plafon_idr", 2_500_000))
    max_po_plafon = int(rules.get("plafon_po_idr", 15_000_000))
    default_lead = int(rules.get("default_lead_time_days", 2))

    with conn.cursor() as cur:
        if forecast_run_id is None:
            cur.execute("SELECT id, run_code FROM forecast_runs WHERE status = 'completed' ORDER BY run_at DESC LIMIT 1")
            run_row = cur.fetchone()
            if not run_row:
                return {
                    "alerts_created": 0,
                    "alerts_updated": 0,
                    "orders_created": 0,
                    "orders_auto_dispatched": 0,
                    "message": "Belum ada eksekusi N-HiTS yang dapat dievaluasi.",
                }
            forecast_run_id = int(run_row["id"])

        cur.execute(
            """
            SELECT i.id, i.sku, i.name, i.unit, i.current_stock, i.reorder_point,
                   i.unit_cost_idr, i.shelf_life_days, i.category, i.preferred_supplier_id,
                   COALESCE(s.lead_time_days, %s) AS lead_time_days,
                   s.name AS supplier_name, s.code AS supplier_code
            FROM ingredients i
            LEFT JOIN suppliers s ON s.id = i.preferred_supplier_id
            WHERE i.is_active = TRUE
            """,
            (default_lead,),
        )
        ingredients = cur.fetchall()

        cur.execute(
            """
            SELECT target_id, forecast_date, q50, q90, rop_suggested, confidence_status
            FROM forecast_results
            WHERE forecast_run_id = %s AND target_type = 'ingredient'
            ORDER BY target_id, forecast_date ASC
            """,
            (forecast_run_id,),
        )
        fc_rows = cur.fetchall()

    fc_by_ing: dict[int, list[dict[str, Any]]] = {}
    for r in fc_rows:
        fc_by_ing.setdefault(int(r["target_id"]), []).append(r)

    alerts_created = 0
    alerts_updated = 0
    orders_created = 0
    orders_auto_dispatched = 0
    alerted_names: list[str] = []

    for ing in ingredients:
        ing_id = int(ing["id"])
        rows = fc_by_ing.get(ing_id, [])[:30]
        if not rows:
            continue

        current_stock = float(ing["current_stock"])
        demand_30d_q50 = float(sum(float(r["q50"]) for r in rows))
        demand_30d_q90 = float(sum(float(r["q90"]) for r in rows))
        rop_suggested = float(rows[0].get("rop_suggested") or ing["reorder_point"] or 0.0)
        has_low_conf = any(r["confidence_status"] == "low_confidence" for r in rows)

        is_immediate_rop = current_stock <= max(rop_suggested, float(ing["reorder_point"] or 0.0))
        is_monthly_deficit = current_stock < demand_30d_q50
        if not (is_immediate_rop or is_monthly_deficit):
            continue

        cum = 0.0
        stockout_date: date | None = None
        for r in rows:
            cum += float(r["q50"])
            if cum >= current_stock:
                stockout_date = r["forecast_date"]
                break

        deficit_30d = max(0.0, demand_30d_q50 - current_stock)
        shelf_life = ing.get("shelf_life_days")
        target_order_qty = max(deficit_30d + (rop_suggested * 0.35), rop_suggested)
        unit = str(ing["unit"])
        if unit in ("ml", "gram"):
            recommended_qty = float(math.ceil(target_order_qty / 500.0) * 500)
        else:
            recommended_qty = float(math.ceil(target_order_qty))

        split_plan: list[dict[str, Any]] | None = None
        if ing["category"] == "perishable" and shelf_life and int(shelf_life) < 15:
            deliveries = max(2, min(4, math.ceil(30 / max(4, int(shelf_life)))))
            per_batch = round(recommended_qty / deliveries, 1)
            lead_days = max(1, int(ing["lead_time_days"] or default_lead))
            split_plan = [
                {
                    "batch": b + 1,
                    "qty": per_batch,
                    "unit": unit,
                    "target_date": (date.today() + timedelta(days=lead_days + b * (30 // deliveries))).isoformat(),
                }
                for b in range(deliveries)
            ]

        severity = "critical" if (is_immediate_rop or (stockout_date and (stockout_date - date.today()).days <= 7)) else "warning"
        sku_tag = str(ing["sku"]).replace("ING-", "")
        alert_code = f"ALT-{datetime.now().strftime('%Y%m%d')}-{sku_tag}-{forecast_run_id}"

        with conn.cursor() as cur:
            # Deduplicate: reuse any currently open alert for this ingredient instead of creating duplicate POs.
            cur.execute(
                """
                SELECT id, status FROM stock_alerts
                WHERE ingredient_id = %s
                  AND status IN ('notified_owner', 'po_dispatched', 'confirmed_by_supplier')
                ORDER BY id DESC
                LIMIT 1
                """,
                (ing_id,),
            )
            existing_open = cur.fetchone()
            if existing_open:
                cur.execute(
                    """
                    UPDATE stock_alerts
                    SET forecast_run_id = %s,
                        projected_demand_30d = %s,
                        projected_demand_q90 = %s,
                        current_stock_snapshot = %s,
                        rop_suggested = %s,
                        projected_stockout_date = %s,
                        recommended_order_qty = %s,
                        split_delivery_plan = %s::jsonb,
                        severity = %s,
                        updated_at = NOW()
                    WHERE id = %s
                    """,
                    (
                        forecast_run_id,
                        round(demand_30d_q50, 3),
                        round(demand_30d_q90, 3),
                        round(current_stock, 3),
                        round(rop_suggested, 3),
                        stockout_date,
                        round(recommended_qty, 3),
                        json.dumps(split_plan) if split_plan else None,
                        severity,
                        existing_open["id"],
                    ),
                )
                alerts_updated += 1
                continue

            cur.execute(
                """
                INSERT INTO stock_alerts
                    (alert_code, forecast_run_id, ingredient_id, projected_demand_30d, projected_demand_q90,
                     current_stock_snapshot, rop_suggested, projected_stockout_date, recommended_order_qty,
                     split_delivery_plan, severity, status, notified_owner_at, created_at, updated_at)
                VALUES
                    (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s::jsonb, %s, 'notified_owner', NOW(), NOW(), NOW())
                RETURNING id
                """,
                (
                    alert_code,
                    forecast_run_id,
                    ing_id,
                    round(demand_30d_q50, 3),
                    round(demand_30d_q90, 3),
                    round(current_stock, 3),
                    round(rop_suggested, 3),
                    stockout_date,
                    round(recommended_qty, 3),
                    json.dumps(split_plan) if split_plan else None,
                    severity,
                ),
            )
            alert_id = int(cur.fetchone()["id"])
            alerts_created += 1
            alerted_names.append(str(ing["name"]))

            supplier_id = ing.get("preferred_supplier_id")
            if supplier_id:
                first_batch_qty = split_plan[0]["qty"] if split_plan else recommended_qty
                unit_cost = int(ing["unit_cost_idr"] or 0)
                subtotal = int(round(first_batch_qty * unit_cost))
                if subtotal > max_po_plafon and unit_cost > 0:
                    first_batch_qty = float(math.floor(max_po_plafon / unit_cost))
                    subtotal = int(round(first_batch_qty * unit_cost))

                po_code = f"PO-{datetime.now().strftime('%Y%m%d')}-{alert_id:03d}"
                expected_date = date.today() + timedelta(days=max(1, int(ing["lead_time_days"] or default_lead)))
                items_payload = [
                    {
                        "ingredient_sku": str(ing["sku"]),
                        "ingredient_name": str(ing["name"]),
                        "quantity": first_batch_qty,
                        "unit": unit,
                        "unit_cost_idr": unit_cost,
                        "subtotal_idr": subtotal,
                    }
                ]
                note_parts = [
                    f"Pengiriman bertahap batch 1/{len(split_plan)} (perishable {shelf_life} hari)"
                    if split_plan
                    else "Pengadaan proyeksi kebutuhan 30 hari dari model N-HiTS Ensemble."
                ]
                if has_low_conf:
                    note_parts.append(
                        "Forecast Reliability Gate (low_confidence): memerlukan review & otorisasi Pemilik sebelum dikirim ke mitra."
                    )
                note_text = " | ".join(note_parts)

                cur.execute(
                    """
                    INSERT INTO supplier_orders
                        (po_code, supplier_id, stock_alert_id, items, total_idr, expected_delivery_date,
                         status, notes, created_at, updated_at)
                    VALUES
                        (%s, %s, %s, %s::jsonb, %s, %s, 'draft', %s, NOW(), NOW())
                    RETURNING id
                    """,
                    (
                        po_code,
                        int(supplier_id),
                        alert_id,
                        json.dumps(items_payload),
                        subtotal,
                        expected_date,
                        note_text,
                    ),
                )
                order_id = int(cur.fetchone()["id"])
                orders_created += 1

                # Auto-dispatch routine PO ONLY if within auto_restock_po_plafon_idr AND NOT low_confidence.
                if subtotal > 0 and subtotal <= auto_plafon and not has_low_conf:
                    dispatch_supplier_po(
                        conn,
                        order_id=order_id,
                        owner_id=None,
                        note="Otomatis dalam guardrail auto_restock_po_plafon_idr",
                    )
                    orders_auto_dispatched += 1

    if alerts_created > 0:
        sample = ", ".join(alerted_names[:4])
        extra = f" (+{alerts_created - 4} lainnya)" if alerts_created > 4 else ""
        pending_drafts = max(0, orders_created - orders_auto_dispatched)
        create_notification(
            conn,
            role_target="owner",
            notif_type="stock_alert_30d",
            title=f"Peringatan Stok Bulan Depan: {alerts_created} Bahan Terdeteksi Defisit",
            body=(
                f"Analisa N-HiTS 30 hari mendeteksi risiko kekurangan stok pada {sample}{extra}. "
                f"{orders_auto_dispatched} PO rutin langsung dikirim ke mitra stok dan "
                f"{pending_drafts} draf PO (termasuk Forecast Reliability Gate / plafon tinggi) menunggu arahan Anda."
            ),
            action_url="/owner/notifikasi-stok",
            payload={"forecast_run_id": forecast_run_id, "alerts_created": alerts_created},
        )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="supply_chain_evaluate_alerts",
        actor_type="agent",
        actor_id=triggered_by,
        tier=1,
        input_summary={"forecast_run_id": forecast_run_id},
        output_summary={
            "alerts_created": alerts_created,
            "alerts_updated": alerts_updated,
            "orders_created": orders_created,
            "orders_auto_dispatched": orders_auto_dispatched,
        },
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "alerts_created": alerts_created,
        "alerts_updated": alerts_updated,
        "orders_created": orders_created,
        "orders_auto_dispatched": orders_auto_dispatched,
        "message": (
            f"Evaluasi selesai: {alerts_created} peringatan baru, {alerts_updated} peringatan aktif diperbarui, "
            f"{orders_created} PO disiapkan ({orders_auto_dispatched} terkirim otomatis ke mitra)."
        ),
    }

def dispatch_supplier_po(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    order_id: int,
    owner_id: int | None = None,
    note: str | None = None,
) -> dict[str, Any]:
    """Generate official PO PDF, issue signed supplier confirmation link, and send WhatsApp/Email via Supply Chain Agent."""
    started = time.perf_counter()
    settings = get_settings()
    rules = fetch_business_rules(conn)
    max_plafon = int(rules.get("plafon_po_idr", 15_000_000))

    with conn.cursor() as cur:
        cur.execute("SELECT * FROM supplier_orders WHERE id = %s FOR UPDATE", (order_id,))
        order = cur.fetchone()
        if not order:
            raise ValueError(f"Supplier order #{order_id} tidak ditemukan.")

        if int(order["total_idr"]) > max_plafon:
            raise ValueError(
                f"Total PO Rp {int(order['total_idr']):,} melebihi plafon guardrail Rp {max_plafon:,}.".replace(",", ".")
            )

        cur.execute("SELECT * FROM suppliers WHERE id = %s", (order["supplier_id"],))
        supplier = cur.fetchone()
        if not supplier:
            raise ValueError("Data mitra pemasok tidak ditemukan.")

        plain_token, token_hash, expires_at = generate_confirmation_token()
        confirm_url = f"{settings.web_app_url.rstrip('/')}/mitra/konfirmasi/{plain_token}"

        merged_notes = order.get("notes") or ""
        if note and note not in merged_notes:
            merged_notes = f"{merged_notes} | {note}".strip(" |")

        order_for_pdf = dict(order)
        order_for_pdf["status"] = "sent_by_ai"
        order_for_pdf["notes"] = merged_notes
        pdf_rel_path = generate_po_pdf(order_for_pdf, supplier)

        approved_at_val = datetime.now() if owner_id is not None else None
        cur.execute(
            """
            UPDATE supplier_orders
            SET status = 'sent_by_ai',
                pdf_storage_path = %s,
                confirmation_token_hash = %s,
                confirmation_expires_at = %s,
                approved_by_owner = COALESCE(%s::bigint, approved_by_owner),
                approved_at = COALESCE(%s::timestamptz, approved_at),
                notes = %s,
                updated_at = NOW()
            WHERE id = %s
            RETURNING *
            """,
            (pdf_rel_path, token_hash, expires_at, owner_id, approved_at_val, merged_notes, order_id),
        )
        updated_order = cur.fetchone()

        if updated_order and updated_order.get("stock_alert_id"):
            cur.execute(
                "UPDATE stock_alerts SET status = 'po_dispatched', updated_at = NOW() WHERE id = %s",
                (updated_order["stock_alert_id"],),
            )

    deliveries = dispatch_supplier_messages(
        conn,
        order=updated_order,
        supplier=supplier,
        confirm_url=confirm_url,
        pdf_relative_path=pdf_rel_path,
    )

    create_notification(
        conn,
        role_target="manager",
        notif_type="po_dispatched",
        title=f"Agentic AI Menghubungi Mitra untuk {updated_order['po_code']}",
        body=f"PO ke {supplier['name']} (target kirim {updated_order['expected_delivery_date']}) telah dikirim beserta dokumen PDF resmi.",
        action_url="/manager/mitra-stok",
        payload={"po_code": updated_order["po_code"], "confirm_url": confirm_url},
    )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="contact_stock_supplier",
        actor_type="agent",
        actor_id=owner_id,
        tier=3 if owner_id else 2,
        input_summary={"order_id": order_id, "po_code": updated_order["po_code"], "supplier": supplier["code"]},
        output_summary={"pdf_storage_path": pdf_rel_path, "deliveries": deliveries},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "order_id": order_id,
        "po_code": updated_order["po_code"],
        "dispatched": True,
        "supplier_name": supplier["name"],
        "pdf_storage_path": pdf_rel_path,
        "confirm_url": confirm_url,
        "deliveries": deliveries,
        "message": f"PO {updated_order['po_code']} dan PDF resmi berhasil dikirim ke {supplier['name']} melalui Agentic AI.",
    }
