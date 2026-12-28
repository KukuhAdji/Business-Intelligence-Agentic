from __future__ import annotations

import json
import re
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
from app.db import record_audit_log
from app.llm import llm_client

WIB = timezone(timedelta(hours=7))

MANAGER_SYSTEM_PROMPT = """Kamu adalah BRISE Asisten Operasional AI — asisten tanya jawab dan analisis bisnis khusus role Manager BRISE Coffee & Eatery Jember dengan akses BACA SAJA (read-only) sesuai menu sidebar Manager.

Gaya komunikasi (WAJIB):
- Jawab langsung ke inti, jelas, terstruktur, dan profesional dalam Bahasa Indonesia.
- DILARANG memakai emoji, stiker, simbol dekoratif, atau basa-basi pembuka/penutup.
- Gunakan Markdown rapi: tabel Markdown untuk daftar menu/stok/penjualan/PO/supplier, bullet list ringkas, dan bold pada metrik utama.
- Gunakan LaTeX (`$...$` untuk inline, `$$...$$` untuk blok) bila menjelaskan rumus margin, HPP, atau ROP.

Batas Hak Akses & Keamanan (TIDAK BOLEH DILANGGAR):
- Kamu HANYA boleh membaca data operasional yang memang tampil di ruang kerja Manager:
  1. Ringkasan operasional & KPI harian (omset, transaksi, proyeksi omset N-HiTS, stok kritis, alert stok, status PO, status ruang/booking).
  2. Data penjualan & top menu (`get_sales_report`).
  3. Prediksi N-HiTS 30 hari untuk omset & konsumsi bahan baku (`get_nhits_forecast`).
  4. Katalog menu, harga jual, HPP/COGS, margin kotor, dan resep BOM (`list_active_menus_and_bom`).
  5. Bahan baku, stok fisik, Reorder Point (ROP), peringatan stok (`check_inventory_and_stock_alerts`), dan riwayat keluar-masuk stok (`get_stock_movements`).
  6. Mitra pemasok/supplier & status Purchase Order (read-only) (`list_suppliers_and_orders`).
  7. Operasional ruang, meja, & reservasi/booking (`check_space_and_reservations`).
- DILARANG menjawab, menebak, atau mengarang informasi yang berada di luar wewenang Manager (khusus Pemilik/Owner):
  - Proposal kerja sama bisnis / kemitraan (investor, sponsorship, open tenant).
  - Guardrail & plafon kebijakan bisnis (`business_rules`).
  - Antrean proposal aksi & persetujuan AI.
  - Audit log permanen sistem.
  - Riwayat percakapan / perintah AI Command Center milik Owner.
  - Informasi internal sistem (nama tabel/kolom database, pesan error SQL, file `.env`, API key, token, password, kredensial).
- Kamu bersifat READ-ONLY: kamu TIDAK bisa mengeksekusi aksi (mengirim/dispatch PO, mengalihkan supplier, menyetujui kemitraan, mengubah guardrail, atau membuat/mengubah akun & role).
- Jika Manager meminta informasi khusus Owner atau meminta eksekusi aksi milik Owner, tolak dengan sopan dan singkat (1-2 kalimat) lalu arahkan agar berkoordinasi dengan Pemilik/Owner.

Aturan kerja:
1. SELALU panggil tool baca yang relevan terlebih dahulu agar setiap angka berasal dari database aktual (bisa panggil beberapa tool sekaligus dalam 1 langkah).
2. Jika pertanyaan ambigu, panggil `ask_manager_clarification` dengan tepat 2-3 opsi konkret dalam Bahasa Indonesia baku.
3. Setelah menjawab, bila relevan, panggil `recommend_manager_followups` dengan maksimal 3 saran pertanyaan lanjutan yang masih dalam ruang lingkup Manager (read-only), lalu SELALU tuliskan analisis lengkap di jawaban akhirmu."""

