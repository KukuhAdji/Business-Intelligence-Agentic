from __future__ import annotations

from datetime import date
from typing import Any

import psycopg


def parse_iso_date(raw: Any) -> str | None:
    """Validate and normalize YYYY-MM-DD date strings before passing them to PostgreSQL."""
    text = str(raw or "").strip()[:10]
    if len(text) != 10:
        return None
    try:
        parsed = date.fromisoformat(text)
    except ValueError:
        return None
    return parsed.isoformat()


def tool_get_sales_report(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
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


def tool_get_nhits_forecast(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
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
                WITH run_bounds AS (
                    SELECT MIN(forecast_date) AS start_date
                    FROM forecast_results
                    WHERE forecast_run_id = %s
                      AND target_type = 'ingredient'
                )
                SELECT i.id, i.sku, i.name, i.unit, i.current_stock, i.reorder_point,
                       SUM(fr.q50) AS total_q50,
                       SUM(fr.q10) AS total_q10,
                       SUM(fr.q90) AS total_q90
                FROM forecast_results fr
                CROSS JOIN run_bounds rb
                JOIN ingredients i ON i.id = fr.target_id
                WHERE fr.forecast_run_id = %s
                  AND fr.target_type = 'ingredient'
                  AND rb.start_date IS NOT NULL
                  AND fr.forecast_date < (rb.start_date + %s)
            """
            params: list[Any] = [run["id"], run["id"], horizon_days]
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


def tool_get_stock_movements(conn: psycopg.Connection[dict[str, Any]], args: dict[str, Any]) -> dict[str, Any]:
    keyword = str(args.get("ingredient_keyword") or "").strip()
    movement_type = str(args.get("movement_type") or "").strip()
    limit = max(1, min(50, int(args.get("limit") or 20)))

    sql = """
        SELECT sm.id, i.sku, i.name AS ingredient_name, i.unit,
               sm.movement_type, sm.quantity_delta, sm.stock_after, sm.notes,
               COALESCE(sm.occurred_at, sm.created_at) AS occurred_at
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
    sql += " ORDER BY COALESCE(sm.occurred_at, sm.created_at) DESC, sm.id DESC LIMIT %s"
    params.append(limit)

    with conn.cursor() as cur:
        cur.execute(sql, params)
        rows = [
            {
                "sku": str(r["sku"]),
                "ingredient_name": str(r["ingredient_name"]),
                "movement_type": str(r["movement_type"]),
                "quantity_delta": float(r["quantity_delta"] or 0),
                "stock_after": float(r["stock_after"] or 0),
                "unit": str(r["unit"]),
                "notes": r.get("notes"),
                "occurred_at": str(r["occurred_at"]),
            }
            for r in cur.fetchall()
        ]

    return {"movements_count": len(rows), "movements": rows}
