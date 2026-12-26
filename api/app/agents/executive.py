from __future__ import annotations

import json
import re
import secrets
import time
from datetime import datetime, timedelta
from typing import Any

import psycopg

from app.agents.supply_chain import dispatch_supplier_po
from app.db import create_notification, fetch_business_rules, record_audit_log
from app.llm import llm_client


def execute_owner_command(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    context: dict[str, Any],
) -> dict[str, Any]:
    """Executive Command Agent: execute Owner natural-language decisions with deterministic guardrails."""
    started = time.perf_counter()
    lower = command.lower()
    rules = fetch_business_rules(conn)
    tool_steps: list[str] = []

    # 1. Intent: Update business guardrail rule (plafon PO / margin promo / SLA mitra).
    if re.search(r"(naikkan|turunkan|ubah|set|atur).*(plafon|batas|margin|sla|guardrail)", lower):
        return _handle_update_guardrail(conn, owner_id=owner_id, command=command, lower=lower, started=started)

    # 2. Intent: Switch supplier to fallback supplier.
    if re.search(r"(alihkan|ganti|pindah).*(mitra|pemasok|supplier|cadangan)", lower):
        return _handle_switch_supplier(conn, owner_id=owner_id, command=command, started=started)

    # 3. Intent: Dispatch PO(s) to stock suppliers.
    if re.search(r"(eksekusi|kirim|setujui|hubungi|pesan|order|restok).*(po|stok|mitra|pemasok|susu|kopi|sirup|bahan)", lower):
        return _handle_dispatch_pos(conn, owner_id=owner_id, command=command, lower=lower, started=started)

    # 4. Intent: Approve partnership & lock room schedule.
    if re.search(r"(terima|setujui|acc|kunci).*(proposal|kerja sama|kerjasama|kemitraan|acara|meeting|vip|prt-)", lower):
        return _handle_partnership_approval(conn, owner_id=owner_id, command=command, lower=lower, started=started)

    # 5. Intent: Publish menu bundling promo respecting min_promo_margin_pct guardrail.
    if re.search(r"(buat|aktifkan|luncurkan|promo|bundling|paket)", lower):
        return _handle_publish_bundling(conn, owner_id=owner_id, command=command, lower=lower, rules=rules, started=started)

    # 6. Default Intent: Executive BI Snapshot.
    tool_steps.append("Mengambil ringkasan omset 30 hari, proyeksi N-HiTS, peringatan stok, dan status PO mitra")
    snapshot = _fetch_executive_snapshot(conn)
    reply = llm_client.generate_text(
        system_prompt=(
            "Anda adalah Executive Command Agent BRISE Coffee & Eatery Jember untuk Pemilik bisnis. "
            "Jawab ringkas, tajam, berbasis angka aktual berikut dalam Bahasa Indonesia tanpa emoji dan tanpa em dash."
        ),
        user_prompt=f"Perintah/Pertanyaan Pemilik: {command}\nSnapshot Data Aktual: {json.dumps(snapshot, default=str)}",
    )
    if not reply:
        actual_fmt = f"{snapshot['actual_revenue_30d']:,}".replace(",", ".")
        proj_fmt = f"{snapshot['projected_revenue_30d']:,}".replace(",", ".")
        reply = (
            f"Ringkasan operasional saat ini: omset 30 hari terakhir Rp {actual_fmt}, "
            f"proyeksi N-HiTS 30 hari ke depan Rp {proj_fmt}, "
            f"terdapat {snapshot['active_stock_alerts']} peringatan stok aktif, {snapshot['draft_pos']} draf PO siap kirim, "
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
        "intent": "executive_snapshot",
        "status": "completed",
        "tool_steps": tool_steps,
        "reply_text": reply,
        "execution_result": {"type": "snapshot", "data": snapshot},
    }


