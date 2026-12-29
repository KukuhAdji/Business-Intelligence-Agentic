from __future__ import annotations

import json
import math
import time
from datetime import date, datetime, timedelta, timezone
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
from app.integrations.outreach import (
    clean_agentic_prose,
    dispatch_supplier_messages,
    generate_ai_supplier_email,
    generate_confirmation_token,
)
from app.integrations.pdf_po import generate_po_pdf
from app.llm import llm_client

WIB = timezone(timedelta(hours=7))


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
    """Supply Chain Agent: read N-HiTS predictions, create Owner stock alerts & draft POs (all require Owner ACC)."""
    started = time.perf_counter()
    rules = fetch_business_rules(conn)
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
    alerted_summaries: list[dict[str, Any]] = []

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
            alerted_summaries.append(
                {
                    "name": str(ing["name"]),
                    "severity": severity,
                    "current_stock": round(current_stock, 1),
                    "demand_30d": round(demand_30d_q50, 1),
                    "unit": unit,
                    "stockout_date": stockout_date.isoformat() if stockout_date else None,
                    "supplier": str(ing.get("supplier_name") or "-"),
                }
            )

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
                    else "Pengadaan proyeksi kebutuhan 30 hari dari model N-HiTS Ensemble.",
                    "Menunggu ACC Pemilik sebelum Agentic AI membuat dan mengirim email ke supplier.",
                ]
                if has_low_conf:
                    note_parts.append(
                        "Forecast Reliability Gate (low_confidence): memerlukan review khusus Pemilik."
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
                cur.fetchone()
                orders_created += 1

    # Commit DB inserts before calling LLM so no locks are held during external network I/O.
    conn.commit()

    if alerts_created > 0:
        alerted_names = [item["name"] for item in alerted_summaries]
        sample = ", ".join(alerted_names[:4])
        extra = f" (+{alerts_created - 4} lainnya)" if alerts_created > 4 else ""
        fallback_body = (
            f"Agentic AI membaca hasil prediksi N-HiTS 30 hari dan mendeteksi risiko kekurangan stok pada {sample}{extra}. "
            f"Sebanyak {orders_created} draf PO telah disiapkan dan seluruhnya menunggu ACC Anda sebelum "
            "Agentic AI membuat serta meneruskan email permintaan stok ke supplier."
        )
        ai_brief = _compose_owner_alert_briefing(alerted_summaries, orders_created) or fallback_body
        create_notification(
            conn,
            role_target="owner",
            notif_type="stock_alert_30d",
            title=f"Peringatan Stok N-HiTS: {alerts_created} Bahan Menunggu ACC Anda",
            body=ai_brief,
            action_url="/owner/notifikasi-stok",
            payload={"forecast_run_id": forecast_run_id, "alerts_created": alerts_created, "orders_created": orders_created},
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
            "orders_auto_dispatched": 0,
            "owner_acc_required_for_all_po": True,
        },
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "alerts_created": alerts_created,
        "alerts_updated": alerts_updated,
        "orders_created": orders_created,
        "orders_auto_dispatched": 0,
        "message": (
            f"Evaluasi selesai: {alerts_created} peringatan baru, {alerts_updated} peringatan aktif diperbarui, "
            f"{orders_created} draf PO disiapkan dan seluruhnya menunggu ACC Pemilik sebelum email AI dikirim ke supplier."
        ),
    }


def _compose_owner_alert_briefing(alerted_summaries: list[dict[str, Any]], orders_created: int) -> str | None:
    """Ask the active LLM to summarize N-HiTS stock deficit alerts for Owner in 2 crisp sentences."""
    if not alerted_summaries:
        return None
    system_prompt = (
        "Kamu adalah BRISE Supply Chain AI Agent. Tulis ringkasan notifikasi singkat (maksimal 2 kalimat) "
        "dalam bahasa Indonesia profesional untuk Pemilik mengenai temuan prediksi stok N-HiTS 30 hari. "
        "Sampaikan bahwa seluruh draf PO menunggu ACC Pemilik sebelum AI mengirim email ke supplier. "
        "DILARANG memakai simbol em dash (—), Markdown (**, ###), emoji, atau angka yang tidak ada di data."
    )
    user_prompt = json.dumps(
        {"alerts_top": alerted_summaries[:5], "total_alerts": len(alerted_summaries), "draft_pos_created": orders_created},
        ensure_ascii=False,
    )
    raw = llm_client.generate_text(system_prompt, user_prompt, temperature=0.4)
    if not raw:
        return None
    cleaned = clean_agentic_prose(raw)
    return cleaned[:420] if cleaned else None


