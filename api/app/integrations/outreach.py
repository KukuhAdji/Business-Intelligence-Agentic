from __future__ import annotations

import hashlib
import logging
import secrets
import smtplib
from datetime import datetime, timedelta, timezone
from email.message import EmailMessage
from email.utils import formataddr
from html import escape
from typing import Any

import httpx
import psycopg

from app.config import get_settings

logger = logging.getLogger(__name__)
WIB = timezone(timedelta(hours=7))


def generate_confirmation_token(ttl_hours: int = 72) -> tuple[str, str, datetime]:
    """Create a cryptographically random 1-click confirmation token."""
    plain = secrets.token_urlsafe(32)
    token_hash = hashlib.sha256(plain.encode("utf-8")).hexdigest()
    expires_at = datetime.now(timezone.utc) + timedelta(hours=ttl_hours)
    return plain, token_hash, expires_at


def send_smtp_email(
    to_email: str,
    subject: str,
    body_text: str,
    html_body: str | None = None,
) -> tuple[str, str | None]:
    """Send an email directly via configured SMTP server (Gmail STARTTLS/SSL)."""
    settings = get_settings()
    host = settings.smtp_host.strip()
    username = settings.smtp_username.strip()
    password = settings.smtp_password.strip()
    from_addr = (settings.mail_from_address or username or "briseagent@gmail.com").strip()
    from_name = (settings.mail_from_name or "BRISE Agentic AI").strip()

    if not host or not username or not password:
        return "queued_smtp_unconfigured", None

    msg = EmailMessage()
    msg["Subject"] = subject
    msg["From"] = formataddr((from_name, from_addr))
    msg["To"] = to_email
    msg.set_content(body_text)
    if html_body:
        msg.add_alternative(html_body, subtype="html")

    try:
        if int(settings.smtp_port) == 465:
            with smtplib.SMTP_SSL(host, int(settings.smtp_port), timeout=15) as server:
                server.login(username, password)
                server.send_message(msg)
        else:
            with smtplib.SMTP(host, int(settings.smtp_port), timeout=15) as server:
                server.ehlo()
                if settings.smtp_use_tls:
                    server.starttls()
                    server.ehlo()
                server.login(username, password)
                server.send_message(msg)
        return "sent", f"smtp-{secrets.token_hex(6)}"
    except smtplib.SMTPAuthenticationError as exc:
        logger.warning("SMTP authentication failed for %s: %s", username, exc)
        return "failed_smtp_auth", str(exc)
    except Exception as exc:
        logger.warning("SMTP send failed to %s: %s", to_email, exc)
        return "failed_smtp_network", str(exc)