def _handle_dispatch_pos(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    started: float,
) -> dict[str, Any]:
    tool_steps = ["Memeriksa draf PO peringatan stok bulan depan di Supabase PostgreSQL"]
    po_match = re.search(r"\b(PO-[A-Z0-9-]+)\b", command, re.IGNORECASE)

    with conn.cursor() as cur:
        if po_match:
            cur.execute(
                "SELECT id, po_code, total_idr FROM supplier_orders WHERE UPPER(po_code) = %s AND status IN ('draft', 'rejected_by_supplier')",
                (po_match.group(1).upper(),),
            )
        else:
            cur.execute(
                """
                SELECT so.id, so.po_code, so.total_idr, s.name AS supplier_name, so.items
                FROM supplier_orders so
                JOIN suppliers s ON s.id = so.supplier_id
                WHERE so.status IN ('draft', 'rejected_by_supplier')
                ORDER BY so.created_at ASC
                LIMIT 10
                """
            )
        candidates = cur.fetchall()

    # Optional keyword filtering when owner specifies specific ingredient (e.g. susu / kopi / sirup).
    if not po_match and candidates and not re.search(r"\b(semua|seluruh|all)\b", lower):
        keywords = [kw for kw in ("susu", "kopi", "arabika", "robusta", "sirup", "vanila", "oat", "croissant", "cup", "matcha") if kw in lower]
        if keywords:
            filtered = [
                c for c in candidates
                if any(kw in json.dumps(c.get("items") or []).lower() or kw in str(c.get("supplier_name", "")).lower() for kw in keywords)
            ]
            if filtered:
                candidates = filtered

    if not candidates:
        return {
            "intent": "dispatch_supplier_po",
            "status": "completed",
            "tool_steps": tool_steps + ["Tidak ditemukan draf PO tertunda yang cocok"],
            "reply_text": "Saat ini tidak ada draf PO berstatus menunggu pengiriman yang cocok dengan perintah Anda. Jalankan analisa N-HiTS di panel Manager jika ada penjualan baru.",
            "execution_result": {"type": "po_dispatch", "orders": []},
        }

    dispatched: list[dict[str, Any]] = []
    errors: list[str] = []
    for c in candidates:
        tool_steps.append(f"Menyiapkan PDF PO resmi {c['po_code']} dan mengirim pesan ke mitra pemasok")
        try:
            res = dispatch_supplier_po(conn, order_id=int(c["id"]), owner_id=owner_id, note=f"Perintah Command Center: {command[:160]}")
            dispatched.append(
                {
                    "po_code": res["po_code"],
                    "supplier_name": res["supplier_name"],
                    "total_idr": int(c["total_idr"]),
                    "pdf_storage_path": res["pdf_storage_path"],
                    "confirm_url": res["confirm_url"],
                    "deliveries": res["deliveries"],
                }
            )
        except Exception as exc:
            errors.append(f"{c['po_code']}: {exc}")

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="executive_dispatch_supplier_po",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"command": command},
        output_summary={"dispatched_count": len(dispatched), "errors": errors},
        status="success" if dispatched else "blocked",
        execution_ms=elapsed_ms,
    )

    if dispatched:
        codes = ", ".join(d["po_code"] for d in dispatched)
        reply = f"Perintah selesai dieksekusi. {len(dispatched)} Purchase Order ({codes}) beserta dokumen PDF telah dikirim Agentic AI ke mitra pemasok terkait."
        if errors:
            reply += " Catatan terkendala: " + "; ".join(errors)
    else:
        reply = "Eksekusi PO diblokir oleh guardrail: " + "; ".join(errors)

    return {
        "intent": "dispatch_supplier_po",
        "status": "completed" if dispatched else "blocked",
        "tool_steps": tool_steps,
        "reply_text": reply,
        "execution_result": {"type": "po_dispatch", "orders": dispatched, "errors": errors},
    }


