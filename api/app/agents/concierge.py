from __future__ import annotations

import re
import time
from datetime import date, datetime, timedelta, timezone
from typing import Any

import psycopg

from app.db import create_notification, record_audit_log
from app.llm import llm_client

WIB = timezone(timedelta(hours=7))


def _clean_concierge_plain_text(text: str) -> str:
    """Remove Markdown decorators and em dashes so plain-text concierge chat bubbles read naturally."""
    cleaned = text or ""
    cleaned = cleaned.replace("—", ", ").replace("–", "-")
    cleaned = re.sub(r"\*\*(.+?)\*\*", r"\1", cleaned)
    cleaned = re.sub(r"__(.+?)__", r"\1", cleaned)
    cleaned = re.sub(r"^\s*#{1,6}\s+", "", cleaned, flags=re.MULTILINE)
    cleaned = re.sub(r"[ \t]{2,}", " ", cleaned)
    return cleaned.strip()


def cleanup_expired_confirmations(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    """
    Autonomous AI Agentic cleanup:
    1) Permanently delete unconfirmed bookings whose 10-minute email confirmation deadline has elapsed.
    2) Mark approved partnerships as expired if 2x24h confirmation deadline elapsed, and release any held room.
    3) Mark supplier POs as expired_unconfirmed if 1x24h supplier email confirmation deadline elapsed.
    """
    started = time.perf_counter()
    deleted_bookings: list[dict[str, Any]] = []
    expired_partnerships: list[dict[str, Any]] = []
    expired_supplier_orders: list[dict[str, Any]] = []

    with conn.cursor() as cur:
        cur.execute(
            """
            DELETE FROM reservations
            WHERE status = 'awaiting_confirmation'
              AND confirmation_expires_at IS NOT NULL
              AND confirmation_expires_at <= NOW()
            RETURNING id, booking_code, customer_name, customer_email, table_id, confirmation_expires_at
            """
        )
        deleted_bookings = list(cur.fetchall())

        for row in deleted_bookings:
            ai_ref = f"ai-rsv-{str(row['booking_code']).lower()}"
            cur.execute(
                """
                UPDATE agent_action_proposals
                SET status = 'rejected',
                    rejection_reason = 'Dihapus otomatis oleh AI Agentic karena tidak dikonfirmasi email dalam 10 menit.',
                    decided_at = NOW(),
                    updated_at = NOW()
                WHERE ai_proposal_ref = %s AND status = 'pending_approval'
                """,
                (ai_ref,),
            )

        cur.execute(
            """
            UPDATE partnership_inquiries
            SET status = 'expired', updated_at = NOW()
            WHERE status = 'approved_awaiting_confirmation'
              AND confirmation_expires_at IS NOT NULL
              AND confirmation_expires_at <= NOW()
            RETURNING id, inquiry_code, organization_name, contact_email, extracted_params
            """
        )
        expired_partnerships = list(cur.fetchall())

        for prt in expired_partnerships:
            params = prt.get("extracted_params") or {}
            locked_code = params.get("locked_booking_code") if isinstance(params, dict) else None
            if locked_code:
                cur.execute(
                    """
                    DELETE FROM reservations
                    WHERE booking_code = %s AND status = 'awaiting_confirmation'
                    """,
                    (str(locked_code),),
                )

        cur.execute(
            """
            UPDATE supplier_orders
            SET status = 'expired_unconfirmed', updated_at = NOW()
            WHERE status = 'sent_by_ai'
              AND confirmation_expires_at IS NOT NULL
              AND confirmation_expires_at <= NOW()
            RETURNING id, po_code, supplier_id, stock_alert_id, confirmation_expires_at
            """
        )
        expired_supplier_orders = list(cur.fetchall())

        for po in expired_supplier_orders:
            if po.get("stock_alert_id"):
                cur.execute(
                    """
                    UPDATE stock_alerts
                    SET status = 'notified_owner', updated_at = NOW()
                    WHERE id = %s AND status = 'po_dispatched'
                    """,
                    (po["stock_alert_id"],),
                )

    elapsed_ms = max(1, int((time.perf_counter() - started) * 1000))

    for row in deleted_bookings:
        record_audit_log(
            conn,
            tool_name="agentic_auto_delete_expired_booking",
            actor_type="agent",
            actor_id=None,
            tier=1,
            input_summary={
                "booking_code": row["booking_code"],
                "customer_email": row.get("customer_email"),
                "expired_at": str(row.get("confirmation_expires_at")),
            },
            output_summary={"deleted": True, "reason": "Tidak dikonfirmasi email dalam batas waktu 10 menit"},
            status="success",
            execution_ms=elapsed_ms,
        )

    for prt in expired_partnerships:
        record_audit_log(
            conn,
            tool_name="agentic_auto_expire_partnership",
            actor_type="agent",
            actor_id=None,
            tier=2,
            input_summary={
                "inquiry_code": prt["inquiry_code"],
                "organization_name": prt["organization_name"],
                "contact_email": prt.get("contact_email"),
            },
            output_summary={"status": "expired", "reason": "Tidak dikonfirmasi mitra dalam batas waktu 2x24 jam"},
            status="success",
            execution_ms=elapsed_ms,
        )
        create_notification(
            conn,
            role_target="owner",
            notif_type="partnership_expired",
            title=f"Konfirmasi Kerja Sama Kedaluwarsa: {prt['inquiry_code']}",
            body=(
                f"{prt['organization_name']} tidak menekan konfirmasi email dalam batas waktu 2x24 jam. "
                "Status pengajuan diubah menjadi kedaluwarsa dan slot ruang sementara dilepas."
            ),
            action_url="/owner/keputusan-bisnis",
            payload={"inquiry_code": prt["inquiry_code"]},
        )

    for po in expired_supplier_orders:
        record_audit_log(
            conn,
            tool_name="agentic_expire_unconfirmed_supplier_po",
            actor_type="agent",
            actor_id=None,
            tier=2,
            input_summary={
                "po_code": po["po_code"],
                "supplier_id": po.get("supplier_id"),
                "expired_at": str(po.get("confirmation_expires_at")),
            },
            output_summary={"status": "expired_unconfirmed", "reason": "Supplier tidak mengonfirmasi dalam 1x24 jam"},
            status="success",
            execution_ms=elapsed_ms,
        )
        create_notification(
            conn,
            role_target="owner",
            notif_type="supplier_po_expired",
            title=f"Konfirmasi Supplier Kedaluwarsa (1x24 Jam): {po['po_code']}",
            body=(
                f"Pihak supplier belum menekan tombol konfirmasi untuk {po['po_code']} dalam batas waktu 1x24 jam. "
                "Alert stok dikembalikan ke antrean Anda agar dapat dikirim ulang atau dialihkan ke supplier cadangan."
            ),
            action_url=f"/owner/notifikasi-stok?selected={po['stock_alert_id']}" if po.get("stock_alert_id") else "/owner/notifikasi-stok",
            payload={"po_code": po["po_code"], "stock_alert_id": po.get("stock_alert_id")},
        )

    return {
        "deleted_bookings_count": len(deleted_bookings),
        "deleted_booking_codes": [str(r["booking_code"]) for r in deleted_bookings],
        "expired_partnerships_count": len(expired_partnerships),
        "expired_partnership_codes": [str(p["inquiry_code"]) for p in expired_partnerships],
        "expired_supplier_orders_count": len(expired_supplier_orders),
        "expired_supplier_po_codes": [str(o["po_code"]) for o in expired_supplier_orders],
    }


def recommend_menu_by_preference(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    session_id: str,
    prompt: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    """Least-privilege Customer Concierge menu recommender reading only available menus with in-stock BOM."""
    started = time.perf_counter()
    lower = prompt.lower()

    max_budget = context.get("max_budget_idr")
    if max_budget is None:
        m = re.search(r"(\d{2,3})\s*(?:rb|ribu|k)\b", lower)
        if m:
            max_budget = int(m.group(1)) * 1000
        else:
            m2 = re.search(r"rp\.?\s*(\d{2,3})[.,](\d{3})", lower)
            if m2:
                max_budget = int(m2.group(1) + m2.group(2))

    wants_non_coffee = bool(re.search(r"non[- ]?kopi|tanpa kopi|bukan kopi|\bteh\b|\btea\b|\bjus\b|matcha|cokelat|chocolate|taro", lower))
    wants_coffee = (not wants_non_coffee) and bool(re.search(r"\bkopi\b|coffee|espresso|latte|americano|cappuccino|aren|butterscotch", lower))
    wants_dairy_free = bool(re.search(r"oat|alergi susu|tanpa susu sapi|dairy[- ]?free|ramah lambung|lactose", lower))
    wants_fresh = bool(re.search(r"segar|dingin|panas|buah|citrus|siang|refresh|lychee|lemon|strawberry|mango", lower))
    wants_creamy = bool(re.search(r"creamy|lembut|manis|latte|milk|susu|vanilla|butterscotch|caramel", lower))
    wants_bold = bool(re.search(r"pahit|bold|kuat|begadang|nugas|skripsi|fokus|espresso|americano", lower))
    wants_snack = bool(re.search(r"camilan|snack|pastry|croissant|donat|donut|cake|makan|lapar|pendamping|pairing", lower))
    wants_savory = bool(re.search(r"gurih|asin|pedas|wings|fries|saltbread|nugget|cireng|tahu", lower))

    tool_steps = [
        "Mengekstrak preferensi rasa, batasan diet, dan batas anggaran pelanggan",
        "Memeriksa katalog menu aktif dan stok bahan baku pembentuk (recipe_bom > 0)",
    ]

    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT m.id, m.sku, m.name, m.category, m.display_category, m.price_idr,
                   m.description, m.taste_tags, m.dietary_tags, m.image_path, m.is_featured,
                   COALESCE(BOOL_AND(i.current_stock >= rb.quantity_required), TRUE) AS bom_in_stock
            FROM menu_items m
            LEFT JOIN recipe_bom rb ON rb.menu_item_id = m.id
            LEFT JOIN ingredients i ON i.id = rb.ingredient_id
            WHERE m.is_available = TRUE
            GROUP BY m.id
            """
        )
        rows = [r for r in cur.fetchall() if r["bom_in_stock"]]

    scored: list[dict[str, Any]] = []
    for r in rows:
        score = 50
        reasons: list[str] = []
        taste = [str(t).lower() for t in (r.get("taste_tags") or [])]
        diet = [str(t).lower() for t in (r.get("dietary_tags") or [])]
        price = int(r["price_idr"])
        cat = str(r["category"])
        name_desc = f"{r.get('name', '')} {r.get('display_category', '')} {r.get('description', '')}".lower()

        if wants_coffee:
            if cat == "coffee" or bool(re.search(r"\b(kopi|coffee|latte|americano|espresso|cappuccino)\b", name_desc)):
                score += 32
                reasons.append("Menu kopi racikan BRISE")
            elif not wants_snack:
                score -= 28

        if wants_non_coffee:
            if cat == "non_coffee" or "non_coffee" in diet:
                score += 28
                reasons.append("Pilihan non-kopi")
            elif cat == "coffee":
                score -= 32

        if wants_dairy_free:
            if "oat_milk" in diet or "dairy_free" in diet or "stomach_friendly" in diet or bool(re.search(r"\boat\b", name_desc)):
                score += 30
                reasons.append("Ramah lambung / bebas susu sapi")
            elif "dairy" in diet and not re.search(r"\boat\b", name_desc):
                score -= 22

        if wants_fresh and (any(t in taste for t in ("refreshing", "fresh", "fruity", "citrus", "segar")) or bool(re.search(r"\b(tea|lychee|lemon|squash|mojito|peach|berry|mango)\b", name_desc))):
            score += 22
            reasons.append("Rasa segar menyegarkan")

        if wants_creamy and (any(t in taste for t in ("creamy", "smooth", "sweet", "manis", "lembut")) or bool(re.search(r"\b(latte|milk|susu|creamy|vanilla|butterscotch|matcha|taro|chocolate)\b", name_desc))):
            score += 22
            reasons.append("Tekstur creamy lembut")

        if wants_bold and (any(t in taste for t in ("bold", "bitter", "balanced", "pahit")) or any(k in name_desc for k in ("americano", "espresso", "long black", "arabika", "robust"))):
            score += 20
            reasons.append("Karakter kopi kuat untuk fokus")

        if wants_savory and (any(t in taste for t in ("savory", "spicy", "crispy", "cheesy", "gurih")) or any(k in name_desc for k in ("fries", "wings", "cireng", "nugget", "salt", "platter", "tahu"))):
            score += 24
            reasons.append("Camilan gurih renyah")

        if wants_snack and cat in ("pastry", "food"):
            score += 20
            reasons.append("Pas sebagai pendamping")

        if max_budget is not None:
            if price <= int(max_budget):
                score += 10
                reasons.append(f"Sesuai anggaran <= Rp {int(max_budget):,}".replace(",", "."))
            else:
                score -= 38

        if r.get("is_featured"):
            score += 6

        scored.append(
            {
                "id": int(r["id"]),
                "sku": str(r["sku"]),
                "name": str(r["name"]),
                "category": str(r.get("display_category") or cat),
                "price_idr": price,
                "description": str(r.get("description") or ""),
                "match_score": min(99, max(35, score)),
                "match_reason": " · ".join(dict.fromkeys(reasons)) if reasons else "Stok bahan aktif dan favorit di BRISE Jember",
                "taste_tags": r.get("taste_tags") or [],
                "dietary_tags": r.get("dietary_tags") or [],
                "image_path": r.get("image_path"),
                "menu_category": cat,
            }
        )

    scored.sort(key=lambda x: (-x["match_score"], -x["price_idr"] if max_budget is not None else x["price_idr"]))

    # Ensure drink + pairing diversity when customer mentions snack or general preference.
    drinks = [s for s in scored if s["menu_category"] in ("coffee", "non_coffee")]
    foods = [s for s in scored if s["menu_category"] in ("pastry", "food")]

    selected: list[dict[str, Any]] = []
    if wants_snack and drinks and foods:
        selected.extend(drinks[:2])
        selected.extend(foods[:2])
    else:
        selected.extend(scored[:4])

    for s in selected:
        s.pop("menu_category", None)

    extracted = {
        k: v
        for k, v in {
            "max_budget_idr": max_budget,
            "non_coffee": wants_non_coffee or None,
            "dairy_free_or_gentle": wants_dairy_free or None,
            "fresh": wants_fresh or None,
            "creamy": wants_creamy or None,
            "bold_coffee": wants_bold or None,
            "with_snack": wants_snack or None,
            "savory": wants_savory or None,
        }.items()
        if v is not None
    }

    menu_summary_text = "\n".join(
        f"- {m['name']} (Rp {m['price_idr']:,}): {m['match_reason']}".replace(",", ".")
        for m in selected
    )

    llm_reply = llm_client.generate_text(
        system_prompt=(
            "Anda adalah AI Barista Concierge BRISE Coffee & Eatery Jember. "
            "Jawab singkat, ramah, spesifik dalam Bahasa Indonesia sebagai teks biasa (tanpa tanda bintang Markdown **, tanpa pagar ###, tanpa em dash, tanpa emoji). "
            "Hanya rekomendasikan menu yang ada pada daftar stok terverifikasi di bawah."
        ),
        user_prompt=f"Permintaan pelanggan: {prompt}\nMenu terverifikasi stok aktif:\n{menu_summary_text}",
    )

    if llm_reply:
        llm_reply = _clean_concierge_plain_text(llm_reply)
    else:
        names = ", ".join(m["name"] for m in selected[:3])
        llm_reply = (
            f"Berdasarkan referensi Anda, pilihan yang stok bahannya tersedia hari ini adalah {names}. "
            "Klik 'Sertakan ke Booking' pada kartu menu di sisi kanan jika ingin langsung memesan tempat sekaligus."
        )

    tool_steps.append(f"Menyusun {len(selected)} kartu kurasi menu dengan kecocokan tertinggi")
    elapsed_ms = int((time.perf_counter() - started) * 1000)

    record_audit_log(
        conn,
        tool_name="concierge_menu_recommend",
        actor_type="agent",
        actor_id=context.get("user_id"),
        tier=1,
        input_summary={"session_id": session_id, "extracted": extracted},
        output_summary={"recommended_skus": [m["sku"] for m in selected]},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "session_id": session_id,
        "reply_text": llm_reply,
        "extracted_preferences": extracted,
        "recommendations": selected,
        "tool_steps": tool_steps,
    }


def handle_booking_chat_turn(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    session_id: str,
    message: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    """Assist customer reservation conversation with real-time table availability awareness."""
    started = time.perf_counter()
    cleanup_expired_confirmations(conn)

    party_size = int(context.get("party_size") or 2)
    is_vip = bool(context.get("is_vip") or False)
    req_date = context.get("date")
    req_time = context.get("time")
    duration_hours = max(1, min(6, int(context.get("duration_hours") or 2)))
    preferred_area = str(context.get("preferred_area") or "").strip()

    available_tables: list[dict[str, Any]] = []
    slot_checked = False
    with conn.cursor() as cur:
        if req_date and req_time:
            try:
                start_dt = datetime.strptime(f"{str(req_date)[:10]} {str(req_time)[:5]}", "%Y-%m-%d %H:%M").replace(tzinfo=WIB)
                end_dt = start_dt + timedelta(hours=duration_hours)
                slot_checked = True
                sql = """
                    SELECT t.code, t.name, t.capacity, t.area
                    FROM tables t
                    WHERE t.status != 'maintenance'
                      AND t.capacity >= %s
                      AND NOT EXISTS (
                          SELECT 1 FROM reservations r
                          WHERE r.table_id = t.id
                            AND r.status IN ('awaiting_confirmation', 'pending_approval', 'confirmed')
                            AND r.start_time < %s
                            AND r.end_time > %s
                      )
                """
                params: list[Any] = [party_size, end_dt, start_dt]
                if preferred_area:
                    sql += " AND t.area = %s"
                    params.append(preferred_area)
                elif is_vip:
                    sql += " AND t.area = 'meeting_corner'"
                sql += " ORDER BY t.capacity ASC"
                cur.execute(sql, params)
                available_tables = list(cur.fetchall())
            except ValueError:
                slot_checked = False

        if not slot_checked:
            cur.execute(
                "SELECT code, name, capacity, area FROM tables WHERE status != 'maintenance' AND capacity >= %s ORDER BY capacity",
                (party_size,),
            )
            available_tables = list(cur.fetchall())

    table_list = (
        ", ".join(f"{t['code']} {t['name']} ({t['capacity']} org)" for t in available_tables)
        if available_tables
        else "Tidak ada ruang kosong yang memenuhi kapasitas pada slot tersebut"
    )
    reply_text = llm_client.generate_text(
        system_prompt=(
            "Anda adalah Asisten Booking Ruangan BRISE Coffee & Eatery Jember. "
            "Bantu tamu memilih ruangan yang benar-benar tersedia sesuai data di bawah. "
            "Jelaskan bahwa jika ruangan tersedia, pengunjung cukup mengisi nama dan email aktif lalu klik Kunci Jadwal Ruangan; "
            "AI Agentic langsung mencatat booking dan mengirim email berisi kode booking serta tombol konfirmasi dengan batas waktu 10 menit (jika lewat 10 menit tidak dikonfirmasi, pemesanan dihapus otomatis). "
            "Jawab sebagai teks biasa dalam Bahasa Indonesia yang jelas, tanpa tanda bintang Markdown **, tanpa pagar ###, tanpa emoji, dan tanpa em dash."
        ),
        user_prompt=(
            f"Pesan tamu: {message}\n"
            f"Parameter: {party_size} orang, VIP={is_vip}, tgl={req_date}, jam={req_time}, durasi={duration_hours} jam\n"
            f"Ruang tersedia terverifikasi DB: {table_list}"
        ),
    )

    if reply_text:
        reply_text = _clean_concierge_plain_text(reply_text)
    else:
        if available_tables:
            names = ", ".join(f"{t['code']} ({t['name']}, {t['capacity']} org)" for t in available_tables[:3])
            reply_text = (
                f"Ruang tersedia untuk {party_size} orang: {names}. "
                "Lengkapi nama pemesan dan email aktif Anda di panel kanan lalu klik Kunci Jadwal Ruangan. "
                "Kode booking dan tombol konfirmasi akan langsung dikirim ke email Anda (batas konfirmasi 10 menit)."
            )
        else:
            reply_text = (
                f"Mohon maaf, belum ada ruang kosong yang sesuai untuk {party_size} orang pada jadwal tersebut. "
                "Silakan pilih jam alternatif atau sesuaikan jumlah tamu di panel kanan."
            )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="concierge_booking_chat",
        actor_type="agent",
        actor_id=None,
        tier=1,
        input_summary={"session_id": session_id, "party_size": party_size, "is_vip": is_vip, "slot_checked": slot_checked},
        output_summary={"intent": "booking_guidance", "available_count": len(available_tables)},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "session_id": session_id,
        "reply_text": reply_text,
        "intent": "booking_guidance",
        "extracted_slots": {
            "party_size": party_size,
            "is_vip": is_vip,
            "date": req_date,
            "time": req_time,
        },
    }


def handle_partnership_chat_turn(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    session_id: str,
    message: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    """Answer prospective partner questions using N-HiTS crowd forecast and room capacities."""
    started = time.perf_counter()
    req_date_str = context.get("requested_date")
    guests = context.get("guests_estimate")

    crowd_note = "Hari kerja (Senin-Kamis) cenderung lebih lega dibandingkan akhir pekan (Jumat malam-Minggu)."
    if req_date_str:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT q50 FROM forecast_results
                WHERE forecast_run_id = (SELECT id FROM forecast_runs WHERE status = 'completed' ORDER BY run_at DESC LIMIT 1)
                  AND target_type = 'revenue' AND target_id IS NULL AND forecast_date = %s
                LIMIT 1
                """,
                (req_date_str,),
            )
            fc = cur.fetchone()
            if fc:
                q50 = float(fc["q50"])
                crowd_note = (
                    f"Berdasarkan proyeksi N-HiTS tanggal {req_date_str}, estimasi omset gerai sekitar "
                    f"Rp {int(round(q50)):,}".replace(",", ".")
                    + (" (kepadatan tinggi, disarankan Meeting Corner VIP atau skema minimum order)." if q50 >= 4_200_000 else " (kepadatan normal, sangat kondusif untuk acara komunitas).")
                )

    reply = llm_client.generate_text(
        system_prompt=(
            "Anda adalah AI Partnership Concierge BRISE Coffee & Eatery Jember. "
            "Jelaskan kapasitas ruang (Meeting Corner A 10 pax, Meeting Corner VIP 16 pax, Outdoor Patio hingga 30 pax), "
            "skema minimum order atau paket coffee break, dan jelaskan alur pengajuan: isi formulir beserta email aktif di panel kanan, "
            "pengajuan langsung dicatat dengan status menunggu konfirmasi Pemilik, dan setelah disetujui Pemilik, email konfirmasi dikirim dengan batas waktu 2x24 jam. "
            "Jawab sebagai teks biasa dalam Bahasa Indonesia sopan dan lugas, tanpa tanda bintang Markdown **, tanpa pagar ###, tanpa emoji, dan tanpa em dash."
        ),
        user_prompt=f"Pertanyaan calon mitra: {message}\nInfo proyeksi tanggal: {crowd_note}\nEstimasi peserta: {guests}",
    )

    if reply:
        reply = _clean_concierge_plain_text(reply)
    else:
        reply = (
            f"Terima kasih telah menghubungi BRISE Coffee & Eatery Jember. {crowd_note} "
            "Untuk acara komunitas atau workshop, tersedia Meeting Corner A (10 org), Meeting Corner VIP (16 org), dan Outdoor Patio (hingga 30 org) dengan skema paket konsumsi atau bagi hasil. "
            "Silakan isi formulir beserta email aktif dan unggah PDF proposal di panel kanan. Pengajuan langsung dicatat menunggu konfirmasi Pemilik, dan setelah disetujui, email konfirmasi dengan batas waktu 2x24 jam akan dikirim ke email Anda."
        )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="concierge_partnership_chat",
        actor_type="agent",
        actor_id=None,
        tier=1,
        input_summary={"session_id": session_id, "requested_date": req_date_str},
        output_summary={"answered": True},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "session_id": session_id,
        "reply_text": reply,
        "extracted_params": {
            "requested_date": req_date_str,
            "guests_estimate": guests,
            "crowd_note": crowd_note,
        },
    }