# Tool names strictly permitted for Manager role (enforced at Python dispatch level).
MANAGER_ALLOWED_READ_TOOLS = frozenset(
    {
        "get_manager_operational_summary",
        "get_sales_report",
        "get_nhits_forecast",
        "list_active_menus_and_bom",
        "check_inventory_and_stock_alerts",
        "get_stock_movements",
        "list_suppliers_and_orders",
        "check_space_and_reservations",
    }
)


def execute_manager_chat(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    manager_id: int,
    message: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    """Read-only Manager Operational Assistant using NVIDIA NIM tool-calling with deterministic fallback."""
    if llm_client.has_nvidia():
        return _execute_with_nvidia_agent(conn, manager_id=manager_id, message=message, context=context)

    result = _execute_deterministic_fallback(conn, manager_id=manager_id, message=message, context=context)
    if context.get("generate_title") and not result.get("thread_title"):
        result["thread_title"] = generate_thread_title(message)
    return result


def _execute_with_nvidia_agent(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    manager_id: int,
    message: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    started = time.perf_counter()
    tools = _manager_tool_schemas()

    executed_actions: list[dict[str, Any]] = []
    clarification: dict[str, Any] | None = None
    recommended_actions: list[dict[str, Any]] = []

    history_messages = context.get("history") if isinstance(context.get("history"), list) else []
    thread_id = str(context["thread_id"]) if context.get("thread_id") else None

    def tool_handler(name: str, args: dict[str, Any]) -> dict[str, Any]:
        nonlocal clarification, recommended_actions

        if name == "ask_manager_clarification":
            raw_opts = args.get("options") if isinstance(args.get("options"), list) else []
            clarification = {
                "question": str(args.get("question") or "Mohon perjelas pertanyaan operasional Anda."),
                "context": str(args["context"]) if args.get("context") else None,
                "options": raw_opts[:3],
            }
            output = {"recorded": True, "message": "Pertanyaan klarifikasi disiapkan untuk Manager."}
            executed_actions.append({"tool": name, "args": args, "result": output})
            return output

        if name == "recommend_manager_followups":
            raw_actions = args.get("actions") if isinstance(args.get("actions"), list) else []
            recommended_actions = raw_actions[:3]
            output = {
                "recorded": True,
                "count": len(recommended_actions),
                "message": f"{len(recommended_actions)} saran pertanyaan lanjutan disiapkan.",
            }
            executed_actions.append({"tool": name, "args": args, "result": output})
            return output

        if name not in MANAGER_ALLOWED_READ_TOOLS:
            output = {
                "blocked": True,
                "message": "Akses ditolak: tool tersebut di luar wewenang Manager.",
            }
            executed_actions.append({"tool": name, "args": args, "result": output})
            return output

        output = _dispatch_manager_tool(conn, name=name, args=args)
        executed_actions.append({"tool": name, "args": args, "result": output})
        return output

    agent_result = run_nvidia_agentic_loop(
        system_prompt=MANAGER_SYSTEM_PROMPT,
        user_message=message,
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
        thread_title = generate_thread_title(message)

    intent = "needs_clarification" if clarification is not None else _infer_intent_from_tools(executed_actions)
    reasoning_raw = str(agent_result.get("reasoning") or "")
    reasoning_trimmed = reasoning_raw[:2000] if reasoning_raw else None

    execution_result: dict[str, Any] = {
        "role_scope": "manager_read_only",
        "model": agent_result.get("active_model"),
        "reasoning": reasoning_trimmed,
        "tools_called": [a["tool"] for a in executed_actions],
        "clarification": clarification,
        "recommended_actions": recommended_actions,
        "context_stats": agent_result.get("context_stats"),
    }

    record_audit_log(
        conn,
        tool_name="manager_assistant_chat",
        actor_type="agent",
        actor_id=manager_id,
        tier=1,
        input_summary={"thread_id": thread_id, "message_len": len(message)},
        output_summary={"intent": intent, "tools_called": execution_result["tools_called"]},
        status="success",
        execution_ms=elapsed_ms,
    )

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
    if "get_sales_report" in tools:
        return "sales_report"
    if "get_nhits_forecast" in tools:
        return "nhits_forecast"
    if "check_inventory_and_stock_alerts" in tools or "get_stock_movements" in tools:
        return "inventory_status"
    if "list_active_menus_and_bom" in tools:
        return "menu_and_bom"
    if "list_suppliers_and_orders" in tools:
        return "suppliers_and_orders"
    if "check_space_and_reservations" in tools:
        return "space_reservations"
    if "get_manager_operational_summary" in tools:
        return "operational_summary"
    return "general_manager_qa"


# ---------------------------------------------------------------------------
# Manager Read-Only Tools (Strictly Mirrors Manager Sidebar Views)
# ---------------------------------------------------------------------------


def _dispatch_manager_tool(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    name: str,
    args: dict[str, Any],
) -> dict[str, Any]:
    if name == "get_manager_operational_summary":
        return _tool_get_manager_operational_summary(conn)
    if name == "get_sales_report":
        return _tool_get_sales_report(conn, args)
    if name == "get_nhits_forecast":
        return _tool_get_nhits_forecast(conn, args)
    if name == "list_active_menus_and_bom":
        return _tool_list_active_menus_and_bom(conn, args)
    if name == "check_inventory_and_stock_alerts":
        return _tool_check_inventory_and_stock_alerts(conn, args)
    if name == "get_stock_movements":
        return _tool_get_stock_movements(conn, args)
    if name == "list_suppliers_and_orders":
        return _tool_list_suppliers_and_orders(conn, args)
    if name == "check_space_and_reservations":
        return _tool_check_space_and_reservations(conn, args)
    return {"error": "Tool tidak tersedia untuk role Manager."}


def _tool_get_manager_operational_summary(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    """Summary matching ManagerDashboardController — excludes owner-only partnerships/proposals/audit."""
    with conn.cursor() as cur:
        cur.execute(
            "SELECT COALESCE(SUM(total_idr), 0) AS rev, COUNT(*) AS cnt "
            "FROM sales_transactions WHERE sold_at::date = CURRENT_DATE"
        )
        today = cur.fetchone()
        cur.execute(
            "SELECT COALESCE(SUM(total_idr), 0) AS rev, COUNT(*) AS cnt "
            "FROM sales_transactions WHERE sold_at >= NOW() - INTERVAL '14 days'"
        )
        r14 = cur.fetchone()
        cur.execute(
            "SELECT COALESCE(SUM(total_idr), 0) AS rev, COUNT(*) AS cnt "
            "FROM sales_transactions WHERE sold_at >= NOW() - INTERVAL '30 days'"
        )
        r30 = cur.fetchone()
        cur.execute(
            """
            SELECT COALESCE(SUM(q50), 0) AS proj
            FROM forecast_results
            WHERE target_type = 'revenue'
              AND target_id IS NULL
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
        cur.execute("SELECT COUNT(*) AS cnt FROM supplier_orders WHERE status IN ('sent_by_ai', 'confirmed_by_supplier')")
        active_pos = int(cur.fetchone()["cnt"] or 0)
        cur.execute(
            """
            SELECT COUNT(*) AS cnt FROM reservations
            WHERE status IN ('awaiting_confirmation', 'pending_approval', 'confirmed')
              AND start_time::date = CURRENT_DATE
            """
        )
        today_bookings = int(cur.fetchone()["cnt"] or 0)

    return {
        "today_revenue_idr": int(today["rev"] or 0),
        "today_transactions": int(today["cnt"] or 0),
        "revenue_14d_idr": int(r14["rev"] or 0),
        "transactions_14d": int(r14["cnt"] or 0),
        "revenue_30d_idr": int(r30["rev"] or 0),
        "transactions_30d": int(r30["cnt"] or 0),
        "projected_revenue_30d_idr": int(round(float(proj["proj"] or 0))),
        "low_stock_ingredients_count": low_stock,
        "active_stock_alerts_count": active_alerts,
        "draft_supplier_orders_count": draft_pos,
        "active_supplier_orders_count": active_pos,
        "today_reservations_count": today_bookings,
    }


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
        total_q50 = sum(p["q50_idr"] for p in points)
        total_q10 = sum(p["q10_idr"] for p in points)
        total_q90 = sum(p["q90_idr"] for p in points)

        return {
            "has_forecast": True,
            "run": run_info,
            "horizon_days": len(points),
            "total_projected_q10_idr": total_q10,
            "total_projected_q50_idr": total_q50,
            "total_projected_q90_idr": total_q90,
            "daily_points": points[:14],
        }


def _tool_list_active_menus_and_bom(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    include_bom = bool(args.get("include_bom", False))
    sql = """
        SELECT id, sku, name, category, display_category, price_idr, cogs_idr,
               margin_pct, is_available, is_featured, description
        FROM menu_items
        WHERE 1=1
    """
    params: list[Any] = []
    if args.get("only_available", True):
        sql += " AND is_available = TRUE"
    if args.get("category"):
        cat = f"%{str(args['category']).strip()}%"
        sql += " AND (category ILIKE %s OR COALESCE(display_category, '') ILIKE %s)"
        params.extend([cat, cat])
    if args.get("keyword"):
        kw = f"%{str(args['keyword']).strip()}%"
        sql += " AND (name ILIKE %s OR sku ILIKE %s OR COALESCE(description, '') ILIKE %s)"
        params.extend([kw, kw, kw])
    if args.get("max_price_idr"):
        sql += " AND price_idr <= %s"
        params.append(int(args["max_price_idr"]))
    sql += " ORDER BY category ASC, name ASC LIMIT 100"

    with conn.cursor() as cur:
        cur.execute(sql, params)
        rows = cur.fetchall()

        bom_map: dict[int, list[dict[str, Any]]] = {}
        if include_bom and rows:
            menu_ids = [int(r["id"]) for r in rows]
            cur.execute(
                """
                SELECT rb.menu_item_id, i.sku AS ingredient_sku, i.name AS ingredient_name,
                       rb.quantity_required, i.unit, i.unit_cost_idr
                FROM recipe_bom rb
                JOIN ingredients i ON i.id = rb.ingredient_id
                WHERE rb.menu_item_id = ANY(%s)
                ORDER BY i.name ASC
                """,
                (menu_ids,),
            )
            for b in cur.fetchall():
                bom_map.setdefault(int(b["menu_item_id"]), []).append(
                    {
                        "ingredient_sku": str(b["ingredient_sku"]),
                        "ingredient_name": str(b["ingredient_name"]),
                        "quantity_required": float(b["quantity_required"]),
                        "unit": str(b["unit"]),
                        "unit_cost_idr": int(b["unit_cost_idr"]),
                    }
                )

    menus = []
    for m in rows:
        entry: dict[str, Any] = {
            "sku": str(m["sku"]),
            "name": str(m["name"]),
            "category": str(m.get("display_category") or m["category"]),
            "price_idr": int(m["price_idr"]),
            "cogs_idr": int(m["cogs_idr"]),
            "margin_pct": float(m["margin_pct"] or 0),
            "is_available": bool(m["is_available"]),
            "is_featured": bool(m.get("is_featured")),
        }
        if include_bom:
            entry["bom"] = bom_map.get(int(m["id"]), [])
        menus.append(entry)

    return {"total_menus": len(menus), "menus": menus}


def _tool_check_inventory_and_stock_alerts(
    conn: psycopg.Connection[dict[str, Any]],
    args: dict[str, Any],
) -> dict[str, Any]:
    only_low = bool(args.get("only_low_stock", False))
    keyword = str(args.get("keyword") or "").strip()

    sql = """
        SELECT i.id, i.sku, i.name, i.current_stock, i.reorder_point, i.unit,
               i.unit_cost_idr, s.name AS supplier_name
        FROM ingredients i
        LEFT JOIN suppliers s ON s.id = i.preferred_supplier_id
        WHERE i.is_active = TRUE
    """
    params: list[Any] = []
    if only_low:
        sql += " AND i.current_stock <= i.reorder_point"
    if keyword:
        sql += " AND (i.name ILIKE %s OR i.sku ILIKE %s)"
        kw = f"%{keyword}%"
        params.extend([kw, kw])
    sql += " ORDER BY (i.current_stock / NULLIF(i.reorder_point, 0)) ASC NULLS LAST LIMIT 40"

    with conn.cursor() as cur:
        cur.execute(sql, params)
        ingredients = [
            {
                "sku": str(r["sku"]),
                "name": str(r["name"]),
                "current_stock": float(r["current_stock"]),
                "reorder_point": float(r["reorder_point"]),
                "unit": str(r["unit"]),
                "unit_cost_idr": int(r["unit_cost_idr"]),
                "preferred_supplier": r.get("supplier_name"),
                "is_below_rop": float(r["current_stock"]) <= float(r["reorder_point"]),
            }
            for r in cur.fetchall()
        ]

        cur.execute(
            """
            SELECT sa.alert_code, i.sku AS ingredient_sku, i.name AS ingredient_name,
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
                "alert_code": str(a["alert_code"]),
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

    return {"ingredients_count": len(ingredients), "ingredients": ingredients, "recent_stock_alerts": alerts}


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


def _tool_list_suppliers_and_orders(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    status = str(args.get("po_status") or "").strip().lower()
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT code, name, contact_name, email, whatsapp, lead_time_days, rating, is_active
            FROM suppliers
            WHERE is_active = TRUE
            ORDER BY rating DESC, name ASC
            LIMIT 30
            """
        )
        suppliers = [
            {
                "code": str(s["code"]),
                "name": str(s["name"]),
                "contact_name": s.get("contact_name"),
                "email": s.get("email"),
                "whatsapp": s.get("whatsapp"),
                "lead_time_days": int(s["lead_time_days"] or 0),
                "rating": float(s["rating"] or 0),
            }
            for s in cur.fetchall()
        ]

        sql = """
            SELECT so.po_code, s.name AS supplier_name, so.status, so.total_idr,
                   so.expected_delivery_date, so.items, so.created_at
            FROM supplier_orders so
            LEFT JOIN suppliers s ON s.id = so.supplier_id
        """
        params: list[Any] = []
        if status:
            sql += " WHERE so.status = %s"
            params.append(status)
        sql += " ORDER BY so.created_at DESC LIMIT 15"
        cur.execute(sql, params)
        orders = [
            {
                "po_code": str(o["po_code"]),
                "supplier_name": o.get("supplier_name"),
                "status": str(o["status"]),
                "total_idr": int(o["total_idr"]),
                "expected_delivery_date": str(o["expected_delivery_date"]) if o.get("expected_delivery_date") else None,
                "items": o.get("items") or [],
                "created_at": str(o["created_at"]),
            }
            for o in cur.fetchall()
        ]

    return {"suppliers": suppliers, "supplier_orders": orders}


def _tool_check_space_and_reservations(
    conn: psycopg.Connection[dict[str, Any]],
    args: dict[str, Any],
) -> dict[str, Any]:
    cleanup_expired_confirmations(conn)
    status_filter = str(args.get("status") or "").strip()
    date_str = str(args.get("date") or "").strip()

    with conn.cursor() as cur:
        cur.execute(
            "SELECT code, name, capacity, area, status FROM tables ORDER BY area ASC, code ASC"
        )
        tables = [dict(t) for t in cur.fetchall()]

        sql = """
            SELECT r.booking_code, r.customer_name, r.party_size, r.status,
                   r.is_vip, r.start_time, r.end_time, t.code AS table_code, t.name AS table_name, t.area
            FROM reservations r
            LEFT JOIN tables t ON t.id = r.table_id
            WHERE 1=1
        """
        params: list[Any] = []
        if status_filter:
            sql += " AND r.status = %s"
            params.append(status_filter)
        if date_str:
            sql += " AND r.start_time::date = %s::date"
            params.append(date_str[:10])
        sql += " ORDER BY r.start_time DESC LIMIT 20"
        cur.execute(sql, params)
        reservations = [
            {
                "booking_code": str(r["booking_code"]),
                "customer_name": str(r["customer_name"]),
                "party_size": int(r["party_size"] or 0),
                "status": str(r["status"]),
                "is_vip": bool(r.get("is_vip")),
                "table": f"{r.get('table_code')} {r.get('table_name')}".strip(),
                "area": r.get("area"),
                "start_time": str(r["start_time"]),
                "end_time": str(r["end_time"]),
            }
            for r in cur.fetchall()
        ]

    return {"tables": tables, "reservations": reservations}


# ---------------------------------------------------------------------------
# OpenAI Tool Schemas for Manager Role (Read-Only Only)
# ---------------------------------------------------------------------------


def _manager_tool_schemas() -> list[dict[str, Any]]:
    return [
        {
            "type": "function",
            "function": {
                "name": "get_manager_operational_summary",
                "description": "Membaca ringkasan operasional Manager: omset hari ini/14/30 hari, jumlah transaksi, proyeksi omset N-HiTS 30 hari, stok kritis, alert stok aktif, jumlah draf/aktif PO, dan booking hari ini.",
                "parameters": {"type": "object", "properties": {}},
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_sales_report",
                "description": "Membaca laporan penjualan, top menu terlaris, dan rincian harian dalam rentang hari tertentu (1-90 hari).",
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
                "description": "Membaca hasil prediksi Deep Learning N-HiTS terbaru untuk omset total (revenue) atau konsumsi bahan baku (ingredient) sampai 30 hari ke depan.",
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
                "name": "list_active_menus_and_bom",
                "description": "Membaca daftar menu beserta harga jual, HPP (cogs_idr), margin kotor (margin_pct), dan opsional resep BOM.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "category": {"type": "string", "description": "Filter kategori opsional (coffee, pastry, non_coffee, food)."},
                        "keyword": {"type": "string", "description": "Kata kunci nama atau SKU menu."},
                        "max_price_idr": {"type": "integer", "description": "Batas harga maksimal dalam Rupiah."},
                        "only_available": {"type": "boolean", "description": "True untuk hanya menu tersedia (default true)."},
                        "include_bom": {"type": "boolean", "description": "True jika ingin menyertakan takaran resep BOM."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "check_inventory_and_stock_alerts",
                "description": "Membaca stok fisik bahan baku, Reorder Point (ROP), harga satuan, mitra utama, serta daftar peringatan stok (stock alerts) N-HiTS terbaru.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "only_low_stock": {"type": "boolean", "description": "True untuk hanya bahan baku di bawah/sama dengan ROP."},
                        "keyword": {"type": "string", "description": "Kata kunci nama atau SKU bahan baku."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "get_stock_movements",
                "description": "Membaca riwayat keluar-masuk stok bahan baku terbaru.",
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
                "name": "list_suppliers_and_orders",
                "description": "Membaca daftar mitra stok/supplier aktif (kontak, lead time, rating) dan status Purchase Order (PO) secara read-only.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "po_status": {"type": "string", "description": "Filter status PO opsional (draft, sent_by_ai, confirmed_by_supplier, delivered, dll)."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "check_space_and_reservations",
                "description": "Membaca daftar meja/ruangan dan jadwal reservasi/booking pelanggan.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "date": {"type": "string", "description": "Filter tanggal YYYY-MM-DD opsional."},
                        "status": {"type": "string", "description": "Filter status booking opsional."},
                    },
                },
            },
        },
        {
            "type": "function",
            "function": {
                "name": "ask_manager_clarification",
                "description": "Menanyakan klarifikasi terstruktur ke Manager jika pertanyaan masih ambigu atau kurang spesifik.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "question": {"type": "string", "description": "Pertanyaan klarifikasi singkat dalam Bahasa Indonesia."},
                        "context": {"type": "string", "description": "Alasan singkat mengapa klarifikasi dibutuhkan."},
                        "options": {
                            "type": "array",
                            "description": "2 sampai 3 opsi pertanyaan yang bisa diklik langsung oleh Manager.",
                            "items": {
                                "type": "object",
                                "properties": {
                                    "label": {"type": "string", "description": "Teks tombol singkat."},
                                    "command": {"type": "string", "description": "Pertanyaan lengkap yang dikirim saat dipilih."},
                                    "recommended": {"type": "boolean"},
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
                "name": "recommend_manager_followups",
                "description": "Memberikan 1 sampai 3 kartu saran pertanyaan lanjutan khusus Manager (read-only) berdasarkan hasil analisis.",
                "parameters": {
                    "type": "object",
                    "properties": {
                        "actions": {
                            "type": "array",
                            "items": {
                                "type": "object",
                                "properties": {
                                    "title": {"type": "string", "description": "Judul singkat (3-6 kata)."},
                                    "description": {"type": "string", "description": "Penjelasan manfaat singkat dalam 1 kalimat."},
                                    "command": {"type": "string", "description": "Pertanyaan lengkap yang akan dikirim ke asisten."},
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
# Deterministic Fallback (when NVIDIA_API_KEY is missing)
# ---------------------------------------------------------------------------


def _execute_deterministic_fallback(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    manager_id: int,
    message: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    started = time.perf_counter()
    lower = message.lower()

    # Politely block obvious owner-only queries even in fallback mode.
    if re.search(r"(audit\s*log|partnership|kemitraan|investor|sponsor|open\s*tenant|guardrail|plafon|business\s*rule|kirim\s+po|dispatch\s+po|ubah\s+role)", lower):
        return {
            "intent": "access_restricted",
            "status": "completed",
            "tool_steps": ["[Akses] Permintaan di luar ruang lingkup Manager"],
            "reply_text": "Maaf, informasi atau aksi tersebut hanya dapat diakses oleh Pemilik (Owner). Silakan berkoordinasi langsung dengan Owner.",
            "execution_result": {"role_scope": "manager_read_only"},
            "latency_ms": int((time.perf_counter() - started) * 1000),
        }

    if re.search(r"(stok|bahan|rop|inventori|alert)", lower):
        data = _tool_check_inventory_and_stock_alerts(conn, {"only_low_stock": "kritis" in lower or "rop" in lower})
        reply = (
            f"Saat ini tercatat {data['ingredients_count']} bahan baku dalam daftar cek "
            f"dan {len(data['recent_stock_alerts'])} peringatan stok terbaru."
        )
        return {
            "intent": "inventory_status",
            "status": "completed",
            "tool_steps": ["[Mata] check_inventory_and_stock_alerts()"],
            "reply_text": reply,
            "execution_result": {"role_scope": "manager_read_only", "data": data},
            "latency_ms": int((time.perf_counter() - started) * 1000),
        }

    summary = _tool_get_manager_operational_summary(conn)
    rev30 = f"{summary['revenue_30d_idr']:,}".replace(",", ".")
    proj30 = f"{summary['projected_revenue_30d_idr']:,}".replace(",", ".")
    reply = (
        f"Ringkasan operasional saat ini: omset 30 hari terakhir Rp {rev30}, "
        f"proyeksi N-HiTS 30 hari ke depan Rp {proj30}, "
        f"{summary['low_stock_ingredients_count']} bahan baku di bawah ROP, "
        f"{summary['active_stock_alerts_count']} alert stok aktif, "
        f"dan {summary['today_reservations_count']} reservasi ruang hari ini."
    )
    record_audit_log(
        conn,
        tool_name="manager_assistant_fallback",
        actor_type="agent",
        actor_id=manager_id,
        tier=1,
        input_summary={"message_len": len(message)},
        output_summary=summary,
        status="success",
        execution_ms=int((time.perf_counter() - started) * 1000),
    )
    return {
        "intent": "operational_summary",
        "status": "completed",
        "tool_steps": ["[Mata] get_manager_operational_summary()"],
        "reply_text": reply,
        "execution_result": {"role_scope": "manager_read_only", "data": summary},
        "latency_ms": int((time.perf_counter() - started) * 1000),
    }