def _handle_switch_supplier(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    started: float,
) -> dict[str, Any]:
    tool_steps = ["Mencari PO yang perlu dialihkan ke mitra cadangan"]
    po_match = re.search(r"\b(PO-[A-Z0-9-]+)\b", command, re.IGNORECASE)

    with conn.cursor() as cur:
        if po_match:
            cur.execute("SELECT * FROM supplier_orders WHERE UPPER(po_code) = %s LIMIT 1", (po_match.group(1).upper(),))
        else:
            cur.execute(
                "SELECT * FROM supplier_orders WHERE status IN ('rejected_by_supplier', 'draft', 'sent_by_ai') ORDER BY updated_at DESC LIMIT 1"
            )
        order = cur.fetchone()
        if not order:
            return {
                "intent": "switch_fallback_supplier",
                "status": "completed",
                "tool_steps": tool_steps,
                "reply_text": "Tidak ditemukan PO aktif yang dapat dialihkan ke mitra pemasok cadangan.",
                "execution_result": None,
            }

        cur.execute(
            "SELECT * FROM suppliers WHERE is_active = TRUE AND id != %s ORDER BY rating DESC LIMIT 1",
            (order["supplier_id"],),
        )
        fallback = cur.fetchone()
        if not fallback:
            return {
                "intent": "switch_fallback_supplier",
                "status": "failed",
                "tool_steps": tool_steps,
                "reply_text": "Belum ada mitra pemasok cadangan aktif yang terdaftar.",
                "execution_result": None,
            }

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

    tool_steps.append(f"Mengalihkan {order['po_code']} ke {fallback['name']} dan mengirim PO baru")
    res = dispatch_supplier_po(conn, order_id=int(order["id"]), owner_id=owner_id, note=f"Pengalihan ke {fallback['name']}")

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="executive_switch_fallback_supplier",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"po_code": order["po_code"], "new_supplier": fallback["code"]},
        output_summary={"dispatched": True},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "intent": "switch_fallback_supplier",
        "status": "completed",
        "tool_steps": tool_steps,
        "reply_text": f"PO {order['po_code']} berhasil dialihkan ke mitra cadangan {fallback['name']} dan sudah dikirim beserta PDF resmi.",
        "execution_result": {"type": "po_dispatch", "orders": [res]},
    }


