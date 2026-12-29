from __future__ import annotations

import os
import sys
import unittest
from pathlib import Path
from typing import Any
from unittest.mock import MagicMock, patch

API_DIR = Path(__file__).resolve().parent.parent
if str(API_DIR) not in sys.path:
    sys.path.insert(0, str(API_DIR))

from app.agents import executive, nvidia_agent_runtime  # noqa: E402
from app.config import Settings, get_settings  # noqa: E402


def _make_settings(**overrides: Any) -> Settings:
    defaults: dict[str, Any] = {
        "database_url": "",
        "ai_service_token": "test-token",
        "nvidia_base_url": "https://integrate.api.nvidia.com/v1",
        "nvidia_api_key": "nvapi-test-dummy-key",
        "nvidia_model": "nvidia/nemotron-3.5-super-vl-120b-a12b",
        "nvidia_fallback_models": "nvidia/nemotron-3.5-lightning-30b-a3b",
        "nvidia_temperature": 1.0,
        "nvidia_top_p": 0.95,
        "nvidia_max_tokens": 4096,
        "nvidia_context_window": 262144,
        "nvidia_compact_threshold_pct": 78,
        "nvidia_enable_thinking": True,
        "nvidia_timeout": 90,
        "gemini_api_key": "",
        "fallback_llm_base_url": "",
        "fallback_llm_api_key": "",
    }
    defaults.update(overrides)
    return Settings(_env_file=None, **defaults)


