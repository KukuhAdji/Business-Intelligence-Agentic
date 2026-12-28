from __future__ import annotations

import hashlib
import json
import logging
import re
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
from app.llm import llm_client

logger = logging.getLogger(__name__)
WIB = timezone(timedelta(hours=7))


def generate_confirmation_token(ttl_hours: int = 24) -> tuple[str, str, datetime]:
    """Create a cryptographically random 1-click confirmation token."""
    plain = secrets.token_urlsafe(32)
    token_hash = hashlib.sha256(plain.encode("utf-8")).hexdigest()
    expires_at = datetime.now(timezone.utc) + timedelta(hours=ttl_hours)
    return plain, token_hash, expires_at


def clean_agentic_prose(text: str) -> str:
    """Remove raw Markdown symbols, em dashes, and decorative emojis from AI-generated prose."""
    cleaned = str(text or "")
    cleaned = cleaned.replace("—", ", ").replace("–", "-")
    cleaned = re.sub(r"\*\*(.+?)\*\*", r"\1", cleaned)
    cleaned = re.sub(r"__(.+?)__", r"\1", cleaned)
    cleaned = re.sub(r"^\s*#{1,6}\s+", "", cleaned, flags=re.MULTILINE)
    cleaned = re.sub(r"[`*_~]", "", cleaned)
    cleaned = re.sub(r"[\U0001F300-\U0001FAFF\u2600-\u27BF]+", "", cleaned)
    cleaned = re.sub(r"[ \t]{2,}", " ", cleaned)
    cleaned = re.sub(r"\n{3,}", "\n\n", cleaned)
    return cleaned.strip()


def _extract_json_object(raw: str) -> dict[str, Any] | None:
    text = (raw or "").strip()
    if not text:
        return None
    fenced = re.search(r"```(?:json)?\s*(\{.*?\})\s*```", text, flags=re.DOTALL | re.IGNORECASE)
    if fenced:
        text = fenced.group(1).strip()
    else:
        start = text.find("{")
        end = text.rfind("}")
        if start != -1 and end != -1 and end > start:
            text = text[start : end + 1]
    try:
        parsed = json.loads(text)
        return parsed if isinstance(parsed, dict) else None
    except Exception:
        return None


