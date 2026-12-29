from __future__ import annotations

import json
from contextlib import contextmanager
from typing import Any, Iterator

import psycopg
from psycopg.rows import dict_row

from app.config import get_settings


@contextmanager
def get_db() -> Iterator[psycopg.Connection[dict[str, Any]]]:
    settings = get_settings()
    if not settings.database_url:
        raise RuntimeError("DATABASE_URL belum dikonfigurasi pada brise-ai/api/.env.")

    conn = psycopg.connect(
        settings.database_url,
        row_factory=dict_row,
        connect_timeout=10,
        prepare_threshold=None,
    )
    try:
        yield conn
        conn.commit()
    except Exception:
        conn.rollback()
        raise
    finally:
        conn.close()


def check_db_health() -> tuple[bool, str]:
    try:
        with get_db() as conn:
            with conn.cursor() as cur:
                cur.execute("SELECT version() AS ver")
                row = cur.fetchone()
                return True, str(row["ver"]) if row else "PostgreSQL connected"
    except Exception as exc:
        return False, str(exc)


def record_audit_log(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    tool_name: str,
    actor_type: str,
    actor_id: int | None,
    tier: int,
    input_summary: dict[str, Any],
    output_summary: dict[str, Any],
    status: str,
    execution_ms: int,
) -> None:
    with conn.cursor() as cur:
        cur.execute(
            """
            INSERT INTO agent_audit_logs
                (tool_name, actor_type, actor_id, tier, input_summary, output_summary, status, execution_ms, created_at)
            VALUES
                (%s, %s, %s, %s, %s::jsonb, %s::jsonb, %s, %s, NOW())
            """,
            (
                tool_name,
                actor_type,
                actor_id,
                tier,
                json.dumps(input_summary, default=str),
                json.dumps(output_summary, default=str),
                status,
                max(1, int(execution_ms)),
            ),
        )


def create_notification(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    role_target: str,
    notif_type: str,
    title: str,
    body: str,
    action_url: str | None = None,
    payload: dict[str, Any] | None = None,
    recipient_id: int | None = None,
) -> None:
    with conn.cursor() as cur:
        cur.execute(
            """
            INSERT INTO notifications
                (recipient_id, role_target, type, title, body, action_url, payload, created_at, updated_at)
            VALUES
                (%s, %s, %s, %s, %s, %s, %s::jsonb, NOW(), NOW())
            """,
            (
                recipient_id,
                role_target,
                notif_type,
                title,
                body,
                action_url,
                json.dumps(payload or {}, default=str),
            ),
        )


def fetch_business_rules(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    rules: dict[str, Any] = {
        "plafon_po_idr": 15_000_000,
        "auto_restock_po_plafon_idr": 2_500_000,
        "min_promo_margin_pct": 35.0,
        "max_auto_party_size": 6,
        "default_lead_time_days": 2,
        "supplier_sla_hours": 6,
    }
    with conn.cursor() as cur:
        cur.execute("SELECT key, value FROM business_rules")
        for row in cur.fetchall():
            key = row["key"]
            val = row["value"]
            if isinstance(val, dict) and val:
                first_val = next(iter(val.values()))
                rules[key] = first_val
    return rules