def _handle_partnership_approval(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    started: float,
) -> dict[str, Any]:
    tool_steps = ["Mencari pengajuan kerja sama yang menunggu keputusan Pemilik"]
    code_match = re.search(r"\b(PRT-[A-Z0-9-]+)\b", command, re.IGNORECASE)

    with conn.cursor() as cur:
        if code_match:
            cur.execute("SELECT * FROM partnership_inquiries WHERE UPPER(inquiry_code) = %s LIMIT 1", (code_match.group(1).upper(),))
        else:
            cur.execute(
                """
                SELECT * FROM partnership_inquiries
                WHERE status IN ('pending_decision', 'clarification_pending', 'new')
                ORDER BY COALESCE(fit_score, 0) DESC, created_at ASC
                LIMIT 1
                """
            )
        inquiry = cur.fetchone()
        if not inquiry:
            return {
                "intent": "finalize_partnership",
                "status": "completed",
                "tool_steps": tool_steps,
                "reply_text": "Saat ini tidak ada proposal kerja sama berstatus menunggu keputusan.",
                "execution_result": None,
            }

        # Parse time range e.g. 18:00-21:00 or default 18:00-21:00.
        t_match = re.search(r"(\d{1,2})[:.](\d{2})\s*[-–sampai]+\s*(\d{1,2})[:.](\d{2})", lower)
        start_h, start_m = (int(t_match.group(1)), int(t_match.group(2))) if t_match else (18, 0)
        end_h, end_m = (int(t_match.group(3)), int(t_match.group(4))) if t_match else (21, 0)

        target_date = inquiry.get("requested_date") or (datetime.now().date() + timedelta(days=3))
        start_dt = datetime(target_date.year, target_date.month, target_date.day, start_h, start_m)
        end_dt = datetime(target_date.year, target_date.month, target_date.day, end_h, end_m)
        if end_dt <= start_dt:
            end_dt = start_dt + timedelta(hours=3)

        table_code_pref = "MC-02" if "vip" in lower or int(inquiry.get("guests_estimate") or 10) > 10 else "MC-01"
        cur.execute("SELECT * FROM tables WHERE code = %s LIMIT 1", (table_code_pref,))
        table = cur.fetchone()
        if not table:
            cur.execute("SELECT * FROM tables ORDER BY capacity DESC LIMIT 1")
            table = cur.fetchone()

        tool_steps.append(f"Memverifikasi bentrok jadwal ruang {table['code']} pada {target_date} {start_h:02d}:{start_m:02d}-{end_h:02d}:{end_m:02d}")

        cur.execute(
            """
            SELECT id FROM reservations
            WHERE table_id = %s
              AND status IN ('pending_approval', 'confirmed')
              AND start_time < %s
              AND end_time > %s
            FOR UPDATE
            """,
            (table["id"], end_dt, start_dt),
        )
        if cur.fetchone():
            return {
                "intent": "finalize_partnership",
                "status": "blocked",
                "tool_steps": tool_steps + ["Terdeteksi bentrok jadwal pada ruang tersebut"],
                "reply_text": f"Ruang {table['code']} ({table['name']}) sudah terisi pada jam tersebut. Silakan tentukan jam atau ruang lain.",
                "execution_result": None,
            }

        booking_code = f"RSV-{secrets.token_hex(3).upper()}"
        cur.execute(
            """
            INSERT INTO reservations
                (booking_code, user_id, customer_name, contact, table_id, start_time, end_time,
                 party_size, status, tier, is_vip, notes, confirmation_channel, created_at, updated_at)
            VALUES
                (%s, %s, %s, %s, %s, %s, %s, %s, 'confirmed', 3, TRUE, %s, 'owner_command', NOW(), NOW())
            """,
            (
                booking_code,
                inquiry.get("user_id"),
                f"{inquiry['organization_name']} ({inquiry['contact_name']})",
                inquiry["contact_phone"],
                table["id"],
                start_dt,
                end_dt,
                max(1, int(inquiry.get("guests_estimate") or 12)),
                f"Kunci ruang acara kerja sama {inquiry['inquiry_code']}: {inquiry['event_title']}",
            ),
        )

        params = dict(inquiry.get("extracted_params") or {})
        params["locked_booking_code"] = booking_code
        params["owner_command_note"] = command[:250]

        cur.execute(
            """
            UPDATE partnership_inquiries
            SET status = 'approved',
                extracted_params = %s::jsonb,
                updated_at = NOW()
            WHERE id = %s
            """,
            (json.dumps(params), inquiry["id"]),
        )

    tool_steps.append(f"Proposal {inquiry['inquiry_code']} disetujui dan ruang {table['code']} terkunci ({booking_code})")
    create_notification(
        conn,
        role_target="manager",
        notif_type="partnership_approved",
        title=f"Kerja Sama Disetujui Pemilik: {inquiry['organization_name']}",
        body=f"Ruang {table['code']} dikunci ({booking_code}) untuk {inquiry['event_title']} pada {target_date}.",
        action_url="/manager/operasional-ruang",
        payload={"inquiry_code": inquiry["inquiry_code"], "booking_code": booking_code},
    )

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="finalize_partnership_and_lock_room",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"inquiry_code": inquiry["inquiry_code"], "table": table["code"]},
        output_summary={"status": "approved", "booking_code": booking_code},
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "intent": "finalize_partnership",
        "status": "completed",
        "tool_steps": tool_steps,
        "reply_text": (
            f"Proposal {inquiry['inquiry_code']} ({inquiry['organization_name']}) resmi disetujui. "
            f"Ruang {table['code']} ({table['name']}) telah dikunci pada {target_date} pukul {start_h:02d}:{start_m:02d}-{end_h:02d}:{end_m:02d} WIB "
            f"dengan kode booking {booking_code}."
        ),
        "execution_result": {
            "type": "partnership_lock",
            "inquiry_code": inquiry["inquiry_code"],
            "organization_name": inquiry["organization_name"],
            "event_title": inquiry["event_title"],
            "booking_code": booking_code,
            "table": f"{table['code']} · {table['name']}",
            "schedule": f"{target_date} {start_h:02d}:{start_m:02d}-{end_h:02d}:{end_m:02d} WIB",
        },
    }