def generate_ai_supplier_email(
    *,
    order: dict[str, Any],
    supplier: dict[str, Any],
    confirm_url: str,
    expires_at: datetime,
    stock_alert: dict[str, Any] | None = None,
    ingredient: dict[str, Any] | None = None,
    owner_note: str | None = None,
    pdf_url: str = "",
) -> dict[str, Any]:
    """
    Generate a bespoke, contextual supplier restock email using the active Agentic AI LLM.
    Never relies on a rigid static template when LLM is reachable; critical numbers and URLs
    stay verified from Supabase records.
    """
    po_code = str(order["po_code"])
    items = order.get("items") or []
    total_idr = int(order.get("total_idr", 0))
    total_fmt = f"Rp {total_idr:,}".replace(",", ".")
    delivery_date = str(order.get("expected_delivery_date") or "-")
    deadline_wib = expires_at.astimezone(WIB).strftime("%d %b %Y, %H:%M WIB")

    supplier_name = str(supplier.get("name") or "Mitra Pemasok")
    contact_name = str(supplier.get("contact_name") or supplier_name)
    pref_notes = str(supplier.get("preference_notes") or "").strip()

    item_summaries = []
    for it in items:
        qty = float(it.get("quantity", 0))
        unit = str(it.get("unit", ""))
        name = str(it.get("ingredient_name") or it.get("ingredient_sku") or "Bahan Baku")
        sub = int(it.get("subtotal_idr", 0))
        item_summaries.append(
            {
                "sku": str(it.get("ingredient_sku") or "-"),
                "name": name,
                "quantity_formatted": f"{int(round(qty)):,} {unit}".replace(",", "."),
                "subtotal_formatted": f"Rp {sub:,}".replace(",", "."),
            }
        )

    forecast_context: dict[str, Any] = {}
    if stock_alert:
        forecast_context = {
            "alert_code": str(stock_alert.get("alert_code") or ""),
            "severity": "kritis" if stock_alert.get("severity") == "critical" else "waspada",
            "current_stock": float(stock_alert.get("current_stock_snapshot") or 0),
            "projected_demand_30d": float(stock_alert.get("projected_demand_30d") or 0),
            "projected_demand_q90": float(stock_alert.get("projected_demand_q90") or 0),
            "projected_stockout_date": str(stock_alert.get("projected_stockout_date") or "-"),
            "split_delivery_batches": len(stock_alert.get("split_delivery_plan") or []),
        }
    if ingredient:
        forecast_context["ingredient_name"] = str(ingredient.get("name") or "")
        forecast_context["unit"] = str(ingredient.get("unit") or "")
        if ingredient.get("shelf_life_days"):
            forecast_context["shelf_life_days"] = int(ingredient["shelf_life_days"])

    context_payload = {
        "po_code": po_code,
        "supplier_name": supplier_name,
        "contact_name": contact_name,
        "supplier_preference_notes": pref_notes,
        "items": item_summaries,
        "total_idr_formatted": total_fmt,
        "expected_delivery_date": delivery_date,
        "confirmation_deadline_wib": deadline_wib,
        "confirmation_window": "1x24 jam",
        "owner_instruction": (owner_note or "").strip(),
        "nhits_forecast_alert": forecast_context,
    }

    system_prompt = (
        "Kamu adalah BRISE Supply Chain AI Agent untuk BRISE Coffee & Eatery Jember. "
        "Pemilik (Owner) baru saja menyetujui (ACC) peringatan stok berbasis prediksi N-HiTS 30 hari, "
        "dan kamu bertugas menulis email permintaan pengadaan stok yang personal, profesional, dan kontekstual "
        "kepada mitra pemasok.\n\n"
        "Aturan WAJIB:\n"
        "1. Jawab HANYA dalam format JSON valid dengan 6 field string: "
        '{"subject": "...", "greeting": "...", "opening": "...", "forecast_context": "...", "action_request": "...", "closing": "..."}.\n'
        "2. Tulis dalam bahasa Indonesia bisnis yang alami, hangat, dan spesifik sesuai data (JANGAN kaku seperti template robotik).\n"
        "3. `subject` wajib memuat kode PO yang diberikan dan menyebut nama bahan/konteks pengadaan secara ringkas.\n"
        "4. `forecast_context` menjelaskan secara singkat alasan pemesanan berdasarkan proyeksi kebutuhan N-HiTS 30 hari, "
        "estimasi tanggal stok menipis, catatan khusus pemasok atau instruksi Owner jika ada.\n"
        "5. `action_request` mengajak penerima menekan tombol konfirmasi pada email dalam batas waktu 1x24 jam (sebutkan waktu batas WIB).\n"
        "6. DILARANG menggunakan simbol em dash (—), Markdown (**, ###, *, _), atau emoji.\n"
        "7. DILARANG mengarang angka, harga, tanggal, atau tautan yang tidak ada pada data JSON pengguna."
    )

    user_prompt = (
        "Susun email permintaan stok untuk mitra pemasok berdasarkan data aktual berikut:\n"
        + json.dumps(context_payload, ensure_ascii=False, indent=2)
    )

    ai_generated = False
    ai_model = llm_client.provider_label()
    parsed: dict[str, Any] | None = None

    raw_reply = llm_client.generate_text(system_prompt, user_prompt, temperature=0.6)
    if raw_reply:
        candidate = _extract_json_object(raw_reply)
        required_keys = ("subject", "greeting", "opening", "forecast_context", "action_request", "closing")
        if candidate and all(str(candidate.get(k) or "").strip() for k in required_keys):
            parsed = {k: clean_agentic_prose(str(candidate[k])) for k in required_keys}
            ai_generated = True

    first_item_name = item_summaries[0]["name"] if item_summaries else "Bahan Baku"

    if parsed:
        subject = parsed["subject"]
        if po_code not in subject:
            subject = f"{subject} ({po_code})"
        greeting = parsed["greeting"]
        opening = parsed["opening"]
        forecast_para = parsed["forecast_context"]
        action_para = parsed["action_request"]
        closing = parsed["closing"]
    else:
        ai_model = "Deterministic Supply Chain Fallback"
        subject = f"Permintaan Pengadaan {first_item_name} ({po_code}) | Konfirmasi 1x24 Jam | BRISE Jember"
        greeting = f"Halo {contact_name} ({supplier_name}),"
        opening = (
            f"Setelah mendapat persetujuan dari Pemilik BRISE Coffee & Eatery Jember, kami mengajukan "
            f"permintaan pasokan bahan baku melalui Purchase Order {po_code} dengan target pengiriman {delivery_date}."
        )
        stockout_str = forecast_context.get("projected_stockout_date")
        if stockout_str and stockout_str != "-":
            forecast_para = (
                f"Pengajuan ini disusun dari proyeksi kebutuhan 30 hari N-HiTS yang memperkirakan stok {first_item_name} "
                f"akan menipis sekitar {stockout_str}."
            )
        else:
            forecast_para = f"Pengajuan ini disusun untuk menjaga ketersediaan stok {first_item_name} selama 30 hari ke depan."
        if owner_note:
            forecast_para = f"{forecast_para} Catatan Pemilik: {clean_agentic_prose(owner_note)}."
        action_para = (
            f"Mohon kesediaannya menekan tombol konfirmasi di bawah ini dalam batas waktu 1x24 jam "
            f"(paling lambat {deadline_wib}) agar tim kami dapat menjadwalkan penerimaan barang."
        )
        closing = "Terima kasih atas dukungan pasokan yang konsisten. Salam hangat, BRISE Agentic AI."

    item_lines_text = "\n".join(
        f"- {it['name']} ({it['sku']}): {it['quantity_formatted']} | Subtotal {it['subtotal_formatted']}"
        for it in item_summaries
    )

    body_text = (
        f"{greeting}\n\n"
        f"{opening}\n\n"
        f"{forecast_para}\n\n"
        f"Rincian Permintaan Stok ({po_code}):\n"
        f"{item_lines_text}\n"
        f"Estimasi Total: {total_fmt}\n"
        f"Target Pengiriman: {delivery_date}\n"
        f"Batas Konfirmasi (1x24 Jam): {deadline_wib}\n\n"
        f"{action_para}\n"
        f"Tautan Konfirmasi 1-Klik: {confirm_url}\n"
        + (f"Dokumen PO PDF Resmi: {pdf_url}\n" if pdf_url else "")
        + f"\n{closing}"
    )

    html_body = build_supplier_po_email_html(
        po_code=po_code,
        supplier_name=supplier_name,
        greeting=greeting,
        opening=opening,
        forecast_para=forecast_para,
        action_para=action_para,
        closing=closing,
        items=item_summaries,
        total_fmt=total_fmt,
        delivery_date=delivery_date,
        deadline_wib=deadline_wib,
        confirm_url=confirm_url,
        pdf_url=pdf_url,
    )

    return {
        "subject": subject,
        "greeting": greeting,
        "opening": opening,
        "forecast_context": forecast_para,
        "action_request": action_para,
        "closing": closing,
        "body_text": body_text,
        "html_body": html_body,
        "ai_generated": ai_generated,
        "ai_model": ai_model,
        "deadline_wib": deadline_wib,
    }


