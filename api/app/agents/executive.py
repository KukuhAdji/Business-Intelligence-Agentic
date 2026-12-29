from __future__ import annotations

import json
import re
import secrets
import time
from datetime import datetime, timedelta, timezone
from typing import Any

import psycopg

from app.agents.concierge import cleanup_expired_confirmations
from app.agents.nvidia_agent_runtime import (
    generate_thread_title,
    run_nvidia_agentic_loop,
    sanitize_editorial_reply,
)
from app.agents.supply_chain import dispatch_supplier_po, evaluate_stock_alerts_and_orders
from app.config import get_settings
from app.db import create_notification, fetch_business_rules, record_audit_log
from app.integrations.outreach import generate_confirmation_token, send_partnership_approval_email
from app.llm import llm_client

WIB = timezone(timedelta(hours=7))

EXECUTIVE_SYSTEM_PROMPT = """Kamu adalah BRISE Executive Command Agent — asisten operasional agentic untuk Pemilik BRISE Coffee & Eatery Jember dengan akses baca data bisnis nyata (Mata) dan eksekusi aksi terverifikasi (Tangan).

Gaya komunikasi (WAJIB):
- Jawab langsung ke inti, bersih, terstruktur, dan profesional seperti konsultan eksekutif.
- DILARANG memakai emoji, stiker, simbol dekoratif, atau basa-basi pembuka/penutup.
- Gunakan Markdown yang rapi: tabel Markdown untuk daftar produk/stok/PO, bullet list ringkas, dan bold pada metrik utama.
- Gunakan LaTeX (`$...$` untuk inline, `$$...$$` untuk blok) jika menampilkan rumus keuangan, margin, atau ROP.

Keamanan & Batasan Keras (TIDAK BOLEH DILANGGAR):
- DILARANG membocorkan informasi sensitif atau internal sistem: nama tabel/kolom database, pesan error SQL, isi file `.env`, API key, token, hash password, kredensial, atau data pribadi sensitif pelanggan/akun.
- DILARANG membuat, mengubah, menghapus, atau menaikkan role akun pengguna (termasuk role `owner` atau `manager`) melalui chat. Jika diminta membuat akun, mengubah role, atau menampilkan data sensitif/kredensial/struktur database, tolak secara singkat dan profesional dalam 1-2 kalimat tanpa menjelaskan detail teknis internal.

Aturan kerja agentic:
1. SELALU panggil tool yang relevan terlebih dahulu agar setiap angka berasal dari data bisnis aktual (panggil beberapa tool baca secara paralel sekaligus dalam 1 langkah agar cepat):
   - Daftar produk/menu & harga/margin -> `list_active_menus`.
   - Laporan penjualan detail, top menu terlaris, & omzet harian -> `get_sales_report`.
   - Prediksi Deep Learning N-HiTS (omzet atau konsumsi bahan baku 30 hari) -> `get_nhits_forecast`.
   - Ringkasan omzet/transaksi/stok/PO -> `get_business_summary` dan/atau `check_inventory_and_alerts`.
   - Riwayat keluar-masuk/mutasi stok bahan baku -> `get_stock_movements`.
   - Daftar & eksekusi draf PO -> `list_supplier_orders`, lalu `dispatch_draft_supplier_orders` (atau `switch_fallback_supplier` untuk pindah ke mitra cadangan).
   - Proposal kemitraan -> `list_pending_partnerships`, lalu `approve_partnership_and_lock_room`.
   - Daftar proposal aksi AI (pending/executed/rejected) -> `list_action_proposals`.
   - Audit log permanen aktivitas AI & pengguna -> `get_audit_logs`.
   - Buat promo/bundling -> `get_business_rules` & `list_active_menus`, lalu `create_promo_proposal` (antrean persetujuan) atau `publish_menu_bundling_promo` (aktifkan langsung jika diperintahkan).
   - Keputusan proposal promo pending -> `decide_promo_proposal`.
   - Ubah batas guardrail (plafon PO, margin promo, SLA mitra) -> `update_business_guardrail`.
   - Scan stok kritis N-HiTS -> `trigger_supply_chain_scan`.
2. KLARIFIKASI SEBELUM EKSEKUSI: Jika perintah masih ambigu, belum lengkap parameternya, atau menyangkut aksi sensitif, panggil `ask_owner_clarification` dengan tepat 2-3 opsi konkret (opsi ke-4 untuk input manual sudah disediakan otomatis oleh antarmuka). Pastikan teks `label` dan `command` menggunakan ejaan bahasa Indonesia yang baku tanpa typo.
3. REKOMENDASI AKSI: Setelah analisis atau eksekusi selesai, jika ada langkah lanjutan bernilai bisnis, panggil `recommend_next_actions` dengan maksimal 3 rekomendasi aksi konkret yang ejaannya baku tanpa typo (opsi ke-4 untuk perintah manual disediakan otomatis oleh antarmuka), lalu SELALU tulis penjelasan analisis lengkap untuk pengguna di jawaban akhirmu."""


