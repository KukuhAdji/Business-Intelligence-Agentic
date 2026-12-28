from __future__ import annotations

import json
import socket
import sys
import threading
import unittest
from datetime import date, datetime, timedelta, timezone
from pathlib import Path
from typing import Any
from unittest.mock import MagicMock, patch

API_DIR = Path(__file__).resolve().parent.parent
if str(API_DIR) not in sys.path:
    sys.path.insert(0, str(API_DIR))

from app.agents.concierge import _clean_concierge_plain_text, cleanup_expired_confirmations  # noqa: E402
from app.agents.supply_chain import (  # noqa: E402
    compose_owner_supplier_confirmed_message,
    evaluate_stock_alerts_and_orders,
)
from app.config import Settings  # noqa: E402
from app.integrations.outreach import (  # noqa: E402
    dispatch_supplier_messages,
    generate_ai_supplier_email,
    send_partnership_approval_email,
    send_smtp_email,
)


class _FakeMiniSmtpServer:
    """Minimal local SMTP server for verifying real smtplib AUTH/MAIL/RCPT/DATA wire flow."""

    def __init__(self) -> None:
        self.received_messages: list[dict[str, Any]] = []
        self._sock = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
        self._sock.bind(("127.0.0.1", 0))
        self.port = self._sock.getsockname()[1]
        self._sock.listen(5)
        self._running = True
        self._thread = threading.Thread(target=self._serve, daemon=True)
        self._thread.start()

    def _serve(self) -> None:
        self._sock.settimeout(0.5)
        while self._running:
            try:
                client, _ = self._sock.accept()
            except socket.timeout:
                continue
            except OSError:
                break
            self._handle_client(client)

    def _handle_client(self, client: socket.socket) -> None:
        with client:
            f = client.makefile("rwb", buffering=0)
            f.write(b"220 brise-test-smtp ESMTP\r\n")
            mail_from = ""
            rcpt_to: list[str] = []
            data_lines: list[str] = []
            in_data = False
            while True:
                raw = f.readline()
                if not raw:
                    break
                line = raw.decode("utf-8", errors="replace").rstrip("\r\n")
                if in_data:
                    if line == ".":
                        in_data = False
                        self.received_messages.append(
                            {"mail_from": mail_from, "rcpt_to": list(rcpt_to), "body": "\n".join(data_lines)}
                        )
                        f.write(b"250 2.0.0 OK queued\r\n")
                    else:
                        data_lines.append(line)
                    continue

                upper = line.upper()
                if upper.startswith("EHLO") or upper.startswith("HELO"):
                    f.write(b"250-brise-test-smtp\r\n250 AUTH PLAIN LOGIN\r\n")
                elif upper.startswith("AUTH"):
                    f.write(b"235 2.7.0 Authentication successful\r\n")
                elif upper.startswith("MAIL FROM:"):
                    mail_from = line[10:].strip()
                    f.write(b"250 OK\r\n")
                elif upper.startswith("RCPT TO:"):
                    rcpt_to.append(line[8:].strip())
                    f.write(b"250 OK\r\n")
                elif upper == "DATA":
                    in_data = True
                    data_lines = []
                    f.write(b"354 End data with <CR><LF>.<CR><LF>\r\n")
                elif upper == "QUIT":
                    f.write(b"221 Bye\r\n")
                    break
                else:
                    f.write(b"250 OK\r\n")

    def close(self) -> None:
        self._running = False
        self._sock.close()
        self._thread.join(timeout=2.0)