def build_supplier_po_email_html(
    *,
    po_code: str,
    supplier_name: str,
    greeting: str,
    opening: str,
    forecast_para: str,
    action_para: str,
    closing: str,
    items: list[dict[str, str]],
    total_fmt: str,
    delivery_date: str,
    deadline_wib: str,
    confirm_url: str,
    pdf_url: str = "",
) -> str:
    """Render responsive BRISE HTML email carrying AI-generated prose and a 1x24h confirmation CTA."""
    item_rows_html = "".join(
        "<tr>"
        f"<td style='padding:8px 10px;border-bottom:1px solid #E5DAC9;color:#241A15;font-weight:600;'>{escape(it['name'])}<br><span style='font-size:11px;color:#6E6259;font-family:monospace;font-weight:400;'>{escape(it['sku'])}</span></td>"
        f"<td style='padding:8px 10px;border-bottom:1px solid #E5DAC9;color:#241A15;text-align:right;font-family:monospace;'>{escape(it['quantity_formatted'])}</td>"
        f"<td style='padding:8px 10px;border-bottom:1px solid #E5DAC9;color:#241A15;text-align:right;font-family:monospace;font-weight:600;'>{escape(it['subtotal_formatted'])}</td>"
        "</tr>"
        for it in items
    )

    pdf_block = (
        f"<p style='margin:14px 0 0;text-align:center;font-size:12px;'>"
        f"<a href='{escape(pdf_url)}' style='color:#6B1D23;font-weight:600;text-decoration:underline;'>Unduh Dokumen PO Resmi (PDF)</a>"
        "</p>"
        if pdf_url
        else ""
    )

    return f"""<!DOCTYPE html>
<html lang="id"><body style="margin:0;padding:24px;background:#F6F1E7;font-family:Arial,Helvetica,sans-serif;color:#241A15;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#FFFDFA;border:1px solid #DFD5C6;border-radius:16px;overflow:hidden;">
  <tr><td style="background:#6B1D23;padding:24px 28px;color:#FAF7F1;">
    <p style="margin:0;font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#E7D8C3;">BRISE Coffee &amp; Eatery Jember &middot; Supply Chain Agentic AI</p>
    <h1 style="margin:8px 0 0;font-size:21px;font-weight:700;color:#FAF7F1;">Permintaan Pengadaan Stok {escape(po_code)}</h1>
    <p style="margin:6px 0 0;font-size:12px;color:#F3E6D8;">Kepada: {escape(supplier_name)}</p>
  </td></tr>
  <tr><td style="padding:26px 28px;font-size:14px;line-height:1.68;color:#241A15;">
    <p style="margin:0 0 14px;font-weight:600;">{escape(greeting)}</p>
    <p style="margin:0 0 14px;">{escape(opening)}</p>
    <p style="margin:0 0 18px;">{escape(forecast_para)}</p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#FAF7F1;border:1px solid #E5DAC9;border-radius:12px;font-size:13px;margin-bottom:18px;border-collapse:collapse;">
      <thead>
        <tr>
          <th style="padding:9px 10px;text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:#6E6259;border-bottom:1px solid #DFD5C6;">Bahan Baku</th>
          <th style="padding:9px 10px;text-align:right;font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:#6E6259;border-bottom:1px solid #DFD5C6;">Jumlah</th>
          <th style="padding:9px 10px;text-align:right;font-size:11px;text-transform:uppercase;letter-spacing:0.8px;color:#6E6259;border-bottom:1px solid #DFD5C6;">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        {item_rows_html}
        <tr>
          <td colspan="2" style="padding:10px;font-weight:700;color:#241A15;">Estimasi Total PO</td>
          <td style="padding:10px;text-align:right;font-family:monospace;font-weight:700;color:#6B1D23;">{escape(total_fmt)}</td>
        </tr>
      </tbody>
    </table>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;padding:12px 16px;font-size:12px;margin-bottom:20px;">
      <tr>
        <td style="padding:3px 0;color:#6E6259;">Target Pengiriman</td>
        <td style="padding:3px 0;text-align:right;font-weight:700;color:#241A15;font-family:monospace;">{escape(delivery_date)}</td>
      </tr>
      <tr>
        <td style="padding:3px 0;color:#92400E;font-weight:600;">Batas Konfirmasi (1x24 Jam)</td>
        <td style="padding:3px 0;text-align:right;font-weight:700;color:#92400E;font-family:monospace;">{escape(deadline_wib)}</td>
      </tr>
    </table>

    <p style="margin:0 0 18px;">{escape(action_para)}</p>

    <p style="text-align:center;margin:22px 0;">
      <a href="{escape(confirm_url)}" style="display:inline-block;background:#6B1D23;color:#FAF7F1;text-decoration:none;font-weight:700;font-size:14px;padding:14px 28px;border-radius:10px;">Konfirmasi Permintaan Stok (1x24 Jam)</a>
    </p>
    {pdf_block}
    <p style="margin:18px 0 10px;font-size:12px;color:#6E6259;">Jika tombol di atas tidak dapat diklik, buka tautan berikut pada peramban Anda:<br><a href="{escape(confirm_url)}" style="color:#6B1D23;word-break:break-all;">{escape(confirm_url)}</a></p>
    <p style="margin:16px 0 0;font-size:13px;color:#241A15;">{escape(closing)}</p>
  </td></tr>
</table>
</body></html>"""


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
    composed_email: dict[str, Any] | None = None,
    expires_at: datetime | None = None,
    stock_alert: dict[str, Any] | None = None,
    ingredient: dict[str, Any] | None = None,
    owner_note: str | None = None,
    dispatch_tag: str | None = None,
) -> dict[str, Any]:
    """Send AI-generated supplier Email (with 1x24h HTML CTA button) + optional WhatsApp, and log delivery."""
    settings = get_settings()
    po_code = str(order["po_code"])
    pdf_url = f"{settings.web_app_url.rstrip('/')}/storage/{pdf_relative_path}" if pdf_relative_path else ""
    effective_expires = expires_at or (datetime.now(timezone.utc) + timedelta(hours=24))

    email_pack = composed_email or generate_ai_supplier_email(
        order=order,
        supplier=supplier,
        confirm_url=confirm_url,
        expires_at=effective_expires,
        stock_alert=stock_alert,
        ingredient=ingredient,
        owner_note=owner_note,
        pdf_url=pdf_url,
    )

    tag = dispatch_tag or secrets.token_hex(4)
    results: list[dict[str, Any]] = []
    email_sent = False

    # 1. Email channel (primary: AI-generated contextual email with 1x24h confirmation CTA)
    email = str(supplier.get("email") or "").strip()
    if email:
        email_key = f"email-{po_code}-sup-{supplier['id']}-{tag}"
        email_status, email_ext_id = _send_email(
            email,
            email_pack["subject"],
            email_pack["body_text"],
            html_body=email_pack["html_body"],
        )
        email_sent = email_status == "sent"
        logged_body = f"Subjek: {email_pack['subject']}\n\n{email_pack['body_text']}"
        _insert_comm_idempotent(
            conn,
            supplier_order_id=int(order["id"]),
            supplier_id=int(supplier["id"]),
            channel="email",
            recipient=email,
            message_body=logged_body,
            delivery_status=email_status,
            external_message_id=email_ext_id,
            idempotency_key=email_key,
        )
        results.append(
            {
                "channel": "email",
                "recipient": email,
                "status": email_status,
                "subject": email_pack["subject"],
                "ai_generated": bool(email_pack["ai_generated"]),
            }
        )

    # 2. Optional WhatsApp channel (only when WhatsApp gateway is configured)
    wa_number = str(supplier.get("whatsapp_number") or supplier.get("phone") or "").strip()
    if wa_number and settings.whatsapp_api_url and settings.whatsapp_api_token:
        wa_key = f"wa-{po_code}-sup-{supplier['id']}-{tag}"
        wa_status, wa_ext_id = _send_whatsapp(wa_number, email_pack["body_text"])
        _insert_comm_idempotent(
            conn,
            supplier_order_id=int(order["id"]),
            supplier_id=int(supplier["id"]),
            channel="whatsapp",
            recipient=wa_number,
            message_body=email_pack["body_text"],
            delivery_status=wa_status,
            external_message_id=wa_ext_id,
            idempotency_key=wa_key,
        )
        results.append({"channel": "whatsapp", "recipient": wa_number, "status": wa_status})

    return {
        "deliveries": results,
        "email_sent": email_sent,
        "ai_generated": bool(email_pack["ai_generated"]),
        "ai_model": str(email_pack["ai_model"]),
        "subject": str(email_pack["subject"]),
        "body_text": str(email_pack["body_text"]),
        "deadline_wib": str(email_pack["deadline_wib"]),
    }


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