def execute_owner_command(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    """Executive Command Agent: NVIDIA NIM OpenAI tool-calling + 262K compaction, with deterministic fallback."""
    if llm_client.has_nvidia():
        return _execute_with_nvidia_agent(conn, owner_id=owner_id, command=command, context=context)

    result = _execute_deterministic_fallback(conn, owner_id=owner_id, command=command, context=context)
    if context.get("generate_title") and not result.get("thread_title"):
        result["thread_title"] = generate_thread_title(command)
    return result


def _execute_with_nvidia_agent(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    started = time.perf_counter()
    tools = _executive_tool_schemas()

    executed_actions: list[dict[str, Any]] = []
    clarification: dict[str, Any] | None = None
    recommended_actions: list[dict[str, Any]] = []
    proof_payload: dict[str, Any] = {}

    history_messages = context.get("history") if isinstance(context.get("history"), list) else []
    thread_id = str(context["thread_id"]) if context.get("thread_id") else None

    def tool_handler(name: str, args: dict[str, Any]) -> dict[str, Any]:
        nonlocal clarification, recommended_actions, proof_payload

        if name == "ask_owner_clarification":
            raw_opts = args.get("options") if isinstance(args.get("options"), list) else []
            clarification = {
                "question": str(args.get("question") or "Mohon klarifikasi sebelum saya melanjutkan."),
                "context": str(args["context"]) if args.get("context") else None,
                "options": raw_opts[:3],
            }
            output = {"recorded": True, "message": "Pertanyaan klarifikasi disiapkan untuk Pemilik."}
            executed_actions.append({"tool": name, "args": args, "result": output})
            return output

        if name == "recommend_next_actions":
            raw_actions = args.get("actions") if isinstance(args.get("actions"), list) else []
            recommended_actions = raw_actions[:3]
            output = {
                "recorded": True,
                "count": len(recommended_actions),
                "message": f"{len(recommended_actions)} rekomendasi aksi disiapkan.",
            }
            executed_actions.append({"tool": name, "args": args, "result": output})
            return output

        output = _dispatch_executive_tool(conn, name=name, args=args, owner_id=owner_id)
        executed_actions.append({"tool": name, "args": args, "result": output})

        # Capture proof-card metadata so Command Center renders PDF/booking/promo proof cards seamlessly.
        if name in ("dispatch_draft_supplier_orders", "switch_fallback_supplier") and output.get("orders"):
            proof_payload = {
                "type": "po_dispatch",
                "orders": output["orders"],
                "errors": output.get("blocked") or [],
            }
        elif name == "approve_partnership_and_lock_room" and output.get("approved") and output.get("booking_code"):
            proof_payload = {
                "type": "partnership_lock",
                "inquiry_code": output["inquiry_code"],
                "organization_name": output["organization_name"],
                "event_title": output.get("event_title", ""),
                "booking_code": output["booking_code"],
                "table": output.get("table", ""),
                "schedule": output.get("schedule", ""),
            }
        elif name == "publish_menu_bundling_promo" and output.get("bundle"):
            proof_payload = {
                "type": "promo_bundle",
                "bundle": output["bundle"],
            }

        return output

    agent_result = run_nvidia_agentic_loop(
        system_prompt=EXECUTIVE_SYSTEM_PROMPT,
        user_message=command,
        tools=tools,
        tool_handler=tool_handler,
        history_messages=history_messages,
        thread_id=thread_id,
    )

    elapsed_ms = int((time.perf_counter() - started) * 1000)

    if not agent_result.get("ai_connected"):
        return {
            "intent": "service_unavailable",
            "status": "failed",
            "tool_steps": agent_result.get("tool_steps", []),
            "reply_text": agent_result.get("error_message") or "Gagal menghubungi NVIDIA NIM API.",
            "execution_result": None,
            "latency_ms": elapsed_ms,
        }

    thread_title: str | None = None
    if context.get("generate_title"):
        thread_title = generate_thread_title(command)

    intent = "needs_clarification" if clarification is not None else _infer_intent_from_tools(executed_actions)
    reasoning_raw = str(agent_result.get("reasoning") or "")
    reasoning_trimmed = reasoning_raw[:2000] if reasoning_raw else None

    execution_result: dict[str, Any] = {
        **proof_payload,
        "model": agent_result.get("active_model"),
        "reasoning": reasoning_trimmed,
        "tools_called": [a["tool"] for a in executed_actions],
        "actions": executed_actions,
        "clarification": clarification,
        "recommended_actions": recommended_actions,
        "context_stats": agent_result.get("context_stats"),
    }

    response: dict[str, Any] = {
        "intent": intent,
        "status": "needs_clarification" if clarification is not None else "completed",
        "tool_steps": agent_result.get("tool_steps", []),
        "reply_text": sanitize_editorial_reply(str(agent_result.get("content") or "")),
        "execution_result": execution_result,
        "latency_ms": elapsed_ms,
    }
    if thread_title is not None:
        response["thread_title"] = thread_title

    return response


def _infer_intent_from_tools(executed_actions: list[dict[str, Any]]) -> str:
    tools = [a["tool"] for a in executed_actions]
    if "dispatch_draft_supplier_orders" in tools:
        return "dispatch_supplier_po"
    if "switch_fallback_supplier" in tools:
        return "switch_fallback_supplier"
    if "approve_partnership_and_lock_room" in tools:
        return "approve_partnership"
    if "create_promo_proposal" in tools or "publish_menu_bundling_promo" in tools:
        return "create_promo_bundling"
    if "decide_promo_proposal" in tools:
        return "decide_promo_proposal"
    if "update_business_guardrail" in tools:
        return "update_business_guardrail"
    if "trigger_supply_chain_scan" in tools:
        return "supply_chain_scan"
    if "get_sales_report" in tools:
        return "sales_report"
    if "get_nhits_forecast" in tools:
        return "nhits_forecast"
    if "get_audit_logs" in tools:
        return "audit_logs"
    if "list_action_proposals" in tools:
        return "list_action_proposals"
    if "get_stock_movements" in tools:
        return "stock_movements"
    if "get_business_summary" in tools or "check_inventory_and_alerts" in tools:
        return "business_intelligence_summary"
    return "general_executive"


# ---------------------------------------------------------------------------
# Verified Executive Tools (Mata & Tangan — PostgreSQL + Real Supply Chain)
# ---------------------------------------------------------------------------


def _dispatch_executive_tool(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    name: str,
    args: dict[str, Any],
    owner_id: int,
) -> dict[str, Any]:
    if name == "get_business_summary":
        return _tool_get_business_summary(conn)
    if name == "get_sales_report":
        return _tool_get_sales_report(conn, args)
    if name == "get_nhits_forecast":
        return _tool_get_nhits_forecast(conn, args)
    if name == "check_inventory_and_alerts":
        return _tool_check_inventory_and_alerts(conn)
    if name == "get_stock_movements":
        return _tool_get_stock_movements(conn, args)
    if name == "list_supplier_orders":
        return _tool_list_supplier_orders(conn, str(args.get("status") or ""))
    if name == "list_pending_partnerships":
        return _tool_list_pending_partnerships(conn)
    if name == "list_action_proposals":
        return _tool_list_action_proposals(conn, args)
    if name == "get_audit_logs":
        return _tool_get_audit_logs(conn, args)
    if name == "list_active_menus":
        return _tool_list_active_menus(conn, args)
    if name == "get_business_rules":
        return _tool_get_business_rules(conn)
    if name == "check_table_availability":
        return _tool_check_table_availability(conn, args)
    if name == "dispatch_draft_supplier_orders":
        raw_ids = args.get("order_ids")
        order_ids = [int(x) for x in raw_ids] if isinstance(raw_ids, list) else []
        note = str(args["note"]) if args.get("note") else None
        return _tool_dispatch_draft_supplier_orders(conn, order_ids=order_ids, owner_id=owner_id, note=note)
    if name == "switch_fallback_supplier":
        po_code = str(args.get("po_code") or "").strip()
        return _tool_switch_fallback_supplier(conn, po_code=po_code, owner_id=owner_id)
    if name == "approve_partnership_and_lock_room":
        return _tool_approve_partnership_and_lock_room(conn, args=args, owner_id=owner_id)
    if name == "create_promo_proposal":
        return _tool_create_promo_proposal(conn, args=args, owner_id=owner_id)
    if name == "decide_promo_proposal":
        return _tool_decide_promo_proposal(conn, args=args, owner_id=owner_id)
    if name == "publish_menu_bundling_promo":
        return _tool_publish_menu_bundling_promo(conn, args=args, owner_id=owner_id)
    if name == "update_business_guardrail":
        return _tool_update_business_guardrail(conn, args=args, owner_id=owner_id)
    if name == "trigger_supply_chain_scan":
        return _tool_trigger_supply_chain_scan(conn, owner_id=owner_id)
    return {"error": f"Tool '{name}' tidak dikenali."}


def _tool_get_business_summary(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    with conn.cursor() as cur:
        cur.execute(
            "SELECT COALESCE(SUM(total_idr), 0) AS rev, COUNT(*) AS cnt "
            "FROM sales_transactions WHERE sold_at >= NOW() - INTERVAL '14 days'"
        )
        r14 = cur.fetchone()
        cur.execute(
            "SELECT COALESCE(SUM(total_idr), 0) AS rev "
            "FROM sales_transactions WHERE sold_at >= NOW() - INTERVAL '30 days'"
        )
        r30 = cur.fetchone()
        cur.execute(
            """
            SELECT COALESCE(SUM(q50), 0) AS proj
            FROM forecast_results
            WHERE target_type = 'revenue'
              AND forecast_run_id = (SELECT id FROM forecast_runs WHERE status = 'completed' ORDER BY run_at DESC LIMIT 1)
            """
        )
        proj = cur.fetchone()
        cur.execute("SELECT COUNT(*) AS cnt FROM ingredients WHERE is_active = TRUE AND current_stock <= reorder_point")
        low_stock = int(cur.fetchone()["cnt"] or 0)
        cur.execute("SELECT COUNT(*) AS cnt FROM stock_alerts WHERE status IN ('notified_owner', 'po_dispatched')")
        active_alerts = int(cur.fetchone()["cnt"] or 0)
        cur.execute("SELECT COUNT(*) AS cnt FROM supplier_orders WHERE status = 'draft'")
        draft_pos = int(cur.fetchone()["cnt"] or 0)
        cur.execute(
            "SELECT COUNT(*) AS cnt FROM partnership_inquiries "
            "WHERE status IN ('new', 'clarification_pending', 'pending_decision')"
        )
        pending_partnerships = int(cur.fetchone()["cnt"] or 0)
        cur.execute("SELECT COUNT(*) AS cnt FROM agent_action_proposals WHERE status = 'pending_approval'")
        pending_proposals = int(cur.fetchone()["cnt"] or 0)

    return {
        "revenue_14d_idr": int(r14["rev"] or 0),
        "revenue_30d_idr": int(r30["rev"] or 0),
        "projected_revenue_30d_idr": int(round(float(proj["proj"] or 0))),
        "transactions_14d": int(r14["cnt"] or 0),
        "low_stock_ingredients_count": low_stock,
        "active_stock_alerts": active_alerts,
        "draft_supplier_orders": draft_pos,
        "pending_partnerships": pending_partnerships,
        "pending_proposals": pending_proposals,
    }


def _tool_check_inventory_and_alerts(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT id, sku, name, current_stock, reorder_point, unit, unit_cost_idr
            FROM ingredients
            WHERE is_active = TRUE AND current_stock <= reorder_point
            ORDER BY (current_stock / NULLIF(reorder_point, 0)) ASC NULLS FIRST
            LIMIT 15
            """
        )
        critical = [
            {
                "id": int(r["id"]),
                "sku": str(r["sku"]),
                "name": str(r["name"]),
                "current_stock": float(r["current_stock"]),
                "reorder_point": float(r["reorder_point"]),
                "unit": str(r["unit"]),
                "unit_cost_idr": int(r["unit_cost_idr"]),
            }
            for r in cur.fetchall()
        ]

        cur.execute(
            """
            SELECT sa.id, sa.alert_code, sa.ingredient_id, i.sku AS ingredient_sku, i.name AS ingredient_name,
                   sa.projected_demand_30d, sa.current_stock_snapshot, sa.rop_suggested,
                   sa.recommended_order_qty, sa.status, sa.severity, sa.created_at
            FROM stock_alerts sa
            LEFT JOIN ingredients i ON i.id = sa.ingredient_id
            ORDER BY sa.created_at DESC
            LIMIT 10
            """
        )
        alerts = [
            {
                "id": int(a["id"]),
                "alert_code": str(a["alert_code"]),
                "ingredient_id": int(a["ingredient_id"]),
                "ingredient_sku": a.get("ingredient_sku"),
                "ingredient_name": a.get("ingredient_name"),
                "projected_demand_30d": float(a["projected_demand_30d"]),
                "current_stock_snapshot": float(a["current_stock_snapshot"]),
                "rop_suggested": float(a["rop_suggested"]),
                "recommended_order_qty": float(a["recommended_order_qty"]),
                "status": str(a["status"]),
                "severity": str(a["severity"]),
                "created_at": str(a["created_at"]),
            }
            for a in cur.fetchall()
        ]

    return {"critical_ingredients": critical, "recent_alerts": alerts}


def _tool_list_supplier_orders(conn: psycopg.Connection[dict[str, Any]], status: str = "") -> dict[str, Any]:
    normalized_status = status.strip().lower()
    if normalized_status == "dispatched":
        normalized_status = "sent_by_ai"
    elif normalized_status == "confirmed":
        normalized_status = "confirmed_by_supplier"

    with conn.cursor() as cur:
        sql = """
            SELECT so.id, so.po_code, s.name AS supplier_name, so.status, so.total_idr,
                   so.expected_delivery_date, so.items, so.pdf_storage_path
            FROM supplier_orders so
            LEFT JOIN suppliers s ON s.id = so.supplier_id
        """
        params: list[Any] = []
        if normalized_status:
            sql += " WHERE so.status = %s"
            params.append(normalized_status)
        sql += " ORDER BY so.created_at DESC LIMIT 15"
        cur.execute(sql, params)
        orders = [
            {
                "id": int(o["id"]),
                "po_code": str(o["po_code"]),
                "supplier": o.get("supplier_name"),
                "status": str(o["status"]),
                "total_idr": int(o["total_idr"]),
                "expected_delivery_date": str(o["expected_delivery_date"]) if o.get("expected_delivery_date") else None,
                "items": o.get("items") or [],
            }
            for o in cur.fetchall()
        ]

    return {"orders": orders}


def _tool_get_sales_report(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    days = max(1, min(90, int(args.get("days") or 14)))
    category = str(args.get("category") or "").strip()

    where_parts = ["st.sold_at >= NOW() - (%s || ' days')::interval"]
    params: list[Any] = [days]
    if category:
        where_parts.append("(m.category ILIKE %s OR COALESCE(m.display_category, '') ILIKE %s)")
        like_cat = f"%{category}%"
        params.extend([like_cat, like_cat])
    where_sql = " AND ".join(where_parts)

    with conn.cursor() as cur:
        cur.execute(
            f"""
            SELECT COALESCE(SUM(st.total_idr), 0) AS total_rev,
                   COALESCE(SUM(st.quantity), 0) AS total_qty,
                   COUNT(*) AS tx_count
            FROM sales_transactions st
            LEFT JOIN menu_items m ON m.id = st.menu_item_id
            WHERE {where_sql}
            """,
            params,
        )
        totals = cur.fetchone()

        cur.execute(
            f"""
            SELECT m.sku, m.name, COALESCE(m.display_category, m.category) AS category,
                   SUM(st.quantity) AS qty_sold,
                   SUM(st.total_idr) AS revenue_idr
            FROM sales_transactions st
            JOIN menu_items m ON m.id = st.menu_item_id
            WHERE {where_sql}
            GROUP BY m.id, m.sku, m.name, m.display_category, m.category
            ORDER BY revenue_idr DESC
            LIMIT 12
            """,
            params,
        )
        top_menus = [
            {
                "sku": str(r["sku"]),
                "name": str(r["name"]),
                "category": str(r["category"]),
                "qty_sold": int(r["qty_sold"] or 0),
                "revenue_idr": int(r["revenue_idr"] or 0),
            }
            for r in cur.fetchall()
        ]

        cur.execute(
            f"""
            SELECT st.sold_at::date AS sale_date,
                   SUM(st.total_idr) AS revenue_idr,
                   SUM(st.quantity) AS qty_sold,
                   COUNT(*) AS tx_count
            FROM sales_transactions st
            LEFT JOIN menu_items m ON m.id = st.menu_item_id
            WHERE {where_sql}
            GROUP BY st.sold_at::date
            ORDER BY sale_date DESC
            LIMIT 14
            """,
            params,
        )
        daily = [
            {
                "date": str(r["sale_date"]),
                "revenue_idr": int(r["revenue_idr"] or 0),
                "qty_sold": int(r["qty_sold"] or 0),
                "tx_count": int(r["tx_count"] or 0),
            }
            for r in cur.fetchall()
        ]

    return {
        "period_days": days,
        "category_filter": category or None,
        "total_revenue_idr": int(totals["total_rev"] or 0),
        "total_qty_sold": int(totals["total_qty"] or 0),
        "transactions_count": int(totals["tx_count"] or 0),
        "top_menus": top_menus,
        "daily_breakdown": daily,
    }


def _tool_get_nhits_forecast(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    target = str(args.get("target") or "revenue").strip().lower()
    ingredient_keyword = str(args.get("ingredient_keyword") or "").strip()
    horizon_days = max(1, min(30, int(args.get("horizon_days") or 30)))

    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT id, run_code, horizon_days, model_used, wape, mae, mape, confidence_status, run_at
            FROM forecast_runs
            WHERE status = 'completed'
            ORDER BY run_at DESC
            LIMIT 1
            """
        )
        run = cur.fetchone()
        if not run:
            return {"has_forecast": False, "message": "Belum ada hasil prediksi N-HiTS yang selesai."}

        run_info = {
            "run_code": str(run["run_code"]),
            "model_used": str(run.get("model_used") or "N-HiTS"),
            "horizon_days": int(run.get("horizon_days") or 30),
            "wape": float(run["wape"]) if run.get("wape") is not None else None,
            "mae": float(run["mae"]) if run.get("mae") is not None else None,
            "mape": float(run["mape"]) if run.get("mape") is not None else None,
            "confidence_status": str(run.get("confidence_status") or ""),
            "run_at": str(run["run_at"]),
        }

        if target == "ingredient" or ingredient_keyword:
            sql = """
                SELECT i.id, i.sku, i.name, i.unit, i.current_stock, i.reorder_point,
                       SUM(fr.q50) AS total_q50,
                       SUM(fr.q10) AS total_q10,
                       SUM(fr.q90) AS total_q90
                FROM forecast_results fr
                JOIN ingredients i ON i.id = fr.target_id
                WHERE fr.forecast_run_id = %s
                  AND fr.target_type = 'ingredient'
                  AND fr.forecast_date <= (CURRENT_DATE + %s)
            """
            params: list[Any] = [run["id"], horizon_days]
            if ingredient_keyword:
                sql += " AND (i.name ILIKE %s OR i.sku ILIKE %s)"
                kw = f"%{ingredient_keyword}%"
                params.extend([kw, kw])
            sql += " GROUP BY i.id, i.sku, i.name, i.unit, i.current_stock, i.reorder_point ORDER BY total_q50 DESC LIMIT 15"
            cur.execute(sql, params)
            rows = [
                {
                    "sku": str(r["sku"]),
                    "name": str(r["name"]),
                    "unit": str(r["unit"]),
                    "current_stock": float(r["current_stock"]),
                    "reorder_point": float(r["reorder_point"]),
                    "projected_q10": round(float(r["total_q10"] or 0), 2),
                    "projected_q50": round(float(r["total_q50"] or 0), 2),
                    "projected_q90": round(float(r["total_q90"] or 0), 2),
                }
                for r in cur.fetchall()
            ]
            return {"has_forecast": True, "run": run_info, "horizon_days": horizon_days, "ingredient_forecasts": rows}

        cur.execute(
            """
            SELECT forecast_date, q10, q50, q90
            FROM forecast_results
            WHERE forecast_run_id = %s
              AND target_type = 'revenue'
              AND target_id IS NULL
            ORDER BY forecast_date ASC
            LIMIT %s
            """,
            (run["id"], horizon_days),
        )
        points = [
            {
                "date": str(r["forecast_date"]),
                "q10_idr": int(round(float(r["q10"] or 0))),
                "q50_idr": int(round(float(r["q50"] or 0))),
                "q90_idr": int(round(float(r["q90"] or 0))),
            }
            for r in cur.fetchall()
        ]
        return {
            "has_forecast": True,
            "run": run_info,
            "horizon_days": len(points),
            "total_projected_q10_idr": sum(p["q10_idr"] for p in points),
            "total_projected_q50_idr": sum(p["q50_idr"] for p in points),
            "total_projected_q90_idr": sum(p["q90_idr"] for p in points),
            "daily_points": points[:14],
        }


def _tool_get_stock_movements(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    keyword = str(args.get("ingredient_keyword") or "").strip()
    movement_type = str(args.get("movement_type") or "").strip()
    limit = max(1, min(50, int(args.get("limit") or 20)))

    sql = """
        SELECT sm.id, i.sku, i.name AS ingredient_name, i.unit,
               sm.movement_type, sm.quantity, sm.reason, sm.created_at
        FROM stock_movements sm
        JOIN ingredients i ON i.id = sm.ingredient_id
        WHERE 1=1
    """
    params: list[Any] = []
    if keyword:
        sql += " AND (i.name ILIKE %s OR i.sku ILIKE %s)"
        kw = f"%{keyword}%"
        params.extend([kw, kw])
    if movement_type:
        sql += " AND sm.movement_type = %s"
        params.append(movement_type)
    sql += " ORDER BY sm.created_at DESC LIMIT %s"
    params.append(limit)

    with conn.cursor() as cur:
        cur.execute(sql, params)
        rows = [
            {
                "sku": str(r["sku"]),
                "ingredient_name": str(r["ingredient_name"]),
                "movement_type": str(r["movement_type"]),
                "quantity": float(r["quantity"]),
                "unit": str(r["unit"]),
                "reason": r.get("reason"),
                "created_at": str(r["created_at"]),
            }
            for r in cur.fetchall()
        ]

    return {"movements_count": len(rows), "movements": rows}


def _tool_list_action_proposals(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    status = str(args.get("status") or "").strip().lower()
    limit = max(1, min(30, int(args.get("limit") or 15)))

    sql = """
        SELECT proposal_code, proposal_type, tier, status, title, summary,
               confidence_level, rejection_reason, payload, created_at, decided_at
        FROM agent_action_proposals
    """
    params: list[Any] = []
    if status:
        sql += " WHERE status = %s"
        params.append(status)
    sql += " ORDER BY created_at DESC LIMIT %s"
    params.append(limit)

    with conn.cursor() as cur:
        cur.execute(sql, params)
        proposals = [
            {
                "proposal_code": str(p["proposal_code"]),
                "proposal_type": str(p["proposal_type"]),
                "tier": int(p["tier"] or 1),
                "status": str(p["status"]),
                "title": str(p["title"]),
                "summary": p.get("summary"),
                "confidence_level": p.get("confidence_level"),
                "rejection_reason": p.get("rejection_reason"),
                "payload": p.get("payload") or {},
                "created_at": str(p["created_at"]),
                "decided_at": str(p["decided_at"]) if p.get("decided_at") else None,
            }
            for p in cur.fetchall()
        ]

    return {"proposals_count": len(proposals), "proposals": proposals}


def _tool_get_audit_logs(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    tool_name = str(args.get("tool_name") or "").strip()
    status = str(args.get("status") or "").strip().lower()
    limit = max(1, min(40, int(args.get("limit") or 20)))

    sql = """
        SELECT id, tool_name, actor_type, actor_id, tier, status,
               input_summary, output_summary, execution_ms, created_at
        FROM agent_audit_logs
        WHERE 1=1
    """
    params: list[Any] = []
    if tool_name:
        sql += " AND tool_name ILIKE %s"
        params.append(f"%{tool_name}%")
    if status:
        sql += " AND status = %s"
        params.append(status)
    sql += " ORDER BY created_at DESC LIMIT %s"
    params.append(limit)

    with conn.cursor() as cur:
        cur.execute(sql, params)
        logs = [
            {
                "id": int(l["id"]),
                "tool_name": str(l["tool_name"]),
                "actor_type": str(l["actor_type"]),
                "actor_id": l.get("actor_id"),
                "tier": int(l["tier"] or 1),
                "status": str(l["status"]),
                "input_summary": l.get("input_summary"),
                "output_summary": l.get("output_summary"),
                "execution_ms": l.get("execution_ms"),
                "created_at": str(l["created_at"]),
            }
            for l in cur.fetchall()
        ]

    return {"logs_count": len(logs), "logs": logs}


def _tool_list_pending_partnerships(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT id, inquiry_code, organization_name, event_title, requested_date,
                   guests_estimate, budget_idr, status, fit_score
            FROM partnership_inquiries
            WHERE status IN ('new', 'clarification_pending', 'pending_decision')
            ORDER BY COALESCE(fit_score, 0) DESC, created_at DESC
            LIMIT 10
            """
        )
        rows = [
            {
                "id": int(r["id"]),
                "inquiry_code": str(r["inquiry_code"]),
                "organization_name": str(r["organization_name"]),
                "event_title": str(r["event_title"]),
                "requested_date": str(r["requested_date"]) if r.get("requested_date") else None,
                "guests_estimate": int(r["guests_estimate"]) if r.get("guests_estimate") is not None else None,
                "budget_idr": int(r["budget_idr"]) if r.get("budget_idr") is not None else None,
                "status": str(r["status"]),
                "fit_score": float(r["fit_score"]) if r.get("fit_score") is not None else None,
            }
            for r in cur.fetchall()
        ]
    return {"partnerships": rows}


def _tool_list_active_menus(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    sql = """
        SELECT sku, name, category, display_category, price_idr, cogs_idr,
               margin_pct, is_featured, description, promo_bundle_meta
        FROM menu_items
        WHERE is_available = TRUE
    """
    params: list[Any] = []

    if args.get("max_price_idr"):
        sql += " AND price_idr <= %s"
        params.append(int(args["max_price_idr"]))

    if args.get("category"):
        cat = f"%{str(args['category']).strip()}%"
        sql += " AND (category ILIKE %s OR COALESCE(display_category, '') ILIKE %s)"
        params.extend([cat, cat])

    if args.get("keyword"):
        kw = f"%{str(args['keyword']).strip()}%"
        sql += " AND (name ILIKE %s OR COALESCE(description, '') ILIKE %s)"
        params.extend([kw, kw])

    sql += " ORDER BY category ASC, name ASC LIMIT 200"

    with conn.cursor() as cur:
        cur.execute(sql, params)
        items = [
            {
                "sku": str(m["sku"]),
                "name": str(m["name"]),
                "category": str(m.get("display_category") or m["category"]),
                "price_idr": int(m["price_idr"]),
                "cogs_idr": int(m["cogs_idr"]),
                "margin_pct": float(m["margin_pct"] or 0),
                "is_featured": bool(m.get("is_featured")),
                "description": m.get("description"),
                "promo_bundle_meta": m.get("promo_bundle_meta"),
            }
            for m in cur.fetchall()
        ]

    return {"total_available_menus": len(items), "menus": items}


def _tool_get_business_rules(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    with conn.cursor() as cur:
        cur.execute("SELECT key, label, value, description FROM business_rules ORDER BY id ASC")
        rules = [dict(r) for r in cur.fetchall()]
    return {"rules": rules}


def _tool_check_table_availability(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    cleanup_expired_confirmations(conn)
    party_size = max(1, int(args.get("party_size") or 2))
    date_str = str(args.get("date") or datetime.now(WIB).strftime("%Y-%m-%d"))
    time_str = str(args.get("time") or "18:00")
    area = str(args.get("area") or "").strip()

    try:
        start_dt = datetime.strptime(f"{date_str[:10]} {time_str[:5]}", "%Y-%m-%d %H:%M").replace(tzinfo=WIB)
    except ValueError:
        start_dt = datetime.now(WIB) + timedelta(hours=2)
    end_dt = start_dt + timedelta(hours=2)

    with conn.cursor() as cur:
        sql = """
            SELECT t.id, t.code, t.name, t.capacity, t.area
            FROM tables t
            WHERE t.capacity >= %s
              AND t.status != 'maintenance'
              AND NOT EXISTS (
                  SELECT 1 FROM reservations r
                  WHERE r.table_id = t.id
                    AND r.status IN ('awaiting_confirmation', 'pending_approval', 'confirmed')
                    AND r.start_time < %s
                    AND r.end_time > %s
              )
        """
        params: list[Any] = [party_size, end_dt, start_dt]
        if area:
            sql += " AND t.area = %s"
            params.append(area)
        sql += " ORDER BY t.capacity ASC"
        cur.execute(sql, params)
        tables = [dict(r) for r in cur.fetchall()]

    return {
        "requested_slot": f"{start_dt.strftime('%Y-%m-%d %H:%M')} - {end_dt.strftime('%H:%M')} WIB",
        "party_size": party_size,
        "available_tables": tables,
    }


def _tool_dispatch_draft_supplier_orders(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    order_ids: list[int],
    owner_id: int,
    note: str | None = None,
) -> dict[str, Any]:
    with conn.cursor() as cur:
        if order_ids:
            cur.execute(
                """
                SELECT id, po_code, total_idr
                FROM supplier_orders
                WHERE id = ANY(%s) AND status IN ('draft', 'rejected_by_supplier', 'expired_unconfirmed')
                ORDER BY created_at ASC
                """,
                (order_ids,),
            )
        else:
            cur.execute(
                """
                SELECT id, po_code, total_idr
                FROM supplier_orders
                WHERE status IN ('draft', 'rejected_by_supplier', 'expired_unconfirmed')
                ORDER BY created_at ASC
                LIMIT 10
                """
            )
        candidates = cur.fetchall()

    dispatched_orders: list[dict[str, Any]] = []
    dispatched_codes: list[str] = []
    blocked: list[dict[str, Any]] = []

    for c in candidates:
        try:
            res = dispatch_supplier_po(
                conn,
                order_id=int(c["id"]),
                owner_id=owner_id,
                note=note or "Dieksekusi melalui Executive Command Center FastAPI",
            )
            dispatched_codes.append(str(res["po_code"]))
            dispatched_orders.append(
                {
                    "po_code": res["po_code"],
                    "supplier_name": res["supplier_name"],
                    "supplier_email": res.get("supplier_email"),
                    "total_idr": int(c["total_idr"]),
                    "pdf_storage_path": res["pdf_storage_path"],
                    "confirm_url": res["confirm_url"],
                    "confirm_deadline_wib": res.get("confirm_deadline_wib"),
                    "email_subject": res.get("email_subject"),
                    "ai_generated": res.get("ai_generated"),
                    "email_sent": res.get("email_sent"),
                    "deliveries": res["deliveries"],
                }
            )
        except ValueError as exc:
            blocked.append({"po_code": str(c["po_code"]), "reason": str(exc)})
        except Exception:
            blocked.append({
                "po_code": str(c["po_code"]),
                "reason": "Pengiriman PO sementara gagal diproses oleh sistem.",
            })

    return {
        "dispatched_count": len(dispatched_orders),
        "dispatched_po_numbers": dispatched_codes,
        "orders": dispatched_orders,
        "blocked": blocked,
        "message": (
            f"{len(dispatched_orders)} PO resmi beserta PDF telah dikirim ke mitra pemasok."
            if dispatched_orders
            else "Tidak ada draf PO yang memenuhi syarat untuk dikirim."
        ),
    }


def _tool_switch_fallback_supplier(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    po_code: str,
    owner_id: int,
) -> dict[str, Any]:
    with conn.cursor() as cur:
        if po_code:
            cur.execute("SELECT * FROM supplier_orders WHERE UPPER(po_code) = %s LIMIT 1", (po_code.upper(),))
        else:
            cur.execute(
                "SELECT * FROM supplier_orders WHERE status IN ('rejected_by_supplier', 'draft', 'sent_by_ai') "
                "ORDER BY updated_at DESC LIMIT 1"
            )
        order = cur.fetchone()
        if not order:
            return {"switched": False, "message": "Tidak ditemukan PO aktif yang dapat dialihkan ke mitra cadangan."}

        cur.execute(
            "SELECT * FROM suppliers WHERE is_active = TRUE AND id != %s ORDER BY rating DESC LIMIT 1",
            (order["supplier_id"],),
        )
        fallback = cur.fetchone()
        if not fallback:
            return {"switched": False, "message": "Belum ada mitra pemasok cadangan aktif yang terdaftar."}

        cur.execute(
            """
            UPDATE supplier_orders
            SET supplier_id = %s,
                status = 'draft',
                expected_delivery_date = CURRENT_DATE + %s,
                notes = COALESCE(notes, '') || %s,
                updated_at = NOW()
            WHERE id = %s
            """,
            (
                fallback["id"],
                int(fallback["lead_time_days"]),
                f" | Dialihkan ke mitra cadangan {fallback['name']}",
                order["id"],
            ),
        )

    res = dispatch_supplier_po(
        conn,
        order_id=int(order["id"]),
        owner_id=owner_id,
        note=f"Pengalihan ke {fallback['name']}",
    )
    record_audit_log(
        conn,
        tool_name="switch_fallback_supplier",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"po_code": order["po_code"], "new_supplier": fallback["code"]},
        output_summary={"dispatched": True},
        status="success",
        execution_ms=5,
    )
    return {
        "switched": True,
        "po_code": res["po_code"],
        "new_supplier_name": fallback["name"],
        "orders": [
            {
                "po_code": res["po_code"],
                "supplier_name": res["supplier_name"],
                "total_idr": int(order["total_idr"]),
                "pdf_storage_path": res["pdf_storage_path"],
                "confirm_url": res["confirm_url"],
                "deliveries": res["deliveries"],
            }
        ],
        "message": f"PO {order['po_code']} dialihkan ke {fallback['name']} dan dikirim beserta PDF resmi.",
    }


def _tool_approve_partnership_and_lock_room(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    args: dict[str, Any],
    owner_id: int,
) -> dict[str, Any]:
    cleanup_expired_confirmations(conn)
    code = str(args.get("inquiry_code") or "").strip().upper()
    lock_vip = bool(args.get("lock_vip_room", False))
    start_time_str = str(args.get("start_time") or "18:00")
    end_time_str = str(args.get("end_time") or "21:00")

    settings = get_settings()
    plain_token, token_hash, expires_at = generate_confirmation_token(ttl_hours=48)
    confirm_url = f"{settings.web_app_url.rstrip('/')}/kerjasama/konfirmasi/{plain_token}"

    with conn.cursor() as cur:
        cur.execute("SELECT * FROM partnership_inquiries WHERE UPPER(inquiry_code) = %s LIMIT 1", (code,))
        inquiry = cur.fetchone()
        if not inquiry:
            return {"approved": False, "message": f"Proposal dengan kode '{code}' tidak ditemukan."}

        booking_code: str | None = None
        locked_table: str | None = None
        schedule_label: str | None = None

        if lock_vip:
            target_date = inquiry.get("requested_date") or (datetime.now(WIB).date() + timedelta(days=2))
            try:
                start_h, start_m = [int(x) for x in start_time_str.split(":")[:2]]
                end_h, end_m = [int(x) for x in end_time_str.split(":")[:2]]
            except ValueError:
                start_h, start_m, end_h, end_m = 18, 0, 21, 0

            start_dt = datetime(target_date.year, target_date.month, target_date.day, start_h, start_m, tzinfo=WIB)
            end_dt = datetime(target_date.year, target_date.month, target_date.day, end_h, end_m, tzinfo=WIB)
            if end_dt <= start_dt:
                end_dt = start_dt + timedelta(hours=3)

            cur.execute(
                "SELECT * FROM tables WHERE area = 'meeting_corner' AND status != 'maintenance' ORDER BY capacity DESC LIMIT 1"
            )
            vip_table = cur.fetchone()
            if not vip_table:
                cur.execute("SELECT * FROM tables WHERE status != 'maintenance' ORDER BY capacity DESC LIMIT 1")
                vip_table = cur.fetchone()

            if vip_table:
                # Strict FOR UPDATE anti double-booking check.
                cur.execute(
                    """
                    SELECT id FROM reservations
                    WHERE table_id = %s
                      AND status IN ('awaiting_confirmation', 'pending_approval', 'confirmed')
                      AND start_time < %s
                      AND end_time > %s
                    FOR UPDATE
                    """,
                    (vip_table["id"], end_dt, start_dt),
                )
                if cur.fetchone():
                    return {
                        "approved": False,
                        "conflict": True,
                        "message": (
                            f"Ruang {vip_table['code']} ({vip_table['name']}) sudah terisi pada "
                            f"{target_date} pukul {start_h:02d}:{start_m:02d}-{end_h:02d}:{end_m:02d} WIB."
                        ),
                    }

                booking_code = f"RSV-{secrets.token_hex(3).upper()}"
                cur.execute(
                    """
                    INSERT INTO reservations
                        (booking_code, user_id, customer_name, contact, customer_email, table_id, start_time, end_time,
                         party_size, status, tier, is_vip, notes, confirmation_channel, confirmation_expires_at, created_at, updated_at)
                    VALUES
                        (%s, %s, %s, %s, %s, %s, %s, %s, %s, 'awaiting_confirmation', 3, TRUE, %s, 'email_smtp', %s, NOW(), NOW())
                    """,
                    (
                        booking_code,
                        inquiry.get("user_id"),
                        f"{inquiry['organization_name']} ({inquiry['contact_name']})",
                        inquiry.get("contact_phone") or inquiry.get("contact_email") or "-",
                        inquiry.get("contact_email"),
                        vip_table["id"],
                        start_dt,
                        end_dt,
                        max(2, int(inquiry.get("guests_estimate") or 12)),
                        f"Ruang sementara kerja sama {inquiry['inquiry_code']}: {inquiry['event_title']} (menunggu konfirmasi email mitra 2x24 jam)",
                        expires_at,
                    ),
                )
                locked_table = f"{vip_table['code']} · {vip_table['name']}"
                schedule_label = f"{target_date} {start_h:02d}:{start_m:02d}-{end_h:02d}:{end_m:02d} WIB"

        params = dict(inquiry.get("extracted_params") or {})
        if booking_code:
            params["locked_booking_code"] = booking_code
        cur.execute(
            """
            UPDATE partnership_inquiries
            SET status = 'approved_awaiting_confirmation',
                confirmation_token_hash = %s,
                confirmation_expires_at = %s,
                extracted_params = %s::jsonb,
                updated_at = NOW()
            WHERE id = %s
            """,
            (token_hash, expires_at, json.dumps(params), inquiry["id"]),
        )

    email_status = "no_email"
    email_detail: str | None = None
    recipient_email = str(inquiry.get("contact_email") or "").strip()
    if recipient_email:
        email_status, email_detail = send_partnership_approval_email(
            to_email=recipient_email,
            inquiry=inquiry,
            confirm_url=confirm_url,
            expires_at=expires_at,
            locked_table=locked_table,
            schedule_label=schedule_label,
            booking_code=booking_code,
        )
        if email_status == "sent":
            with conn.cursor() as cur:
                cur.execute(
                    "UPDATE partnership_inquiries SET approval_email_sent_at = NOW(), updated_at = NOW() WHERE id = %s",
                    (inquiry["id"],),
                )

    if booking_code and locked_table:
        create_notification(
            conn,
            role_target="manager",
            notif_type="partnership_approved",
            title=f"Kerja Sama Disetujui Pemilik: {inquiry['organization_name']}",
            body=f"Ruang {locked_table} disiapkan ({booking_code}) untuk {inquiry['event_title']} ({schedule_label}). Menunggu konfirmasi email mitra 2x24 jam.",
            action_url="/manager/operasional-ruang",
            payload={"inquiry_code": inquiry["inquiry_code"], "booking_code": booking_code},
        )

    record_audit_log(
        conn,
        tool_name="approve_partnership_and_lock_room",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"inquiry_code": inquiry["inquiry_code"], "lock_vip_room": lock_vip},
        output_summary={
            "status": "approved_awaiting_confirmation",
            "locked_table": locked_table,
            "booking_code": booking_code,
            "email_status": email_status,
            "recipient_email": recipient_email,
        },
        status="success",
        execution_ms=5,
    )

    return {
        "approved": True,
        "inquiry_code": inquiry["inquiry_code"],
        "organization_name": inquiry["organization_name"],
        "event_title": inquiry["event_title"],
        "booking_code": booking_code,
        "table": locked_table,
        "schedule": schedule_label,
        "email_status": email_status,
        "confirm_deadline_hours": 48,
        "message": (
            f"Proposal {inquiry['inquiry_code']} disetujui Pemilik"
            + (f" dan ruang {locked_table} disiapkan ({booking_code})" if booking_code else "")
            + f". Email konfirmasi 2x24 jam ke {recipient_email or 'mitra'}: {email_status}."
        ),
    }


def _tool_create_promo_proposal(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    args: dict[str, Any],
    owner_id: int,
) -> dict[str, Any]:
    rules = fetch_business_rules(conn)
    min_margin = float(rules.get("min_promo_margin_pct", 35.0))
    estimated_margin = float(args.get("estimated_margin_pct") or 38.0)

    if estimated_margin < min_margin:
        return {
            "created": False,
            "reason": f"Estimasi margin {estimated_margin}% di bawah guardrail minimum {min_margin}%.",
            "message": f"Ditolak guardrail: margin {estimated_margin}% < {min_margin}%.",
        }

    proposal_code = f"PRP-{secrets.token_hex(3).upper()}"
    title = str(args.get("title") or "Promo Bundling Akhir Pekan BRISE")[:180]
    summary = str(args.get("summary") or "Draf promo bundling yang disusun oleh Executive Command Agent.")
    payload = {
        "bundle_items": args.get("bundle_items") if isinstance(args.get("bundle_items"), list) else [],
        "promo_price_idr": int(args.get("promo_price_idr") or 45000),
        "estimated_margin_pct": estimated_margin,
    }
    ai_ref = f"ai-prp-{proposal_code.lower()}"

    with conn.cursor() as cur:
        cur.execute(
            """
            INSERT INTO agent_action_proposals
                (proposal_code, proposal_type, tier, status, title, summary, payload,
                 confidence_level, is_escalated_by_gate, ai_proposal_ref, created_at, updated_at)
            VALUES
                (%s, 'promo_bundling', 2, 'pending_approval', %s, %s, %s::jsonb,
                 'high_confidence', FALSE, %s, NOW(), NOW())
            RETURNING id
            """,
            (proposal_code, title, summary, json.dumps(payload, ensure_ascii=False), ai_ref),
        )
        proposal_id = int(cur.fetchone()["id"])

    record_audit_log(
        conn,
        tool_name="create_promo_proposal",
        actor_type="agent",
        actor_id=owner_id,
        tier=2,
        input_summary={"title": title, "estimated_margin_pct": estimated_margin},
        output_summary={"proposal_id": proposal_id, "proposal_code": proposal_code, "status": "pending_approval"},
        status="success",
        execution_ms=5,
    )

    return {
        "created": True,
        "proposal_id": proposal_id,
        "proposal_code": proposal_code,
        "title": title,
        "estimated_margin_pct": estimated_margin,
        "status": "pending_approval",
        "message": f"Proposal {proposal_code} dibuat di antrean persetujuan (margin {estimated_margin}%).",
    }


def _tool_decide_promo_proposal(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    args: dict[str, Any],
    owner_id: int,
) -> dict[str, Any]:
    code = str(args.get("proposal_code") or "").strip().upper()
    decision = str(args.get("decision") or "approve").strip().lower()
    reason = str(args.get("rejection_reason") or "").strip()

    with conn.cursor() as cur:
        cur.execute("SELECT * FROM agent_action_proposals WHERE UPPER(proposal_code) = %s LIMIT 1", (code,))
        proposal = cur.fetchone()
        if not proposal:
            return {"updated": False, "message": f"Proposal {code} tidak ditemukan."}
        if proposal["status"] != "pending_approval":
            return {"updated": False, "message": f"Proposal {code} sudah berstatus {proposal['status']}."}

        if decision == "reject":
            final_reason = reason or "Ditolak oleh Pemilik melalui AI Command Center."
            new_status = "rejected"
            cur.execute(
                """
                UPDATE agent_action_proposals
                SET status = 'rejected', rejection_reason = %s, decided_by = %s, decided_at = NOW(), updated_at = NOW()
                WHERE id = %s
                """,
                (final_reason, owner_id, proposal["id"]),
            )
            cur.execute(
                """
                INSERT INTO agent_memories
                    (category, reference_type, reference_id, content, metadata, created_by, created_at, updated_at)
                VALUES
                    ('rejection_reason', 'App\\Models\\AgentActionProposal', %s, %s, %s::jsonb, %s, NOW(), NOW())
                """,
                (
                    proposal["id"],
                    final_reason,
                    json.dumps({"proposal_code": proposal["proposal_code"], "proposal_type": proposal["proposal_type"]}),
                    owner_id,
                ),
            )
        else:
            new_status = "executed"
            cur.execute(
                """
                UPDATE agent_action_proposals
                SET status = 'executed', decided_by = %s, decided_at = NOW(), executed_at = NOW(), updated_at = NOW()
                WHERE id = %s
                """,
                (owner_id, proposal["id"]),
            )

    record_audit_log(
        conn,
        tool_name="decide_promo_proposal",
        actor_type="user",
        actor_id=owner_id,
        tier=int(proposal.get("tier") or 2),
        input_summary={"proposal_code": proposal["proposal_code"], "decision": decision},
        output_summary={"status": new_status, "title": proposal["title"]},
        status="success",
        execution_ms=5,
    )

    return {
        "updated": True,
        "proposal_code": proposal["proposal_code"],
        "title": proposal["title"],
        "status": new_status,
        "message": (
            f"Proposal {proposal['proposal_code']} berhasil ditolak."
            if decision == "reject"
            else f"Proposal {proposal['proposal_code']} ({proposal['title']}) berhasil disetujui dan diaktifkan."
        ),
    }


def _tool_publish_menu_bundling_promo(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    args: dict[str, Any],
    owner_id: int,
) -> dict[str, Any]:
    rules = fetch_business_rules(conn)
    min_margin = float(rules.get("min_promo_margin_pct", 35.0))
    target_margin = max(min_margin, float(args.get("min_margin_pct") or 38.0))
    primary_sku = str(args.get("primary_sku") or "").strip().upper()
    partner_sku = str(args.get("partner_sku") or "").strip().upper()

    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT id, sku, name, category, price_idr, cogs_idr
            FROM menu_items
            WHERE is_available = TRUE
            ORDER BY is_featured DESC, price_idr ASC
            """
        )
        items = cur.fetchall()

    primary = next((m for m in items if primary_sku and str(m["sku"]).upper() == primary_sku), None)
    partner = next((m for m in items if partner_sku and str(m["sku"]).upper() == partner_sku), None)
    if not primary:
        primary = next((m for m in items if m["category"] == "coffee"), None)
    if not partner:
        partner = next((m for m in items if m["category"] == "pastry" and m["id"] != (primary["id"] if primary else None)), None)

    if not primary or not partner:
        return {"published": False, "message": "Data menu kopi atau pastry belum mencukupi untuk paket bundling."}

    normal_price = int(primary["price_idr"]) + int(partner["price_idr"])
    total_cogs = int(primary["cogs_idr"]) + int(partner["cogs_idr"])
    min_allowed = int(round((total_cogs / max(0.05, 1.0 - (target_margin / 100.0))) / 1000.0) * 1000)
    requested_price = int(args.get("bundle_price_idr") or round((normal_price * 0.88) / 1000.0) * 1000)
    bundle_price = max(min_allowed, requested_price)
    actual_margin = round(((bundle_price - total_cogs) / max(1, bundle_price)) * 100.0, 1)

    bundle_meta = {
        "active": True,
        "bundle_title": str(args.get("bundle_title") or f"Paket {primary['name']} + {partner['name']}"),
        "partner_sku": partner["sku"],
        "partner_name": partner["name"],
        "normal_price_idr": normal_price,
        "bundle_price_idr": bundle_price,
        "margin_pct": actual_margin,
        "activated_at": datetime.now().isoformat(),
    }

    with conn.cursor() as cur:
        cur.execute(
            "UPDATE menu_items SET promo_bundle_meta = %s::jsonb, updated_at = NOW() WHERE id = %s",
            (json.dumps(bundle_meta, ensure_ascii=False), primary["id"]),
        )

    record_audit_log(
        conn,
        tool_name="publish_menu_bundling_promo",
        actor_type="user",
        actor_id=owner_id,
        tier=2,
        input_summary={"primary_sku": primary["sku"], "partner_sku": partner["sku"], "min_margin_pct": target_margin},
        output_summary=bundle_meta,
        status="success",
        execution_ms=5,
    )

    return {
        "published": True,
        "bundle": bundle_meta,
        "message": f"{bundle_meta['bundle_title']} aktif (Rp {bundle_price:,}, margin {actual_margin}%).".replace(",", "."),
    }


def _tool_update_business_guardrail(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    args: dict[str, Any],
    owner_id: int,
) -> dict[str, Any]:
    allowed = {
        "plafon_po_idr": ("amount", int),
        "auto_restock_po_plafon_idr": ("amount", int),
        "min_promo_margin_pct": ("percentage", float),
        "supplier_sla_hours": ("hours", int),
        "max_auto_party_size": ("guests", int),
    }
    key = str(args.get("key") or "").strip()
    if key not in allowed:
        return {"updated": False, "message": f"Guardrail '{key}' tidak valid. Pilih: {', '.join(allowed.keys())}."}

    val_field, caster = allowed[key]
    try:
        raw_val = float(args["value"])
        if raw_val <= 0:
            raise ValueError
        cast_val = caster(round(raw_val)) if caster is int else round(raw_val, 2)
    except Exception:
        return {"updated": False, "message": "Nilai guardrail harus berupa angka positif."}

    with conn.cursor() as cur:
        cur.execute(
            """
            UPDATE business_rules
            SET value = %s::jsonb, updated_by = %s, updated_at = NOW()
            WHERE key = %s
            RETURNING label
            """,
            (json.dumps({val_field: cast_val}), owner_id, key),
        )
        updated = cur.fetchone()

    if not updated:
        return {"updated": False, "message": f"Aturan bisnis '{key}' tidak ditemukan di database."}

    record_audit_log(
        conn,
        tool_name="update_business_guardrail",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"key": key, "new_value": cast_val},
        output_summary={"updated": True, "label": updated["label"]},
        status="success",
        execution_ms=5,
    )

    return {
        "updated": True,
        "key": key,
        "label": updated["label"],
        "value": cast_val,
        "message": f"Guardrail '{updated['label']}' diperbarui menjadi {cast_val}.",
    }


def _tool_trigger_supply_chain_scan(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
) -> dict[str, Any]:
    scan_summary = evaluate_stock_alerts_and_orders(conn, forecast_run_id=None, triggered_by=owner_id)
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT sku, name, current_stock, reorder_point, unit
            FROM ingredients
            WHERE is_active = TRUE AND current_stock <= reorder_point
            ORDER BY sku ASC
            """
        )
        critical_items = [
            {
                "sku": str(r["sku"]),
                "name": str(r["name"]),
                "current_stock": float(r["current_stock"]),
                "reorder_point": float(r["reorder_point"]),
                "unit": str(r["unit"]),
            }
            for r in cur.fetchall()
        ]

    return {
        **scan_summary,
        "critical_ingredients_found": len(critical_items),
        "critical_items": critical_items,
    }


# ---------------------------------------------------------------------------
# OpenAI Tool Schemas for NVIDIA NIM
# ---------------------------------------------------------------------------


def _executive_tool_schemas() -> list[dict[str, Any]]:
    return [
        {
            "type": "function",
            "function": {
                "name": "get_business_summary",
                "description": "Membaca ringkasan kondisi bisnis BRISE: omzet 14 & 30 hari, proyeksi omzet N-HiTS 30 hari, jumlah transaksi, stok kritis, alert aktif, draf PO, proposal kemitraan pending, dan proposal AI pending.",
                "parameters": {"type": "object", "properties": {}},
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_sales_report",
                "description": "Membaca laporan penjualan detail: total omzet, jumlah terjual, top menu terlaris, dan rincian harian dalam rentang hari tertentu (1-90 hari).",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "days": {"type": "integer", "description": "Jumlah hari ke belakang (default 14, maks 90)."},
                        "category": {"type": "string", "description": "Filter kategori menu opsional."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_nhits_forecast",
                "description": "Membaca hasil prediksi Deep Learning N-HiTS terbaru untuk omzet total (revenue) atau konsumsi bahan baku (ingredient) sampai 30 hari ke depan.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "target": {"type": "string", "enum": ["revenue", "ingredient"], "description": "Target prediksi: revenue atau ingredient."},
                        "ingredient_keyword": {"type": "string", "description": "Nama/SKU bahan baku jika target=ingredient."},
                        "horizon_days": {"type": "integer", "description": "Rentang hari ke depan (default 30, maks 30)."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_stock_movements",
                "description": "Membaca riwayat keluar-masuk/mutasi stok bahan baku terbaru.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "ingredient_keyword": {"type": "string", "description": "Filter nama/SKU bahan baku."},
                        "movement_type": {"type": "string", "description": "Filter tipe pergerakan stok opsional."},
                        "limit": {"type": "integer", "description": "Jumlah baris terbaru (default 20, maks 50)."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "list_action_proposals",
                "description": "Membaca daftar proposal aksi AI (promo, PO, keputusan) beserta statusnya (pending_approval, executed, rejected).",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "status": {"type": "string", "description": "Filter status proposal opsional (pending_approval, executed, rejected)."},
                        "limit": {"type": "integer", "description": "Jumlah baris terbaru (default 15, maks 30)."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_audit_logs",
                "description": "Membaca audit log permanen aktivitas AI dan pengguna (khusus Owner).",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "tool_name": {"type": "string", "description": "Filter kata kunci nama tool opsional."},
                        "status": {"type": "string", "description": "Filter status opsional (success, failed, blocked)."},
                        "limit": {"type": "integer", "description": "Jumlah baris terbaru (default 20, maks 40)."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "check_inventory_and_alerts",
                "description": "Membaca daftar bahan baku yang stoknya di bawah Reorder Point (ROP) beserta alert stok terbaru berbasis N-HiTS.",
                "parameters": {"type": "object", "properties": {}},
            },
        },
        {
            "type": "function",
            "function": {
                "name": "list_supplier_orders",
                "description": "Membaca daftar Purchase Order (PO) ke mitra pemasok. Opsional filter status (draft, sent_by_ai, confirmed_by_supplier, rejected_by_supplier, delivered).",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "status": {
                            "type": "string",
                            "description": "Filter status PO (draft, sent_by_ai, confirmed_by_supplier, atau kosong untuk semua).",
                        }
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "list_pending_partnerships",
                "description": "Membaca daftar pengajuan kerja sama/kemitraan yang menunggu persetujuan Pemilik.",
                "parameters": {"type": "object", "properties": {}},
            },
        },
        {
            "type": "function",
            "function": {
                "name": "list_active_menus",
                "description": "Membaca katalog produk/menu tersedia di BRISE (SKU, nama, kategori, harga jual, HPP, margin, deskripsi). Kosongkan semua parameter untuk mengambil seluruh daftar produk.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "category": {"type": "string", "description": "Filter kategori opsional (coffee, pastry, non_coffee, food)."},
                        "max_price_idr": {"type": "integer", "description": "Batas harga maksimal dalam Rupiah."},
                        "keyword": {"type": "string", "description": "Kata kunci nama/deskripsi menu."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_business_rules",
                "description": "Membaca aturan bisnis & guardrail aktif (plafon PO, plafon PO otomatis, margin minimum promo, batas booking otomatis, SLA mitra).",
                "parameters": {"type": "object", "properties": {}},
            },
        },
        {
            "type": "function",
            "function": {
                "name": "check_table_availability",
                "description": "Mengecek meja atau Meeting Corner yang tersedia di database pada tanggal, jam, dan jumlah tamu tertentu.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "date": {"type": "string", "description": "Tanggal format YYYY-MM-DD."},
                        "time": {"type": "string", "description": "Jam format HH:MM (WIB)."},
                        "party_size": {"type": "integer", "description": "Jumlah tamu."},
                        "area": {"type": "string", "description": "Area opsional: indoor, outdoor, atau meeting_corner."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "dispatch_draft_supplier_orders",
                "description": "Mengeksekusi dan mengirim draf PO resmi (beserta PDF PO & link konfirmasi mitra) dengan validasi guardrail plafon PO.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "order_ids": {
                            "type": "array",
                            "items": {"type": "integer"},
                            "description": "Daftar ID PO yang akan dikirim. Kosongkan untuk mengirim semua draf PO yang valid.",
                        },
                        "note": {"type": "string", "description": "Catatan tambahan untuk mitra pemasok."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "switch_fallback_supplier",
                "description": "Mengalihkan sebuah PO ke mitra pemasok cadangan aktif lalu langsung mengirim ulang PO resmi beserta PDF.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "po_code": {"type": "string", "description": "Kode PO yang akan dialihkan (opsional, kosong untuk PO terbaru)."}
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "approve_partnership_and_lock_room",
                "description": "Menyetujui proposal kerja sama berdasarkan inquiry_code dan opsional mengunci Meeting Corner VIP dengan pengecekan anti bentrok jadwal.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "inquiry_code": {"type": "string", "description": "Kode proposal, misal PRT-XXXX."},
                        "lock_vip_room": {"type": "boolean", "description": "True jika ingin sekalian mengunci Meeting Corner VIP."},
                        "start_time": {"type": "string", "description": "Jam mulai format HH:MM (default 18:00)."},
                        "end_time": {"type": "string", "description": "Jam selesai format HH:MM (default 21:00)."},
                    },
                    "required": ["inquiry_code"],
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "create_promo_proposal",
                "description": "Membuat draf proposal promo/bundling baru di antrean persetujuan dengan validasi guardrail min_promo_margin_pct.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "title": {"type": "string", "description": "Judul promo bundling."},
                        "summary": {"type": "string", "description": "Ringkasan promo."},
                        "bundle_items": {"type": "array", "items": {"type": "string"}, "description": "Daftar nama menu dalam bundling."},
                        "promo_price_idr": {"type": "integer", "description": "Harga paket promo dalam Rupiah."},
                        "estimated_margin_pct": {"type": "number", "description": "Estimasi margin kotor dalam persen."},
                    },
                    "required": ["title", "estimated_margin_pct"],
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "decide_promo_proposal",
                "description": "Menyetujui (approve) atau menolak (reject) proposal promo AI berstatus pending_approval berdasarkan proposal_code.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "proposal_code": {"type": "string", "description": "Kode proposal, misal PRP-XXXXXX."},
                        "decision": {"type": "string", "enum": ["approve", "reject"], "description": "Keputusan Pemilik: approve atau reject."},
                        "rejection_reason": {"type": "string", "description": "Alasan penolakan jika decision=reject."},
                    },
                    "required": ["proposal_code", "decision"],
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "publish_menu_bundling_promo",
                "description": "Langsung mengaktifkan promo bundling menu di katalog rekomendasi pelanggan dengan validasi guardrail min_promo_margin_pct.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "primary_sku": {"type": "string", "description": "SKU menu utama (opsional)."},
                        "partner_sku": {"type": "string", "description": "SKU menu pendamping (opsional)."},
                        "bundle_title": {"type": "string", "description": "Nama paket bundling (opsional)."},
                        "bundle_price_idr": {"type": "integer", "description": "Harga bundling dalam Rupiah (opsional)."},
                        "min_margin_pct": {"type": "number", "description": "Target margin minimal dalam persen (opsional)."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "update_business_guardrail",
                "description": "Memperbarui kebijakan batas guardrail bisnis (plafon_po_idr, auto_restock_po_plafon_idr, min_promo_margin_pct, supplier_sla_hours, max_auto_party_size).",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "key": {
                            "type": "string",
                            "enum": [
                                "plafon_po_idr",
                                "auto_restock_po_plafon_idr",
                                "min_promo_margin_pct",
                                "supplier_sla_hours",
                                "max_auto_party_size",
                            ],
                        },
                        "value": {"type": "number", "description": "Nilai baru guardrail (positif)."},
                    },
                    "required": ["key", "value"],
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "trigger_supply_chain_scan",
                "description": "Memindai seluruh stok bahan baku berbasis hasil prediksi N-HiTS 30 hari, membuat/memperbarui StockAlert & draf PO, serta auto-dispatch PO rutin di bawah plafon otomatis.",
                "parameters": {"type": "object", "properties": {}},
            },
        },
        {
            "type": "function",
            "function": {
                "name": "ask_owner_clarification",
                "description": "Menanyakan klarifikasi atau konfirmasi terstruktur ke Pemilik sebelum mengeksekusi aksi jika parameter masih ambigu atau berisiko.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "question": {"type": "string", "description": "Pertanyaan klarifikasi singkat dalam bahasa Indonesia."},
                        "context": {"type": "string", "description": "Alasan singkat kenapa klarifikasi dibutuhkan."},
                        "options": {
                            "type": "array",
                            "description": "2 sampai 3 opsi jawaban yang bisa langsung diklik Pemilik.",
                            "items": {
                                "type": "object",
                                "properties": {
                                    "label": {"type": "string", "description": "Teks tombol pilihan singkat."},
                                    "command": {"type": "string", "description": "Instruksi lengkap yang dikirim jika Pemilik memilih opsi ini."},
                                    "recommended": {"type": "boolean", "description": "True jika ini opsi yang paling direkomendasikan."},
                                },
                                "required": ["label", "command"],
                            },
                        },
                    },
                    "required": ["question", "options"],
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "recommend_next_actions",
                "description": "Memberikan 1 sampai 3 kartu rekomendasi aksi lanjutan yang bisa dieksekusi 1 klik oleh Pemilik berdasarkan hasil analisis.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "actions": {
                            "type": "array",
                            "items": {
                                "type": "object",
                                "properties": {
                                    "title": {"type": "string", "description": "Judul singkat aksi (3-6 kata)."},
                                    "description": {"type": "string", "description": "Manfaat/dampak bisnis singkat dalam 1 kalimat."},
                                    "command": {"type": "string", "description": "Perintah lengkap yang akan dikirim ke agen saat Pemilik klik Jalankan."},
                                    "priority": {"type": "string", "enum": ["high", "medium", "low"]},
                                },
                                "required": ["title", "description", "command"],
                            },
                        }
                    },
                    "required": ["actions"],
                },
            },
        },
    ]


# ---------------------------------------------------------------------------
# Deterministic Fallback Engine (when NVIDIA_API_KEY is not configured)
# ---------------------------------------------------------------------------


def _execute_deterministic_fallback(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    started = time.perf_counter()
    lower = command.lower()
    rules = fetch_business_rules(conn)
    tool_steps: list[str] = []

    if re.search(r"(naikkan|turunkan|ubah|set|atur).*(plafon|batas|margin|sla|guardrail)", lower):
        return _fallback_update_guardrail(conn, owner_id=owner_id, command=command, lower=lower, started=started)

    if re.search(r"(alihkan|ganti|pindah).*(mitra|pemasok|supplier|cadangan)", lower):
        po_match = re.search(r"\b(PO-[A-Z0-9-]+)\b", command, re.IGNORECASE)
        res = _tool_switch_fallback_supplier(conn, po_code=po_match.group(1) if po_match else "", owner_id=owner_id)
        return {
            "intent": "switch_fallback_supplier",
            "status": "completed" if res.get("switched") else "failed",
            "tool_steps": ["[Tangan] switch_fallback_supplier()"],
            "reply_text": res["message"],
            "execution_result": {"type": "po_dispatch", "orders": res.get("orders", [])} if res.get("switched") else None,
        }

    if re.search(r"(eksekusi|kirim|setujui|hubungi|pesan|order|restok).*(po|stok|mitra|pemasok|susu|kopi|sirup|bahan)", lower):
        return _fallback_dispatch_pos(conn, owner_id=owner_id, command=command, lower=lower, started=started)

    if re.search(r"(terima|setujui|acc|kunci).*(proposal|kerja sama|kerjasama|kemitraan|acara|meeting|vip|prt-)", lower):
        return _fallback_partnership_approval(conn, owner_id=owner_id, command=command, lower=lower, started=started)

    if re.search(r"(buat|aktifkan|luncurkan|promo|bundling|paket)", lower):
        m_margin = re.search(r"margin\s*(?:minimal|min)?\s*(\d{1,2}(?:\.\d+)?)\s*%", lower)
        min_m = float(m_margin.group(1)) if m_margin else float(rules.get("min_promo_margin_pct", 35.0))
        res = _tool_publish_menu_bundling_promo(conn, args={"min_margin_pct": min_m}, owner_id=owner_id)
        return {
            "intent": "publish_menu_bundling_promo",
            "status": "completed" if res.get("published") else "failed",
            "tool_steps": ["[Tangan] publish_menu_bundling_promo()"],
            "reply_text": res["message"],
            "execution_result": {"type": "promo_bundle", "bundle": res["bundle"]} if res.get("published") else None,
        }

    tool_steps.append("[Mata] get_business_summary()")
    snapshot = _tool_get_business_summary(conn)
    reply = llm_client.generate_text(
        system_prompt=(
            "Anda adalah Executive Command Agent BRISE Coffee & Eatery Jember untuk Pemilik bisnis. "
            "Jawab ringkas, tajam, berbasis angka aktual berikut dalam Bahasa Indonesia tanpa emoji dan tanpa em dash."
        ),
        user_prompt=f"Perintah/Pertanyaan Pemilik: {command}\nSnapshot Data Aktual: {json.dumps(snapshot, default=str)}",
    )
    if not reply:
        actual_fmt = f"{snapshot['revenue_30d_idr']:,}".replace(",", ".")
        proj_fmt = f"{snapshot['projected_revenue_30d_idr']:,}".replace(",", ".")
        reply = (
            f"Ringkasan operasional saat ini: omset 30 hari terakhir Rp {actual_fmt}, "
            f"proyeksi N-HiTS 30 hari ke depan Rp {proj_fmt}, "
            f"terdapat {snapshot['active_stock_alerts']} peringatan stok aktif, {snapshot['draft_supplier_orders']} draf PO siap kirim, "
            f"dan {snapshot['pending_partnerships']} pengajuan kerja sama menunggu keputusan."
        )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="get_executive_bi_snapshot",
        actor_type="agent",
        actor_id=owner_id,
        tier=1,
        input_summary={"command": command},
        output_summary=snapshot,
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "intent": "business_intelligence_summary",
        "status": "completed",
        "tool_steps": tool_steps,
        "reply_text": sanitize_editorial_reply(reply),
        "execution_result": {"type": "snapshot", "data": snapshot},
    }


def _fallback_dispatch_pos(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    started: float,
) -> dict[str, Any]:
    po_match = re.search(r"\b(PO-[A-Z0-9-]+)\b", command, re.IGNORECASE)
    with conn.cursor() as cur:
        if po_match:
            cur.execute(
                "SELECT id FROM supplier_orders WHERE UPPER(po_code) = %s AND status IN ('draft', 'rejected_by_supplier')",
                (po_match.group(1).upper(),),
            )
            ids = [int(r["id"]) for r in cur.fetchall()]
        else:
            cur.execute(
                """
                SELECT so.id, s.name AS supplier_name, so.items
                FROM supplier_orders so
                JOIN suppliers s ON s.id = so.supplier_id
                WHERE so.status IN ('draft', 'rejected_by_supplier')
                ORDER BY so.created_at ASC
                LIMIT 10
                """
            )
            rows = cur.fetchall()
            if rows and not re.search(r"\b(semua|seluruh|all)\b", lower):
                kws = [k for k in ("susu", "kopi", "arabika", "robusta", "sirup", "vanila", "oat", "croissant", "cup", "matcha") if k in lower]
                if kws:
                    filtered = [
                        r for r in rows
                        if any(k in json.dumps(r.get("items") or []).lower() or k in str(r.get("supplier_name", "")).lower() for k in kws)
                    ]
                    if filtered:
                        rows = filtered
            ids = [int(r["id"]) for r in rows]

    if not ids:
        return {
            "intent": "dispatch_supplier_po",
            "status": "completed",
            "tool_steps": ["[Mata] list_supplier_orders(draft)"],
            "reply_text": "Saat ini tidak ada draf PO berstatus menunggu pengiriman yang cocok dengan perintah Anda.",
            "execution_result": {"type": "po_dispatch", "orders": []},
        }

    res = _tool_dispatch_draft_supplier_orders(
        conn, order_ids=ids, owner_id=owner_id, note=f"Perintah Command Center: {command[:160]}"
    )
    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="executive_dispatch_supplier_po",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"command": command},
        output_summary={"dispatched_count": res["dispatched_count"], "blocked": res["blocked"]},
        status="success" if res["dispatched_count"] > 0 else "blocked",
        execution_ms=elapsed_ms,
    )
    return {
        "intent": "dispatch_supplier_po",
        "status": "completed" if res["dispatched_count"] > 0 else "blocked",
        "tool_steps": ["[Tangan] dispatch_draft_supplier_orders()"],
        "reply_text": res["message"],
        "execution_result": {"type": "po_dispatch", "orders": res["orders"], "errors": res["blocked"]},
    }


def _fallback_partnership_approval(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    started: float,
) -> dict[str, Any]:
    code_match = re.search(r"\b(PRT-[A-Z0-9-]+)\b", command, re.IGNORECASE)
    code = code_match.group(1).upper() if code_match else ""
    if not code:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT inquiry_code FROM partnership_inquiries "
                "WHERE status IN ('pending_decision', 'clarification_pending', 'new') "
                "ORDER BY COALESCE(fit_score, 0) DESC, created_at ASC LIMIT 1"
            )
            row = cur.fetchone()
            code = str(row["inquiry_code"]) if row else ""

    if not code:
        return {
            "intent": "finalize_partnership",
            "status": "completed",
            "tool_steps": ["[Mata] list_pending_partnerships()"],
            "reply_text": "Saat ini tidak ada proposal kerja sama berstatus menunggu keputusan.",
            "execution_result": None,
        }

    t_match = re.search(r"(\d{1,2})[:.](\d{2})\s*[-–sampai]+\s*(\d{1,2})[:.](\d{2})", lower)
    start_t = f"{int(t_match.group(1)):02d}:{int(t_match.group(2)):02d}" if t_match else "18:00"
    end_t = f"{int(t_match.group(3)):02d}:{int(t_match.group(4)):02d}" if t_match else "21:00"

    res = _tool_approve_partnership_and_lock_room(
        conn,
        args={"inquiry_code": code, "lock_vip_room": True, "start_time": start_t, "end_time": end_t},
        owner_id=owner_id,
    )
    return {
        "intent": "finalize_partnership",
        "status": "completed" if res.get("approved") else "blocked",
        "tool_steps": ["[Tangan] approve_partnership_and_lock_room()"],
        "reply_text": res["message"],
        "execution_result": (
            {
                "type": "partnership_lock",
                "inquiry_code": res["inquiry_code"],
                "organization_name": res["organization_name"],
                "event_title": res.get("event_title", ""),
                "booking_code": res.get("booking_code"),
                "table": res.get("table"),
                "schedule": res.get("schedule"),
            }
            if res.get("approved")
            else None
        ),
    }


def _fallback_update_guardrail(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    started: float,
) -> dict[str, Any]:
    val_num: float | None = None
    m_juta = re.search(r"(\d+(?:[.,]\d+)?)\s*(?:juta|jt)", lower)
    m_rp = re.search(r"rp\.?\s*([\d.]+)", lower)
    m_plain = re.search(r"(\d+(?:\.\d+)?)", lower)

    if m_juta:
        val_num = float(m_juta.group(1).replace(",", ".")) * 1_000_000
    elif m_rp:
        val_num = float(m_rp.group(1).replace(".", ""))
    elif m_plain:
        val_num = float(m_plain.group(1))

    if val_num is None or val_num <= 0:
        return {
            "intent": "update_business_guardrail",
            "status": "blocked",
            "tool_steps": ["[Mata] get_business_rules()"],
            "reply_text": "Sebutkan angka nominal atau persentase guardrail yang ingin diterapkan (misal: Rp 10.000.000 atau 38%).",
            "execution_result": None,
        }

    if "otomatis" in lower and ("po" in lower or "plafon" in lower or "restok" in lower):
        key = "auto_restock_po_plafon_idr"
    elif "plafon" in lower or "po" in lower:
        key = "plafon_po_idr"
    elif "margin" in lower:
        key = "min_promo_margin_pct"
    elif "sla" in lower:
        key = "supplier_sla_hours"
    else:
        key = "auto_restock_po_plafon_idr"

    res = _tool_update_business_guardrail(conn, args={"key": key, "value": val_num}, owner_id=owner_id)
    return {
        "intent": "update_business_guardrail",
        "status": "completed" if res.get("updated") else "blocked",
        "tool_steps": ["[Tangan] update_business_guardrail()"],
        "reply_text": res["message"],
        "execution_result": (
            {"type": "guardrail_update", "key": key, "label": res["label"], "value": res["value"]}
            if res.get("updated")
            else None
        ),
    }