def _handle_publish_bundling(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    rules: dict[str, Any],
    started: float,
) -> dict[str, Any]:
    min_margin = float(rules.get("min_promo_margin_pct", 35.0))
    m_margin = re.search(r"margin\s*(?:minimal|min)?\s*(\d{1,2}(?:\.\d+)?)\s*%", lower)
    target_margin = max(min_margin, float(m_margin.group(1))) if m_margin else max(min_margin, 38.0)

    tool_steps = [f"Menghitung paket bundling dengan validasi guardrail margin >= {target_margin:.1f}%"]

    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT id, sku, name, category, price_idr, cogs_idr
            FROM menu_items
            WHERE is_available = TRUE AND category IN ('coffee', 'pastry')
            ORDER BY is_featured DESC, price_idr ASC
            """
        )
        items = cur.fetchall()

    coffee = next((m for m in items if m["category"] == "coffee" and ("oat" in m["name"].lower() or "latte" in m["name"].lower() or "kopi" in m["name"].lower())), None)
    pastry = next((m for m in items if m["category"] == "pastry" and "croissant" in m["name"].lower()), None)
    if not coffee:
        coffee = next((m for m in items if m["category"] == "coffee"), None)
    if not pastry:
        pastry = next((m for m in items if m["category"] == "pastry"), None)

    if not coffee or not pastry:
        return {
            "intent": "publish_menu_bundling_promo",
            "status": "failed",
            "tool_steps": tool_steps,
            "reply_text": "Data menu kopi atau pastry belum mencukupi untuk menyusun paket bundling.",
            "execution_result": None,
        }

    normal_price = int(coffee["price_idr"]) + int(pastry["price_idr"])
    total_cogs = int(coffee["cogs_idr"]) + int(pastry["cogs_idr"])
    min_allowed_price = int(round((total_cogs / max(0.05, 1.0 - (target_margin / 100.0))) / 1000.0) * 1000)
    discounted = int(round((normal_price * 0.88) / 1000.0) * 1000)
    bundle_price = max(min_allowed_price, discounted)
    actual_margin = round(((bundle_price - total_cogs) / max(1, bundle_price)) * 100.0, 1)

    bundle_meta = {
        "active": True,
        "bundle_title": f"Paket {coffee['name']} + {pastry['name']}",
        "partner_sku": pastry["sku"],
        "partner_name": pastry["name"],
        "normal_price_idr": normal_price,
        "bundle_price_idr": bundle_price,
        "margin_pct": actual_margin,
        "activated_at": datetime.now().isoformat(),
    }

    with conn.cursor() as cur:
        cur.execute(
            "UPDATE menu_items SET promo_bundle_meta = %s::jsonb, updated_at = NOW() WHERE id = %s",
            (json.dumps(bundle_meta), coffee["id"]),
        )

    tool_steps.append(f"Mengaktifkan promo bundling pada katalog rekomendasi AI (margin aktual {actual_margin}%)")
    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="publish_menu_bundling_promo",
        actor_type="user",
        actor_id=owner_id,
        tier=2,
        input_summary={"command": command, "min_margin_pct": target_margin},
        output_summary=bundle_meta,
        status="success",
        execution_ms=elapsed_ms,
    )

    return {
        "intent": "publish_menu_bundling_promo",
        "status": "completed",
        "tool_steps": tool_steps,
        "reply_text": (
            f"Paket {bundle_meta['bundle_title']} resmi diaktifkan dengan harga bundling "
            f"Rp {bundle_price:,}".replace(",", ".")
            + f" (normal Rp {normal_price:,}".replace(",", ".")
            + f", estimasi margin {actual_margin}%, patuh guardrail >= {min_margin:.1f}%). "
            "Menu ini kini ikut diprioritaskan pada rekomendasi AI pelanggan."
        ),
        "execution_result": {"type": "promo_bundle", "bundle": bundle_meta},
    }


def _handle_update_guardrail(
    conn: psycopg.Connection[dict[str, Any]],
    *,
    owner_id: int,
    command: str,
    lower: str,
    started: float,
) -> dict[str, Any]:
    tool_steps = ["Memvalidasi parameter perubahan guardrail pada tabel business_rules"]

    # Detect numeric value (supports Rp 10.000.000, 10 juta, 40%, 8 jam).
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
            "tool_steps": tool_steps,
            "reply_text": "Sebutkan angka nominal atau persentase guardrail yang ingin diterapkan (misal: Rp 10.000.000 atau 38%).",
            "execution_result": None,
        }

    if "otomatis" in lower and ("po" in lower or "plafon" in lower or "restok" in lower):
        key, val_key, val_cast = "auto_restock_po_plafon_idr", "amount", int(round(val_num))
    elif "plafon" in lower or "po" in lower:
        key, val_key, val_cast = "plafon_po_idr", "amount", int(round(val_num))
    elif "margin" in lower:
        key, val_key, val_cast = "min_promo_margin_pct", "percentage", round(float(val_num), 2)
    elif "sla" in lower:
        key, val_key, val_cast = "supplier_sla_hours", "hours", int(round(val_num))
    else:
        key, val_key, val_cast = "auto_restock_po_plafon_idr", "amount", int(round(val_num))

    with conn.cursor() as cur:
        cur.execute(
            """
            UPDATE business_rules
            SET value = %s::jsonb, updated_by = %s, updated_at = NOW()
            WHERE key = %s
            RETURNING label
            """,
            (json.dumps({val_key: val_cast}), owner_id, key),
        )
        updated = cur.fetchone()

    label = updated["label"] if updated else key
    tool_steps.append(f"Memperbarui kebijakan {key} menjadi {val_cast}")

    elapsed_ms = int((time.perf_counter() - started) * 1000)
    record_audit_log(
        conn,
        tool_name="update_business_guardrail",
        actor_type="user",
        actor_id=owner_id,
        tier=3,
        input_summary={"key": key, "new_value": val_cast},
        output_summary={"updated": bool(updated)},
        status="success",
        execution_ms=elapsed_ms,
    )

    formatted_val = f"Rp {val_cast:,}".replace(",", ".") if val_key == "amount" else (f"{val_cast}%" if val_key == "percentage" else f"{val_cast} jam")
    return {
        "intent": "update_business_guardrail",
        "status": "completed",
        "tool_steps": tool_steps,
        "reply_text": f"Kebijakan guardrail '{label}' telah diperbarui menjadi {formatted_val} dan tercatat pada Audit Log permanen.",
        "execution_result": {"type": "guardrail_update", "key": key, "label": label, "value": formatted_val},
    }


def _fetch_executive_snapshot(conn: psycopg.Connection[dict[str, Any]]) -> dict[str, Any]:
    with conn.cursor() as cur:
        cur.execute(
            "SELECT COALESCE(SUM(total_idr), 0) AS rev FROM sales_transactions WHERE sold_at >= NOW() - INTERVAL '30 days'"
        )
        actual_rev = int(cur.fetchone()["rev"] or 0)

        cur.execute(
            """
            SELECT COALESCE(SUM(q50), 0) AS proj
            FROM forecast_results
            WHERE target_type = 'revenue'
              AND forecast_run_id = (SELECT id FROM forecast_runs WHERE status = 'completed' ORDER BY run_at DESC LIMIT 1)
            """
        )
        proj_rev = int(round(float(cur.fetchone()["proj"] or 0)))

        cur.execute("SELECT COUNT(*) AS cnt FROM stock_alerts WHERE status IN ('notified_owner', 'po_dispatched')")
        active_alerts = int(cur.fetchone()["cnt"] or 0)

        cur.execute("SELECT COUNT(*) AS cnt FROM supplier_orders WHERE status = 'draft'")
        draft_pos = int(cur.fetchone()["cnt"] or 0)

        cur.execute("SELECT COUNT(*) AS cnt FROM partnership_inquiries WHERE status IN ('new', 'clarification_pending', 'pending_decision')")
        pending_partnerships = int(cur.fetchone()["cnt"] or 0)

    return {
        "actual_revenue_30d": actual_rev,
        "projected_revenue_30d": proj_rev,
        "active_stock_alerts": active_alerts,
        "draft_pos": draft_pos,
        "pending_partnerships": pending_partnerships,
    }
