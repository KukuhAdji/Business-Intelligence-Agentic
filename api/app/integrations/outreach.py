from __future__ import annotations

import hashlib
import secrets
from datetime import datetime, timedelta, timezone
from typing import Any

import httpx
import psycopg

from app.config import get_settings


def generate_confirmation_token() -> tuple[str, str, datetime]:
    """Create a cryptographically random 1-click supplier confirmation token valid for 72 hours."""
    plain = secrets.token_urlsafe(32)
    token_hash = hashlib.sha256(plain.encode("utf-8")).hexdigest()
    expires_at = datetime.now(timezone.utc) + timedelta(hours=72)
    return plain, token_hash, expires_at


def dispatch_supplier_messages(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    order: dict[str, Any],
    supplier: dict[str, Any],
    confirm_url: str,
    pdf_relative_path: str | None,
) -> list[dict[str, Any]]:
    """Send idempotent WhatsApp and Email PO messages to a supplier and log every delivery attempt."""
    settings = get_settings()
    po_code = str(order["po_code"])
    items = order.get("items") or []
    item_lines = "\n".join(
        f"- {it.get('ingredient_name', it.get('ingredient_sku'))}: "
        f"{int(round(float(it.get('quantity', 0)))):,} {it.get('unit', '')}".replace(",", ".")
        for it in items
    )
    total_fmt = f"Rp {int(order.get('total_idr', 0)):,}".replace(",", ".")
    delivery_date = str(order.get("expected_delivery_date") or "-")
    pdf_url = f"{settings.web_app_url.rstrip('/')}/storage/{pdf_relative_path}" if pdf_relative_path else ""

    message_body = (
        f"Halo {supplier.get('contact_name', supplier.get('name'))},\n"
        f"BRISE Coffee & Eatery Jember mengajukan Purchase Order resmi {po_code} berdasarkan proyeksi kebutuhan stok bulan depan:\n"
        f"{item_lines}\n"
        f"Estimasi Total: {total_fmt}\n"
        f"Target Pengiriman: {delivery_date}\n"
        + (f"Dokumen PO PDF: {pdf_url}\n" if pdf_url else "")
        + f"Konfirmasi kesanggupan pengiriman 1-klik: {confirm_url}"
    )

    results: list[dict[str, Any]] = []

    # 1. WhatsApp channel (idempotent per PO + supplier)
    wa_number = str(supplier.get("whatsapp_number") or supplier.get("phone") or "").strip()
    if wa_number:
        wa_key = f"wa-{po_code}-sup-{supplier['id']}"
        wa_status, wa_ext_id = _send_whatsapp(wa_number, message_body)
        _insert_comm_idempotent(
            conn,
            supplier_order_id=int(order["id"]),
            supplier_id=int(supplier["id"]),
            channel="whatsapp",
            recipient=wa_number,
            message_body=message_body,
            delivery_status=wa_status,
            external_message_id=wa_ext_id,
            idempotency_key=wa_key,
        )
        results.append({"channel": "whatsapp", "recipient": wa_number, "status": wa_status})

    # 2. Email channel (idempotent per PO + supplier)
    email = str(supplier.get("email") or "").strip()
    if email:
        email_key = f"email-{po_code}-sup-{supplier['id']}"
        email_status, email_ext_id = _send_email(email, f"Purchase Order {po_code} · BRISE Coffee & Eatery Jember", message_body)
        _insert_comm_idempotent(
            conn,
            supplier_order_id=int(order["id"]),
            supplier_id=int(supplier["id"]),
            channel="email",
            recipient=email,
            message_body=message_body,
            delivery_status=email_status,
            external_message_id=email_ext_id,
            idempotency_key=email_key,
        )
        results.append({"channel": "email", "recipient": email, "status": email_status})

    return results


def _send_whatsapp(to_number: str, text: str) -> tuple[str, str | None]:
    settings = get_settings()
    if not settings.whatsapp_api_url or not settings.whatsapp_api_token:
        return "queued_gateway_unconfigured", None

    try:
        headers = {
            "Authorization": f"Bearer {settings.whatsapp_api_token}",
            "Content-Type": "application/json",
        }
        payload: dict[str, Any] = {
            "messaging_product": "whatsapp",
            "to": to_number,
            "type": "text",
            "text": {"body": text},
        }
        with httpx.Client(timeout=10.0) as client:
            resp = client.post(settings.whatsapp_api_url, headers=headers, json=payload)
            if 200 <= resp.status_code < 300:
                body = resp.json() if resp.content else {}
                msg_id = None
                if isinstance(body, dict) and isinstance(body.get("messages"), list) and body["messages"]:
                    msg_id = str(body["messages"][0].get("id", ""))
                return "sent", msg_id
            return f"failed_{resp.status_code}", None
    except Exception:
        return "failed_network", None


def _send_email(to_email: str, subject: str, body_text: str) -> tuple[str, str | None]:
    settings = get_settings()
    if not settings.resend_api_key:
        return "queued_gateway_unconfigured", None

    try:
        with httpx.Client(timeout=10.0) as client:
            resp = client.post(
                "https://api.resend.com/emails",
                headers={
                    "Authorization": f"Bearer {settings.resend_api_key}",
                    "Content-Type": "application/json",
                },
                json={
                    "from": settings.mail_from_address,
                    "to": [to_email],
                    "subject": subject,
                    "text": body_text,
                },
            )
            if 200 <= resp.status_code < 300:
                data = resp.json() if resp.content else {}
                return "sent", str(data.get("id", "")) if isinstance(data, dict) else None
            return f"failed_{resp.status_code}", None
    except Exception:
        return "failed_network", None


def _insert_comm_idempotent(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    supplier_order_id: int,
    supplier_id: int,
    channel: str,
    recipient: str,
    message_body: str,
    delivery_status: str,
    external_message_id: str | None,
    idempotency_key: str,
) -> None:
    with conn.cursor() as cur:
        cur.execute(
            """
            INSERT INTO supplier_communications
                (supplier_order_id, supplier_id, channel, direction, recipient, message_body,
                 delivery_status, external_message_id, idempotency_key, sent_at, created_at, updated_at)
            VALUES
                (%s, %s, %s, 'outbound_ai', %s, %s, %s, %s, %s, NOW(), NOW(), NOW())
            ON CONFLICT (idempotency_key) DO NOTHING
            """,
            (
                supplier_order_id,
                supplier_id,
                channel,
                recipient,
                message_body,
                delivery_status,
                external_message_id,
                idempotency_key,
            ),
        )