def evaluate_partnership_proposal(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    inquiry_id: int,
    inquiry: dict[str, Any],
) -> dict[str, Any]:
    """Compute partnership fit_score against N-HiTS crowd forecast and generate initial reply draft."""
    started = time.perf_counter()
    guests = int(inquiry.get("guests_estimate") or 15)
    budget = int(inquiry.get("budget_idr") or 0)
    req_date_str = inquiry.get("requested_date")
    event_type = str(inquiry.get("event_type") or "community_event")

    score = 68.0
    crowd_level = "normal"

    if 8 <= guests <= 35:
        score += 12.0
    elif guests > 50:
        score -= 8.0

    if budget >= 2_500_000:
        score += 12.0
    elif budget >= 1_000_000:
        score += 7.0

    if event_type in ("workshop", "community_screening", "corporate_meeting"):
        score += 6.0

    if req_date_str:
        try:
            d = datetime.strptime(str(req_date_str)[:10], "%Y-%m-%d").date()
            is_weekend = d.weekday() in (4, 5, 6)
            with conn.cursor() as cur:
                cur.execute(
                    """
                    SELECT AVG(q50) AS avg_rev FROM forecast_results
                    WHERE forecast_run_id = (SELECT id FROM forecast_runs WHERE status = 'completed' ORDER BY run_at DESC LIMIT 1)
                      AND target_type = 'revenue' AND target_id IS NULL
                    """
                )
                avg_row = cur.fetchone()
                avg_rev = float(avg_row["avg_rev"]) if avg_row and avg_row["avg_rev"] else 3_500_000.0
                cur.execute(
                    """
                    SELECT q50 FROM forecast_results
                    WHERE forecast_run_id = (SELECT id FROM forecast_runs WHERE status = 'completed' ORDER BY run_at DESC LIMIT 1)
                      AND target_type = 'revenue' AND target_id IS NULL AND forecast_date = %s
                    LIMIT 1
                    """,
                    (d,),
                )
                fc_row = cur.fetchone()
                if fc_row:
                    q50 = float(fc_row["q50"])
                    if q50 > avg_rev * 1.15:
                        crowd_level = "high"
                        if budget < 2_000_000:
                            score -= 10.0
                    else:
                        crowd_level = "low_to_normal"
                        score += 6.0
                elif not is_weekend:
                    crowd_level = "weekday_available"
                    score += 5.0
        except Exception:
            pass

    fit_score = round(min(98.0, max(35.0, score)), 2)
    recommended_area = "MC-02 (Meeting Corner VIP)" if guests <= 18 else "OUT-03 (Outdoor Patio) + MC-02"

    draft_reply = (
        f"Halo {inquiry.get('organization_name', 'Calon Mitra')}, terima kasih telah mengajukan proposal "
        f"{inquiry.get('event_title', 'kerja sama')} ke BRISE Coffee & Eatery Jember. "
        f"Untuk estimasi {guests} peserta, kami merekomendasikan area {recommended_area}. "
        "Proposal Anda sedang ditinjau oleh Pemilik BRISE beserta kesesuaian jadwal operasional gerai."
    )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="evaluate_partnership_proposal",
        actor_type="agent",
        actor_id=None,
        tier=1,
        input_summary={"inquiry_id": inquiry_id, "guests": guests, "budget_idr": budget},
        output_summary={"fit_score": fit_score, "recommended_area": recommended_area, "crowd_level": crowd_level},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "inquiry_id": inquiry_id,
        "ai_proposal_ref": f"ai-partner-{inquiry_id}",
        "fit_score": fit_score,
        "extracted_params": {
            "recommended_area": recommended_area,
            "crowd_level": crowd_level,
            "catering_recommended": guests >= 10,
        },
        "draft_reply": draft_reply,
        "recommended_tier": 3 if guests > 16 or budget >= 2_000_000 else 2,
    }
