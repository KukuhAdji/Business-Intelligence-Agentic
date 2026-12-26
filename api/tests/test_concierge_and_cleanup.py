from __future__ import annotations

import socket
import sys
import threading
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from typing import Any
from unittest.mock import MagicMock, patch

API_DIR = Path(__file__).resolve().parent.parent
if str(API_DIR) not in sys.path:
    sys.path.insert(0, str(API_DIR))

from app.agents.concierge import _clean_concierge_plain_text, cleanup_expired_confirmations  # noqa: E402
from app.config import Settings  # noqa: E402
from app.integrations.outreach import send_partnership_approval_email, send_smtp_email  # noqa: E402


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

    def test_cleanup_expired_confirmations_deletes_bookings_and_expires_partnerships(self) -> None:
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
        self.assertEqual(2, mock_audit.call_count)
        self.assertEqual(1, mock_notif.call_count)

    def test_smtp_outreach_delivers_wire_email_for_booking_and_partnership(self) -> None:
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
            with patch("app.integrations.outreach.get_settings", return_value=test_settings):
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
        finally:
            server.close()

        self.assertEqual("sent", st1)
        self.assertEqual("sent", st2)
        self.assertEqual(2, len(server.received_messages))
        self.assertIn("briseagent@gmail.com", server.received_messages[0]["mail_from"])
        self.assertIn("<kukuhadji398@gmail.com>", server.received_messages[0]["rcpt_to"])
        self.assertIn("<kukuh.23103@mhs.unesa.ac.id>", server.received_messages[1]["rcpt_to"])
        self.assertIn("PRT-202612-TEST", server.received_messages[1]["body"])
        self.assertIn("2x24", server.received_messages[1]["body"])


if __name__ == "__main__":
    unittest.main()