class TestConciergeAndSmtpOutreach(unittest.TestCase):
    def test_clean_concierge_plain_text_strips_markdown_and_em_dashes(self) -> None:
        raw = "### Rekomendasi\n1. **Vanilla Oat Latte** — cocok untuk __nugas__!"
        cleaned = _clean_concierge_plain_text(raw)
        self.assertNotIn("**", cleaned)
        self.assertNotIn("__", cleaned)
        self.assertNotIn("###", cleaned)
        self.assertNotIn("—", cleaned)
        self.assertIn("Vanilla Oat Latte", cleaned)

    def test_cleanup_expired_confirmations_handles_bookings_partnerships_and_supplier_pos(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchall.side_effect = [
            [
                {
                    "id": 10,
                    "booking_code": "RSV-EXP001",
                    "customer_name": "Kukuh",
                    "customer_email": "kukuhadji398@gmail.com",
                    "table_id": 3,
                    "confirmation_expires_at": datetime.now(timezone.utc) - timedelta(minutes=2),
                }
            ],
            [
                {
                    "id": 20,
                    "inquiry_code": "PRT-EXP001",
                    "organization_name": "Himpunan UNESA",
                    "contact_email": "kukuh.23103@mhs.unesa.ac.id",
                    "extracted_params": {"locked_booking_code": "RSV-HOLD01"},
                }
            ],
            [
                {
                    "id": 30,
                    "po_code": "PO-EXP-001",
                    "supplier_id": 1,
                    "stock_alert_id": 5,
                    "confirmation_expires_at": datetime.now(timezone.utc) - timedelta(hours=1),
                }
            ],
        ]
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        with (
            patch("app.agents.concierge.record_audit_log") as mock_audit,
            patch("app.agents.concierge.create_notification") as mock_notif,
        ):
            summary = cleanup_expired_confirmations(fake_conn)

        self.assertEqual(1, summary["deleted_bookings_count"])
        self.assertEqual(["RSV-EXP001"], summary["deleted_booking_codes"])
        self.assertEqual(1, summary["expired_partnerships_count"])
        self.assertEqual(["PRT-EXP001"], summary["expired_partnership_codes"])
        self.assertEqual(1, summary["expired_supplier_orders_count"])
        self.assertEqual(["PO-EXP-001"], summary["expired_supplier_po_codes"])
        self.assertEqual(3, mock_audit.call_count)
        self.assertEqual(2, mock_notif.call_count)

    def test_generate_ai_supplier_email_uses_llm_and_embeds_1x24h_cta_without_slop(self) -> None:
        ai_json = json.dumps(
            {
                "subject": "Permintaan Pasokan Biji Kopi Arabika Ijen — PO-20261228-001",
                "greeting": "Selamat siang Pak Hendro Wijaya,",
                "opening": "Pemilik BRISE Coffee & Eatery Jember baru saja menyetujui pengadaan **Biji Kopi Arabika Ijen** untuk kebutuhan bulan depan.",
                "forecast_context": "Proyeksi N-HiTS 30 hari menunjukkan stok saat ini akan menipis pada 2027-01-04 sehingga pengiriman batch baru sangat kami perlukan.",
                "action_request": "Mohon konfirmasi kesediaan pengiriman dengan menekan tombol di bawah dalam waktu 1x24 jam.",
                "closing": "Terima kasih atas kerja sama Koperasi Kopi Raung Jember.",
            }
        )
        expires_at = datetime.now(timezone.utc) + timedelta(hours=24)
        with patch("app.integrations.outreach.llm_client.generate_text", return_value=ai_json):
            pack = generate_ai_supplier_email(
                order={
                    "po_code": "PO-20261228-001",
                    "total_idr": 1200000,
                    "expected_delivery_date": "2026-12-30",
                    "items": [
                        {
                            "ingredient_sku": "ING-ARB-01",
                            "ingredient_name": "Biji Kopi Arabika Ijen",
                            "quantity": 5000,
                            "unit": "gram",
                            "subtotal_idr": 1200000,
                        }
                    ],
                },
                supplier={
                    "id": 1,
                    "name": "Koperasi Kopi Raung Jember",
                    "contact_name": "Pak Hendro Wijaya",
                    "email": "kukuhadjipramuktilaksono@gmail.com",
                },
                confirm_url="http://127.0.0.1:8000/mitra/konfirmasi/tok-24h-xyz",
                expires_at=expires_at,
                stock_alert={
                    "alert_code": "ALT-TEST-1",
                    "severity": "critical",
                    "current_stock_snapshot": 1500,
                    "projected_demand_30d": 12000,
                    "projected_demand_q90": 14500,
                    "projected_stockout_date": "2027-01-04",
                },
            )

        self.assertTrue(pack["ai_generated"])
        self.assertIn("PO-20261228-001", pack["subject"])
        self.assertNotIn("—", pack["subject"])
        self.assertNotIn("**", pack["opening"])
        self.assertIn("Proyeksi N-HiTS 30 hari", pack["body_text"])
        self.assertIn("http://127.0.0.1:8000/mitra/konfirmasi/tok-24h-xyz", pack["html_body"])
        self.assertIn("Konfirmasi Permintaan Stok (1x24 Jam)", pack["html_body"])

    def test_evaluate_stock_alerts_never_auto_dispatches_regardless_of_small_nominal(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        # 1) ingredients, 2) forecast_results
        fake_cur.fetchall.side_effect = [
            [
                {
                    "id": 1,
                    "sku": "ING-MNT-12",
                    "name": "Daun Mint Segar",
                    "unit": "gram",
                    "current_stock": 100.0,
                    "reorder_point": 300.0,
                    "unit_cost_idr": 60,
                    "shelf_life_days": 4,
                    "category": "perishable",
                    "preferred_supplier_id": 2,
                    "lead_time_days": 1,
                    "supplier_name": "Susu Segar Nusantara Jember",
                    "supplier_code": "SUP-02",
                }
            ],
            [
                {
                    "target_id": 1,
                    "forecast_date": date.today() + timedelta(days=i + 1),
                    "q50": 40.0,
                    "q90": 55.0,
                    "rop_suggested": 120.0,
                    "confidence_status": "high_confidence",
                }
                for i in range(30)
            ],
        ]
        # existing_open -> None, insert stock_alert -> id=99, insert supplier_order -> id=77
        fake_cur.fetchone.side_effect = [None, {"id": 99}, {"id": 77}]
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        with (
            patch("app.agents.supply_chain.fetch_business_rules", return_value={"plafon_po_idr": 15_000_000, "default_lead_time_days": 2}),
            patch("app.agents.supply_chain.dispatch_supplier_po") as mock_dispatch,
            patch("app.agents.supply_chain.llm_client.generate_text", return_value="Agentic AI mendeteksi defisit Daun Mint Segar dan menyiapkan draf PO menunggu ACC Anda."),
            patch("app.agents.supply_chain.create_notification") as mock_notif,
            patch("app.agents.supply_chain.record_audit_log"),
        ):
            result = evaluate_stock_alerts_and_orders(fake_conn, forecast_run_id=5, triggered_by=2)

        self.assertEqual(1, result["alerts_created"])
        self.assertEqual(1, result["orders_created"])
        self.assertEqual(0, result["orders_auto_dispatched"])
        mock_dispatch.assert_not_called()
        mock_notif.assert_called_once()

    def test_compose_owner_supplier_confirmed_message_uses_ai_and_mentions_email_followup(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchone.side_effect = [
            {
                "id": 42,
                "po_code": "PO-20261228-042",
                "supplier_id": 1,
                "stock_alert_id": 11,
                "expected_delivery_date": "2026-12-30",
                "items": [{"ingredient_sku": "ING-ARB-01", "ingredient_name": "Biji Kopi Arabika Ijen", "quantity": 5000, "unit": "gram"}],
            },
            {
                "id": 1,
                "name": "Koperasi Kopi Raung Jember",
                "email": "kukuhadjipramuktilaksono@gmail.com",
            },
        ]
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        ai_owner_text = (
            "Koperasi Kopi Raung Jember sudah ACC untuk memproses permintaan stok PO-20261228-042. "
            "Kami akan menghubungi mereka kembali lewat email apabila diperlukan koordinasi tambahan."
        )
        with (
            patch("app.agents.supply_chain.llm_client.generate_text", return_value=ai_owner_text),
            patch("app.agents.supply_chain.record_audit_log"),
        ):
            res = compose_owner_supplier_confirmed_message(fake_conn, order_id=42)

        self.assertTrue(res["ai_generated"])
        self.assertIn("Koperasi Kopi Raung Jember", res["message"])
        self.assertIn("email", res["message"].lower())
        self.assertIn("PO-20261228-042", res["title"])

    def test_smtp_outreach_delivers_wire_email_for_booking_partnership_and_ai_supplier_po(self) -> None:
        server = _FakeMiniSmtpServer()
        try:
            test_settings = Settings(
                _env_file=None,
                smtp_host="127.0.0.1",
                smtp_port=server.port,
                smtp_username="briseagent@gmail.com",
                smtp_password="test-app-password",
                smtp_use_tls=False,
                mail_from_address="briseagent@gmail.com",
                mail_from_name="BRISE Agentic AI",
            )
            fake_cur = MagicMock()
            fake_cur.__enter__.return_value = fake_cur
            fake_conn = MagicMock()
            fake_conn.cursor.return_value = fake_cur
            ai_json = json.dumps(
                {
                    "subject": "Pengadaan Stok Kopi PO-20261228-WIRE",
                    "greeting": "Halo Pak Hendro,",
                    "opening": "Pemilik BRISE baru menyetujui permintaan pasokan kopi bulan depan.",
                    "forecast_context": "N-HiTS memprediksi stok menipis awal bulan sehingga perlu pengiriman cepat.",
                    "action_request": "Silakan tekan tombol konfirmasi 1x24 jam pada email ini.",
                    "closing": "Terima kasih, BRISE Agentic AI.",
                }
            )
            with (
                patch("app.integrations.outreach.get_settings", return_value=test_settings),
                patch("app.integrations.outreach.llm_client.generate_text", return_value=ai_json),
            ):
                st1, _ = send_smtp_email(
                    "kukuhadji398@gmail.com",
                    "Konfirmasi Reservasi RSV-TEST01",
                    "Klik tautan konfirmasi dalam 10 menit.",
                )
                st2, _ = send_partnership_approval_email(
                    to_email="kukuh.23103@mhs.unesa.ac.id",
                    inquiry={
                        "inquiry_code": "PRT-202612-TEST",
                        "organization_name": "UNESA",
                        "contact_name": "Kukuh",
                        "event_title": "Workshop Kopi",
                        "requested_date": "2027-01-05",
                        "guests_estimate": 20,
                    },
                    confirm_url="http://127.0.0.1:8000/kerjasama/konfirmasi/tok123",
                    expires_at=datetime.now(timezone.utc) + timedelta(hours=48),
                    locked_table="MC-02 · Meeting Corner VIP",
                    schedule_label="2027-01-05 18:00-21:00 WIB",
                    booking_code="RSV-PRT01",
                )
                po_dispatch = dispatch_supplier_messages(
                    fake_conn,
                    order={
                        "id": 99,
                        "po_code": "PO-20261228-WIRE",
                        "total_idr": 950000,
                        "expected_delivery_date": "2026-12-30",
                        "items": [{"ingredient_sku": "ING-ARB-01", "ingredient_name": "Biji Kopi Arabika Ijen", "quantity": 4000, "unit": "gram", "subtotal_idr": 950000}],
                    },
                    supplier={
                        "id": 1,
                        "name": "Koperasi Kopi Raung Jember",
                        "contact_name": "Pak Hendro Wijaya",
                        "email": "kukuhadjipramuktilaksono@gmail.com",
                    },
                    confirm_url="http://127.0.0.1:8000/mitra/konfirmasi/tok-sup-wire",
                    pdf_relative_path="po-documents/PO-20261228-WIRE.pdf",
                    expires_at=datetime.now(timezone.utc) + timedelta(hours=24),
                )
        finally:
            server.close()

        self.assertEqual("sent", st1)
        self.assertEqual("sent", st2)
        self.assertTrue(po_dispatch["email_sent"])
        self.assertTrue(po_dispatch["ai_generated"])
        self.assertEqual(3, len(server.received_messages))
        self.assertIn("<kukuhadjipramuktilaksono@gmail.com>", server.received_messages[2]["rcpt_to"])
        self.assertIn("PO-20261228-WIRE", server.received_messages[2]["body"])


if __name__ == "__main__":
    unittest.main()