def send_partnership_approval_email(
    *,
    to_email: str,
    inquiry: dict[str, Any],
    confirm_url: str,
    expires_at: datetime,
    locked_table: str | None = None,
    schedule_label: str | None = None,
    booking_code: str | None = None,
) -> tuple[str, str | None]:
    """Send 2x24h confirmation email after Owner approves a partnership proposal."""
    code = str(inquiry.get("inquiry_code") or "-")
    org = str(inquiry.get("organization_name") or "Mitra BRISE")
    pic = str(inquiry.get("contact_name") or org)
    title = str(inquiry.get("event_title") or "Acara Kerja Sama")
    req_date = str(inquiry.get("requested_date") or "-")
    guests = inquiry.get("guests_estimate") or "-"
    deadline_wib = expires_at.astimezone(WIB).strftime("%d %b %Y, %H:%M WIB")

    subject = f"Persetujuan Kerja Sama {code} | Konfirmasi 2x24 Jam | BRISE Jember"
    room_line = (
        f"Ruang & Jadwal Sementara: {locked_table} ({schedule_label}, kode {booking_code})\n"
        if locked_table and booking_code
        else ""
    )
    text_body = (
        f"Halo {pic} ({org}),\n\n"
        f"Pengajuan kerja sama Anda ({code}) untuk acara \"{title}\" telah disetujui oleh Pemilik BRISE Coffee & Eatery Jember.\n\n"
        f"Kode Pengajuan: {code}\n"
        f"Rencana Tanggal: {req_date}\n"
        f"Estimasi Peserta: {guests} orang\n"
        f"{room_line}"
        f"Batas Waktu Konfirmasi (2x24 Jam): {deadline_wib}\n\n"
        f"Silakan konfirmasi persetujuan kerja sama Anda melalui tautan berikut sebelum batas waktu berakhir:\n"
        f"{confirm_url}\n\n"
        "Jika tidak dikonfirmasi dalam 2x24 jam, persetujuan dan penguncian ruang sementara akan otomatis kedaluwarsa.\n\n"
        "Salam hangat,\nBRISE Agentic AI · BRISE Coffee & Eatery Jember"
    )

    room_html = (
        f"<tr><td style='padding:6px 0;color:#6E6259;'>Ruang Acara</td>"
        f"<td style='padding:6px 0;font-weight:600;color:#241A15;text-align:right;'>{escape(locked_table)} ({escape(booking_code or '')})</td></tr>"
        f"<tr><td style='padding:6px 0;color:#6E6259;'>Jadwal Ruang</td>"
        f"<td style='padding:6px 0;font-weight:600;color:#241A15;text-align:right;'>{escape(schedule_label or '-')}</td></tr>"
        if locked_table and booking_code
        else ""
    )

    html_body = f"""<!DOCTYPE html>
<html lang="id"><body style="margin:0;padding:24px;background:#F6F1E7;font-family:Arial,Helvetica,sans-serif;color:#241A15;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background:#FFFDFA;border:1px solid #DFD5C6;border-radius:16px;overflow:hidden;">
  <tr><td style="background:#6B1D23;padding:24px 28px;color:#FAF7F1;">
    <p style="margin:0;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:#E7D8C3;">BRISE Coffee &amp; Eatery Jember</p>
    <h1 style="margin:8px 0 0;font-size:22px;font-weight:700;color:#FAF7F1;">Pengajuan Kerja Sama Disetujui Pemilik</h1>
  </td></tr>
  <tr><td style="padding:26px 28px;font-size:14px;line-height:1.65;">
    <p style="margin:0 0 14px;">Halo <strong>{escape(pic)}</strong> ({escape(org)}),</p>
    <p style="margin:0 0 18px;">Pengajuan kerja sama Anda telah disetujui oleh Pemilik BRISE Coffee &amp; Eatery Jember. Tekan tombol konfirmasi di bawah dalam kurun waktu <strong>2x24 jam (48 jam)</strong> untuk memfinalisasi kerja sama ini.</p>
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#FAF7F1;border:1px solid #E5DAC9;border-radius:12px;padding:14px 18px;font-size:13px;margin-bottom:20px;">
      <tr><td style="padding:6px 0;color:#6E6259;">Kode Pengajuan</td><td style="padding:6px 0;font-weight:700;color:#6B1D23;text-align:right;font-family:monospace;">{escape(code)}</td></tr>
      <tr><td style="padding:6px 0;color:#6E6259;">Acara</td><td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{escape(title)}</td></tr>
      <tr><td style="padding:6px 0;color:#6E6259;">Rencana Tanggal</td><td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{escape(req_date)}</td></tr>
      <tr><td style="padding:6px 0;color:#6E6259;">Estimasi Peserta</td><td style="padding:6px 0;font-weight:600;color:#241A15;text-align:right;">{escape(str(guests))} orang</td></tr>
      {room_html}
      <tr><td style="padding:6px 0;color:#92400E;">Batas Konfirmasi</td><td style="padding:6px 0;font-weight:700;color:#92400E;text-align:right;">{escape(deadline_wib)}</td></tr>
    </table>
    <p style="text-align:center;margin:22px 0;">
      <a href="{escape(confirm_url)}" style="display:inline-block;background:#6B1D23;color:#FAF7F1;text-decoration:none;font-weight:700;font-size:14px;padding:14px 28px;border-radius:10px;">Konfirmasi Kerja Sama Sekarang</a>
    </p>
    <p style="margin:0 0 10px;font-size:12px;color:#6E6259;">Apabila tombol di atas tidak dapat diklik, salin tautan berikut ke peramban Anda:<br><a href="{escape(confirm_url)}" style="color:#6B1D23;word-break:break-all;">{escape(confirm_url)}</a></p>
    <p style="margin:14px 0 0;font-size:12px;color:#92400E;background:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:12px;">Jika konfirmasi tidak dilakukan dalam 2x24 jam, persetujuan kerja sama ini akan otomatis berakhir.</p>
  </td></tr>
</table>
</body></html>"""

    return _send_email(to_email, subject, text_body, html_body=html_body)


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


def _send_email(to_email: str, subject: str, body_text: str, html_body: str | None = None) -> tuple[str, str | None]:
    settings = get_settings()
    if settings.smtp_host.strip() and settings.smtp_username.strip() and settings.smtp_password.strip():
        return send_smtp_email(to_email, subject, body_text, html_body=html_body)

    if not settings.resend_api_key:
        return "queued_gateway_unconfigured", None

    try:
        payload: dict[str, Any] = {
            "from": settings.mail_from_address,
            "to": [to_email],
            "subject": subject,
            "text": body_text,
        }
        if html_body:
            payload["html"] = html_body
        with httpx.Client(timeout=10.0) as client:
            resp = client.post(
                "https://api.resend.com/emails",
                headers={
                    "Authorization": f"Bearer {settings.resend_api_key}",
                    "Content-Type": "application/json",
                },
                json=payload,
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