def dispatch_supplier_po(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    order_id: int,
    owner_id: int | None = None,
    note: str | None = None,
) -> dict[str, Any]:
    """
    After Owner ACCs an alert/PO:
    1) Generate a bespoke, non-template email via Agentic AI LLM with 1x24h confirmation CTA.
    2) Generate official PO PDF & issue 1x24h signed confirmation link.
    3) Commit state update in a short transaction, then send SMTP email outside any DB lock.
    """
    started = time.perf_counter()
    settings = get_settings()
    rules = fetch_business_rules(conn)
    max_plafon = int(rules.get("plafon_po_idr", 15_000_000))

    # Phase 1: Read-only fetch (no long-held locks during LLM & SMTP).
    with conn.cursor() as cur:
        cur.execute("SELECT * FROM supplier_orders WHERE id = %s", (order_id,))
        order = cur.fetchone()
        if not order:
            raise ValueError(f"Supplier order #{order_id} tidak ditemukan.")

        if str(order.get("status") or "") in ("delivered", "confirmed_by_supplier"):
            raise ValueError(
                f"PO {order['po_code']} sudah berstatus {order['status']} sehingga tidak dapat dikirim ulang."
            )

        if int(order["total_idr"]) > max_plafon:
            raise ValueError(
                f"Total PO Rp {int(order['total_idr']):,} melebihi plafon guardrail Rp {max_plafon:,}.".replace(",", ".")
            )

        cur.execute("SELECT * FROM suppliers WHERE id = %s", (order["supplier_id"],))
        supplier = cur.fetchone()
        if not supplier:
            raise ValueError("Data mitra pemasok tidak ditemukan.")

        stock_alert: dict[str, Any] | None = None
        ingredient: dict[str, Any] | None = None
        if order.get("stock_alert_id"):
            cur.execute("SELECT * FROM stock_alerts WHERE id = %s", (order["stock_alert_id"],))
            stock_alert = cur.fetchone()
            if stock_alert and stock_alert.get("ingredient_id"):
                cur.execute("SELECT * FROM ingredients WHERE id = %s", (stock_alert["ingredient_id"],))
                ingredient = cur.fetchone()

    # Release read snapshot before external LLM & PDF work.
    conn.commit()

    # Phase 2: Issue 1x24h confirmation token, generate PDF, and generate AI Agentic email (ZERO DB locks held).
    plain_token, token_hash, expires_at = generate_confirmation_token(ttl_hours=24)
    confirm_url = f"{settings.web_app_url.rstrip('/')}/mitra/konfirmasi/{plain_token}"

    merged_notes = order.get("notes") or ""
    if note and note not in merged_notes:
        merged_notes = f"{merged_notes} | {note}".strip(" |")

    order_for_pdf = dict(order)
    order_for_pdf["status"] = "sent_by_ai"
    order_for_pdf["notes"] = merged_notes
    pdf_rel_path = generate_po_pdf(order_for_pdf, supplier)
    pdf_url = f"{settings.web_app_url.rstrip('/')}/storage/{pdf_rel_path}" if pdf_rel_path else ""

    composed_email = generate_ai_supplier_email(
        order=order_for_pdf,
        supplier=supplier,
        confirm_url=confirm_url,
        expires_at=expires_at,
        stock_alert=stock_alert,
        ingredient=ingredient,
        owner_note=note,
        pdf_url=pdf_url,
    )

    # Phase 3: Short atomic DB update (milliseconds lock only).
    approved_at_val = datetime.now(WIB) if owner_id is not None else None
    with conn.cursor() as cur:
        cur.execute("SELECT id FROM supplier_orders WHERE id = %s FOR UPDATE", (order_id,))
        cur.execute(
            """
            UPDATE supplier_orders
            SET status = 'sent_by_ai',
                pdf_storage_path = %s,
                confirmation_token_hash = %s,
                confirmation_expires_at = %s,
                approved_by_owner = COALESCE(%s::bigint, approved_by_owner),
                approved_at = COALESCE(%s::timestamptz, approved_at),
                supplier_response_note = NULL,
                supplier_responded_at = NULL,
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
    conn.commit()

    # Phase 4: Send AI-generated SMTP email outside DB locks, then log correspondence & audit trail.
    dispatch_meta = dispatch_supplier_messages(
        conn,
        order=updated_order,
        supplier=supplier,
        confirm_url=confirm_url,
        pdf_relative_path=pdf_rel_path,
        composed_email=composed_email,
        expires_at=expires_at,
        dispatch_tag=token_hash[:10],
    )

    deliveries = dispatch_meta["deliveries"]
    email_sent = bool(dispatch_meta["email_sent"])
    ai_generated = bool(dispatch_meta["ai_generated"])
    ai_model = str(dispatch_meta["ai_model"])
    email_subject = str(dispatch_meta["subject"])
    deadline_wib = str(dispatch_meta["deadline_wib"])

    create_notification(
        conn,
        role_target="manager",
        notif_type="po_dispatched",
        title=f"Agentic AI Mengirim Email PO {updated_order['po_code']} ke Supplier",
        body=(
            f"Setelah di-ACC Pemilik, Agentic AI mengirim email ke {supplier['name']} ({supplier.get('email') or '-'}) "
            f"dengan batas konfirmasi 1x24 jam ({deadline_wib})."
        ),
        action_url="/manager/mitra-stok",
        payload={"po_code": updated_order["po_code"], "confirm_url": confirm_url, "ai_generated": ai_generated},
    )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="contact_stock_supplier",
        actor_type="agent",
        actor_id=owner_id,
        tier=3,
        input_summary={
            "order_id": order_id,
            "po_code": updated_order["po_code"],
            "supplier": supplier["code"],
            "supplier_email": supplier.get("email"),
        },
        output_summary={
            "pdf_storage_path": pdf_rel_path,
            "ai_generated_email": ai_generated,
            "ai_model": ai_model,
            "email_subject": email_subject,
            "email_sent": email_sent,
            "confirm_deadline_wib": deadline_wib,
            "deliveries": deliveries,
        },
        status="success" if email_sent else "partial",
        execution_ms=elapsed_ms,
    )
    conn.commit()

    recipient_email = str(supplier.get("email") or "-")
    if email_sent:
        status_msg = (
            f"Alert di-ACC. Agentic AI menyusun dan mengirim email permintaan stok {updated_order['po_code']} "
            f"ke {supplier['name']} ({recipient_email}) dengan tombol konfirmasi berlaku 1x24 jam ({deadline_wib})."
        )
    else:
        status_msg = (
            f"PO {updated_order['po_code']} telah disetujui dan PDF dibuat, namun pengiriman email SMTP ke "
            f"{recipient_email} belum berhasil. Periksa alamat email supplier atau konfigurasi SMTP."
        )

    return {
        "order_id": order_id,
        "po_code": updated_order["po_code"],
        "dispatched": True,
        "email_sent": email_sent,
        "ai_generated": ai_generated,
        "ai_model": ai_model,
        "email_subject": email_subject,
        "confirm_deadline_wib": deadline_wib,
        "supplier_name": supplier["name"],
        "supplier_email": recipient_email,
        "pdf_storage_path": pdf_rel_path,
        "confirm_url": confirm_url,
        "deliveries": deliveries,
        "message": status_msg,
    }


def compose_owner_supplier_confirmed_message(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    order_id: int,
    supplier_note: str | None = None,
    context_override: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Generate an AI Agentic status message for Owner when a supplier ACCs a stock request."""
    started = time.perf_counter()
    ctx = context_override or {}

    po_code = str(ctx.get("po_code") or "").strip()
    supplier_name = str(ctx.get("supplier_name") or "").strip()
    supplier_email = str(ctx.get("supplier_email") or "").strip()
    delivery_date = str(ctx.get("expected_delivery_date") or "").strip()
    items_summary = str(ctx.get("items_summary") or "").strip()
    stock_alert_id = ctx.get("stock_alert_id")

    if not po_code or not supplier_name:
        with conn.cursor() as cur:
            cur.execute("SELECT * FROM supplier_orders WHERE id = %s", (order_id,))
            order = cur.fetchone()
            if not order:
                raise ValueError(f"Supplier order #{order_id} tidak ditemukan.")

            cur.execute("SELECT * FROM suppliers WHERE id = %s", (order["supplier_id"],))
            supplier = cur.fetchone() or {}

        conn.commit()

        po_code = str(order["po_code"])
        stock_alert_id = order.get("stock_alert_id")
        supplier_name = str(supplier.get("name") or "Mitra Pemasok")
        supplier_email = str(supplier.get("email") or "-")
        delivery_date = str(order.get("expected_delivery_date") or "-")
        items = order.get("items") or []
        items_summary = ", ".join(
            f"{it.get('ingredient_name', it.get('ingredient_sku', 'Bahan'))} "
            f"({int(round(float(it.get('quantity', 0)))):,} {it.get('unit', '')})".replace(",", ".")
            for it in items
        )
    else:
        supplier_email = supplier_email or "-"
        delivery_date = delivery_date or "-"

    system_prompt = (
        "Kamu adalah BRISE Supply Chain AI Agent yang melapor langsung ke Pemilik BRISE Coffee & Eatery Jember. "
        "Pihak pemasok baru saja menekan tombol konfirmasi (ACC) pada email permintaan stok. "
        "Tulis pesan singkat (2 kalimat) dalam bahasa Indonesia yang jelas, spesifik, dan alami untuk ditampilkan di halaman Pemilik:\n"
        "1. WAJIB sebutkan secara eksplisit nama pemasok asli (`supplier_name`), kode PO asli (`po_code`), dan bahan yang dipesan (`items_summary`) bahwa mereka sudah ACC untuk memproses pesanan sesuai target kirim (`expected_delivery_date`). JANGAN menulis frase generik seperti 'supplier tersebut' atau 'PO terkait'.\n"
        "2. Sampaikan bahwa pihak pemasok akan dihubungi kembali melalui email (`supplier_email`) apabila dibutuhkan koordinasi lanjutan.\n"
        "DILARANG memakai simbol em dash (—), Markdown (**, ###), emoji, atau informasi yang tidak ada di data."
    )
    user_prompt = (
        f"Data konfirmasi ACC:\n"
        f"- Pemasok: {supplier_name}\n"
        f"- Kode PO: {po_code}\n"
        f"- Rincian Barang: {items_summary}\n"
        f"- Target Kirim: {delivery_date}\n"
        f"- Email Pemasok: {supplier_email}\n"
        + (f"- Catatan Pemasok: {supplier_note.strip()}\n" if supplier_note and supplier_note.strip() else "")
    )

    ai_generated = False
    ai_model = llm_client.provider_label()
    raw = llm_client.generate_text(system_prompt, user_prompt, temperature=0.5)
    if raw:
        message = clean_agentic_prose(raw)
        if message:
            ai_generated = True
            if supplier_name.lower() not in message.lower() or po_code.lower() not in message.lower():
                message = (
                    f"{supplier_name} sudah ACC untuk memproses permintaan stok {po_code} ({items_summary}) "
                    f"dengan target kirim {delivery_date}. {message}"
                )
            if "email" not in message.lower() and "@" not in message:
                message = f"{message} Pihak supplier akan dihubungi kembali melalui email ({supplier_email}) apabila dibutuhkan."
    else:
        message = ""

    if not message:
        ai_model = "Deterministic Supply Chain Fallback"
        message = (
            f"{supplier_name} sudah mengonfirmasi (ACC) permintaan stok {po_code} ({items_summary}) "
            f"untuk segera diproses sesuai target pengiriman {delivery_date}, "
            f"dan akan dihubungi kembali melalui email ({supplier_email}) apabila dibutuhkan."
        )

    title = f"Pesan Agentic AI: {supplier_name} Sudah ACC PO {po_code}"
    elapsed_ms = max(1, int((time.perf_counter() - started) * 1000))

    record_audit_log(
        conn,
        tool_name="agentic_owner_supplier_acc_message",
        actor_type="agent",
        actor_id=None,
        tier=1,
        input_summary={"order_id": order_id, "po_code": po_code, "supplier_name": supplier_name},
        output_summary={"ai_generated": ai_generated, "ai_model": ai_model, "message": message[:240]},
        status="success",
        execution_ms=elapsed_ms,
    )
    conn.commit()

    return {
        "order_id": order_id,
        "po_code": po_code,
        "stock_alert_id": stock_alert_id,
        "supplier_name": supplier_name,
        "supplier_email": supplier_email,
        "title": title,
        "message": message,
        "ai_generated": ai_generated,
        "ai_model": ai_model,
    }