class TestExecutiveNvidiaAgent(unittest.TestCase):
    def setUp(self) -> None:
        nvidia_agent_runtime.clear_compaction_cache()
        get_settings.cache_clear()

    def tearDown(self) -> None:
        nvidia_agent_runtime.clear_compaction_cache()
        get_settings.cache_clear()

    def test_executes_openai_compatible_nvidia_tool_calling_loop_and_generates_title(self) -> None:
        test_settings = _make_settings(nvidia_model="nvidia/nemotron-3-ultra-550b-a55b")
        call_count = 0

        def fake_nvidia_call(messages: list[dict[str, Any]], **kwargs: Any) -> tuple[int, dict[str, Any] | None, str]:
            nonlocal call_count
            first_sys = str((messages[0] or {}).get("content") or "")

            if "Buat judul riwayat chat" in first_sys:
                return 200, {
                    "choices": [{"message": {"role": "assistant", "content": "Ringkasan Bisnis BRISE"}}],
                }, ""

            call_count += 1
            if call_count == 1:
                self.assertEqual("nvidia/nemotron-3-ultra-550b-a55b", kwargs.get("model"))
                self.assertTrue(kwargs.get("tools"))
                return 200, {
                    "choices": [
                        {
                            "message": {
                                "role": "assistant",
                                "content": None,
                                "reasoning_content": "Perlu membaca ringkasan bisnis dan aturan terlebih dahulu.",
                                "tool_calls": [
                                    {
                                        "id": "call_summary_1",
                                        "type": "function",
                                        "function": {
                                            "name": "get_business_summary",
                                            "arguments": "{}",
                                        },
                                    }
                                ],
                            }
                        }
                    ],
                    "usage": {"prompt_tokens": 500, "completion_tokens": 40, "total_tokens": 540},
                }, ""

            return 200, {
                "choices": [
                    {
                        "message": {
                            "role": "assistant",
                            "content": "Ringkasan bisnis berhasil dibaca dari database BRISE 🚀.",
                        }
                    }
                ],
                "usage": {"prompt_tokens": 650, "completion_tokens": 35, "total_tokens": 685},
            }, ""

        fake_conn = MagicMock()
        fake_summary = {
            "revenue_14d_idr": 12_500_000,
            "revenue_30d_idr": 28_439_000,
            "projected_revenue_30d_idr": 31_000_000,
            "transactions_14d": 420,
            "low_stock_ingredients_count": 2,
            "active_stock_alerts": 2,
            "draft_supplier_orders": 1,
            "pending_partnerships": 1,
            "pending_proposals": 1,
        }

        with (
            patch("app.llm.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.llm_client.chat_completions_nvidia", side_effect=fake_nvidia_call),
            patch("app.agents.executive._tool_get_business_summary", return_value=fake_summary),
        ):
            result = executive.execute_owner_command(
                fake_conn,
                owner_id=1,
                command="Tampilkan ringkasan kondisi bisnis saat ini",
                context={"thread_id": "thr-test-1", "generate_title": True, "history": []},
            )

        self.assertEqual("completed", result["status"])
        self.assertEqual("business_intelligence_summary", result["intent"])
        self.assertEqual("Ringkasan Bisnis BRISE", result["thread_title"])
        self.assertEqual(2, call_count)
        self.assertIn("[Mata] get_business_summary()", result["tool_steps"])
        self.assertIn("Ringkasan bisnis berhasil dibaca", result["reply_text"])
        self.assertNotIn("🚀", result["reply_text"])
        self.assertEqual(685, result["execution_result"]["context_stats"]["total_tokens"])

    def test_auto_compacts_long_history_when_exceeding_context_quota(self) -> None:
        test_settings = _make_settings(
            nvidia_context_window=4096,
            nvidia_max_tokens=1024,
            nvidia_compact_threshold_pct=60,
        )
        seen_checkpoint = False

        def fake_nvidia_call(messages: list[dict[str, Any]], **kwargs: Any) -> tuple[int, dict[str, Any] | None, str]:
            nonlocal seen_checkpoint
            first_sys = str((messages[0] or {}).get("content") or "")

            if "Kompres riwayat percakapan bisnis" in first_sys:
                return 200, {
                    "choices": [
                        {
                            "message": {
                                "role": "assistant",
                                "content": "- Proposal PRP-9YGL5E disiapkan dengan margin 55,01% dan harga Rp 39.000.",
                            }
                        }
                    ]
                }, ""

            for m in messages:
                if isinstance(m.get("content"), str) and "[MEMORI PERCAKAPAN TERKOMPRESI" in m["content"]:
                    seen_checkpoint = True

            return 200, {
                "choices": [
                    {
                        "message": {
                            "role": "assistant",
                            "content": "Proposal PRP-9YGL5E tetap tercatat dengan margin 55,01%.",
                        }
                    }
                ],
                "usage": {"prompt_tokens": 950, "completion_tokens": 30, "total_tokens": 980},
            }, ""

        long_chunk = "Analisis penjualan historis dan stok bahan baku BRISE Jember Rp 28.439.000. " * 80
        history = [
            {"role": "user", "content": f"Sesi 1: {long_chunk}"},
            {"role": "assistant", "content": f"Hasil 1 PRP-9YGL5E margin 55,01%: {long_chunk}"},
            {"role": "user", "content": f"Sesi 2: {long_chunk}"},
            {"role": "assistant", "content": f"Hasil 2: {long_chunk}"},
            {"role": "user", "content": "Sesi 3 singkat"},
            {"role": "assistant", "content": "Hasil 3 singkat"},
            {"role": "user", "content": "Sesi 4 singkat"},
            {"role": "assistant", "content": "Hasil 4 singkat"},
        ]

        fake_conn = MagicMock()
        with (
            patch("app.llm.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.llm_client.chat_completions_nvidia", side_effect=fake_nvidia_call),
        ):
            result = executive.execute_owner_command(
                fake_conn,
                owner_id=1,
                command="Berapa margin PRP-9YGL5E tadi?",
                context={"thread_id": "thr-compact-test", "history": history},
            )

        self.assertTrue(seen_checkpoint)
        self.assertEqual("completed", result["status"])
        self.assertTrue(result["execution_result"]["context_stats"]["compacted"])
        self.assertEqual(4096, result["execution_result"]["context_stats"]["context_window"])
        self.assertIn("55,01%", result["reply_text"])

    def test_layer_3_emergency_overflow_recovery_and_clarification_widget(self) -> None:
        test_settings = _make_settings()
        attempts = 0

        def fake_nvidia_call(messages: list[dict[str, Any]], **kwargs: Any) -> tuple[int, dict[str, Any] | None, str]:
            nonlocal attempts
            attempts += 1
            if attempts == 1:
                return 400, None, "maximum context length exceeded: too many tokens"
            if attempts == 2:
                return 200, {
                    "choices": [
                        {
                            "message": {
                                "role": "assistant",
                                "content": None,
                                "tool_calls": [
                                    {
                                        "id": "call_clarify_1",
                                        "type": "function",
                                        "function": {
                                            "name": "ask_owner_clarification",
                                            "arguments": (
                                                '{"question":"PO mana yang ingin dikirim?","options":['
                                                '{"label":"Kirim semua draf PO","command":"Kirim semua draf PO","recommended":true},'
                                                '{"label":"Kirim PO susu saja","command":"Kirim PO susu saja"}'
                                                "]}"
                                            ),
                                        },
                                    }
                                ],
                            }
                        }
                    ]
                }, ""
            return 200, {
                "choices": [{"message": {"role": "assistant", "content": "Mohon pilih opsi eksekusi PO di bawah ini."}}]
            }, ""

        fake_conn = MagicMock()
        with (
            patch("app.llm.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.llm_client.chat_completions_nvidia", side_effect=fake_nvidia_call),
        ):
            result = executive.execute_owner_command(
                fake_conn,
                owner_id=1,
                command="Kirim PO sekarang",
                context={"thread_id": "thr-overflow-test", "history": []},
            )

        self.assertEqual("needs_clarification", result["status"])
        self.assertEqual("needs_clarification", result["intent"])
        self.assertTrue(result["execution_result"]["context_stats"]["compacted"])
        self.assertEqual("PO mana yang ingin dikirim?", result["execution_result"]["clarification"]["question"])
        self.assertEqual(2, len(result["execution_result"]["clarification"]["options"]))

    def test_deterministic_fallback_when_nvidia_api_key_empty(self) -> None:
        test_settings = _make_settings(nvidia_api_key="")
        fake_conn = MagicMock()
        fake_summary = {
            "revenue_14d_idr": 10_000_000,
            "revenue_30d_idr": 25_000_000,
            "projected_revenue_30d_idr": 27_500_000,
            "transactions_14d": 300,
            "low_stock_ingredients_count": 1,
            "active_stock_alerts": 1,
            "draft_supplier_orders": 2,
            "pending_partnerships": 1,
            "pending_proposals": 0,
        }

        with (
            patch("app.llm.get_settings", return_value=test_settings),
            patch("app.agents.nvidia_agent_runtime.get_settings", return_value=test_settings),
            patch("app.agents.executive._tool_get_business_summary", return_value=fake_summary),
            patch("app.agents.executive.record_audit_log"),
        ):
            result = executive.execute_owner_command(
                fake_conn,
                owner_id=1,
                command="Bagaimana kondisi operasional saat ini?",
                context={"generate_title": True},
            )

        self.assertEqual("completed", result["status"])
        self.assertEqual("business_intelligence_summary", result["intent"])
        self.assertIn("Rp 25.000.000", result["reply_text"])
        self.assertEqual("Bagaimana kondisi operasional saat ini?", result["thread_title"])

    def test_owner_tool_schemas_include_complete_read_coverage(self) -> None:
        names = {t["function"]["name"] for t in executive._executive_tool_schemas()}
        expected_read_tools = {
            "get_business_summary",
            "get_sales_report",
            "get_nhits_forecast",
            "check_inventory_and_alerts",
            "get_stock_movements",
            "list_supplier_orders",
            "list_pending_partnerships",
            "list_action_proposals",
            "get_audit_logs",
            "list_active_menus",
            "get_business_rules",
            "check_table_availability",
        }
        missing = expected_read_tools - names
        self.assertEqual(missing, set(), f"Missing owner read tools: {missing}")

    def test_dispatch_supplier_orders_sanitizes_unexpected_errors(self) -> None:
        fake_conn = MagicMock()
        fake_cursor = MagicMock()
        fake_cursor.fetchall.return_value = [{"id": 99, "po_code": "PO-ERR-01", "total_idr": 500000}]
        fake_conn.cursor.return_value.__enter__.return_value = fake_cursor

        with patch(
            "app.agents.executive.dispatch_supplier_po",
            side_effect=RuntimeError("SECRET SQL ERROR: relation missing"),
        ):
            res = executive._tool_dispatch_draft_supplier_orders(
                fake_conn, order_ids=[99], owner_id=1
            )

        self.assertEqual(0, res["dispatched_count"])
        self.assertEqual(1, len(res["blocked"]))
        self.assertNotIn("SQL", res["blocked"][0]["reason"])
        self.assertNotIn("SECRET", res["blocked"][0]["reason"])


if __name__ == "__main__":
    unittest.main()
