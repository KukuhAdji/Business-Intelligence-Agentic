from __future__ import annotations

import sys
import tempfile
import unittest
from pathlib import Path
from unittest.mock import MagicMock, patch

from fastapi import HTTPException

API_DIR = Path(__file__).resolve().parent.parent
if str(API_DIR) not in sys.path:
    sys.path.insert(0, str(API_DIR))

from app.agents import executive, manager_assistant, shared_tools, supply_chain  # noqa: E402
from app.config import Settings  # noqa: E402
from app.integrations.pdf_po import generate_po_pdf  # noqa: E402
from app.main import verify_service_token  # noqa: E402


class TestAuditRegressions(unittest.TestCase):
    def test_parse_iso_date_rejects_malformed_dates(self) -> None:
        self.assertEqual("2026-12-29", shared_tools.parse_iso_date("2026-12-29"))
        self.assertIsNone(shared_tools.parse_iso_date("2026-99-99"))
        self.assertIsNone(shared_tools.parse_iso_date("invalid-date"))
        self.assertIsNone(shared_tools.parse_iso_date(""))

    def test_stock_movements_tool_uses_real_postgres_columns(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchall.return_value = [
            {
                "id": 1,
                "sku": "ING-01",
                "ingredient_name": "Susu",
                "unit": "ml",
                "movement_type": "waste",
                "quantity_delta": -50.0,
                "stock_after": 950.0,
                "notes": "Tumpah",
                "occurred_at": "2026-12-29 10:00:00",
            }
        ]
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        res = shared_tools.tool_get_stock_movements(fake_conn, {"limit": 5})
        executed_sql = fake_cur.execute.call_args[0][0]

        self.assertIn("sm.quantity_delta", executed_sql)
        self.assertIn("sm.stock_after", executed_sql)
        self.assertIn("sm.notes", executed_sql)
        self.assertNotIn("sm.quantity,", executed_sql)
        self.assertNotIn("sm.reason", executed_sql)
        self.assertEqual(-50.0, res["movements"][0]["quantity_delta"])
        self.assertEqual(950.0, res["movements"][0]["stock_after"])

    def test_manager_suppliers_tool_uses_whatsapp_number_column(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchall.side_effect = [
            [
                {
                    "code": "SUP-1",
                    "name": "Kopi & Susu",
                    "contact_name": "Budi",
                    "email": "budi@test.id",
                    "whatsapp": "628123",
                    "lead_time_days": 2,
                    "rating": 4.8,
                    "is_active": True,
                }
            ],
            [],
        ]
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        res = manager_assistant._tool_list_suppliers_and_orders(fake_conn, {})
        first_sql = fake_cur.execute.call_args_list[0][0][0]
        self.assertIn("whatsapp_number", first_sql)
        self.assertEqual("628123", res["suppliers"][0]["whatsapp"])

    def test_nhits_ingredient_forecast_anchors_to_run_start_date(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchone.return_value = {
            "id": 7,
            "run_code": "RUN-7",
            "horizon_days": 30,
            "model_used": "N-HiTS",
            "wape": 0.05,
            "mae": 10000,
            "mape": 0.05,
            "confidence_status": "high_confidence",
            "run_at": "2026-12-29",
        }
        fake_cur.fetchall.return_value = []
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        shared_tools.tool_get_nhits_forecast(fake_conn, {"target": "ingredient", "horizon_days": 14})
        ing_sql = fake_cur.execute.call_args_list[1][0][0]
        self.assertIn("MIN(forecast_date)", ing_sql)
        self.assertNotIn("CURRENT_DATE", ing_sql)

    def test_generate_po_pdf_escapes_xml_characters_safely(self) -> None:
        with tempfile.TemporaryDirectory() as tmpdir:
            mock_settings = Settings(_env_file=None, po_storage_dir=tmpdir)
            with patch("app.integrations.pdf_po.get_settings", return_value=mock_settings):
                rel_path = generate_po_pdf(
                    order={
                        "po_code": "PO-XML-01",
                        "status": "sent_by_ai",
                        "expected_delivery_date": "2026-12-31",
                        "total_idr": 150000,
                        "notes": "Kirim <pagi> & cek suhu < 4C!",
                        "items": [
                            {
                                "ingredient_sku": "ING-01",
                                "ingredient_name": "Kopi & Susu <Segar>",
                                "quantity": 10,
                                "unit": "kg",
                                "unit_cost_idr": 15000,
                                "subtotal_idr": 150000,
                            }
                        ],
                    },
                    supplier={
                        "name": "CV Kopi & Susu <Jember>",
                        "contact_name": "Pak R&D",
                        "whatsapp_number": "628123",
                        "email": "test@example.com",
                    },
                )
            self.assertEqual("po-documents/PO-XML-01.pdf", rel_path)
            self.assertTrue((Path(tmpdir) / "PO-XML-01.pdf").exists())

    def test_verify_service_token_fails_closed_when_unconfigured_or_invalid(self) -> None:
        with patch("app.main.get_settings", return_value=Settings(_env_file=None, ai_service_token="")):
            with self.assertRaises(HTTPException) as ctx:
                verify_service_token("Bearer anything")
            self.assertEqual(503, ctx.exception.status_code)

        with patch("app.main.get_settings", return_value=Settings(_env_file=None, ai_service_token="secret-123")):
            with self.assertRaises(HTTPException) as ctx401:
                verify_service_token(None)
            self.assertEqual(401, ctx401.exception.status_code)

            with self.assertRaises(HTTPException) as ctx403:
                verify_service_token("Bearer wrong")
            self.assertEqual(403, ctx403.exception.status_code)

            # Valid token succeeds
            verify_service_token("Bearer secret-123")

    def test_dispatch_supplier_po_blocks_delivered_orders(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchone.return_value = {
            "id": 11,
            "po_code": "PO-DONE-11",
            "status": "delivered",
            "total_idr": 100000,
            "supplier_id": 1,
        }
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        with patch("app.agents.supply_chain.fetch_business_rules", return_value={"plafon_po_idr": 15_000_000}):
            with self.assertRaises(ValueError):
                supply_chain.dispatch_supplier_po(fake_conn, order_id=11, owner_id=1)

    def test_switch_fallback_supplier_blocks_delivered_and_clears_token(self) -> None:
        fake_cur = MagicMock()
        fake_cur.__enter__.return_value = fake_cur
        fake_cur.fetchone.return_value = {
            "id": 5,
            "po_code": "PO-DEL-5",
            "status": "delivered",
            "supplier_id": 1,
        }
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cur

        res = executive._tool_switch_fallback_supplier(fake_conn, po_code="PO-DEL-5", owner_id=1)
        self.assertFalse(res["switched"])


if __name__ == "__main__":
    unittest.main()
