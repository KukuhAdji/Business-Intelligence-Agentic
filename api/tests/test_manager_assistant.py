from __future__ import annotations

import sys
import unittest
from pathlib import Path
from unittest.mock import MagicMock, patch

API_DIR = Path(__file__).resolve().parent.parent
if str(API_DIR) not in sys.path:
    sys.path.insert(0, str(API_DIR))

from app.agents.manager_assistant import (  # noqa: E402
    MANAGER_ALLOWED_READ_TOOLS,
    _manager_tool_schemas,
    execute_manager_chat,
)


FORBIDDEN_OWNER_OR_WRITE_TOOLS = {
    "dispatch_draft_supplier_orders",
    "switch_fallback_supplier",
    "approve_partnership_and_lock_room",
    "create_promo_proposal",
    "decide_promo_proposal",
    "publish_menu_bundling_promo",
    "update_business_guardrail",
    "trigger_supply_chain_scan",
    "list_pending_partnerships",
    "get_business_rules",
}


class TestManagerAssistantIsolation(unittest.TestCase):
    def test_allowed_tools_strictly_exclude_owner_and_write_tools(self) -> None:
        overlap = MANAGER_ALLOWED_READ_TOOLS.intersection(FORBIDDEN_OWNER_OR_WRITE_TOOLS)
        self.assertEqual(overlap, set(), f"Forbidden tools leaked into manager allowlist: {overlap}")

    def test_tool_schemas_only_expose_allowed_read_and_ui_helpers(self) -> None:
        schema_names = {t["function"]["name"] for t in _manager_tool_schemas()}
        allowed_with_helpers = set(MANAGER_ALLOWED_READ_TOOLS) | {
            "ask_manager_clarification",
            "recommend_manager_followups",
        }
        self.assertEqual(schema_names, allowed_with_helpers)
        self.assertEqual(schema_names.intersection(FORBIDDEN_OWNER_OR_WRITE_TOOLS), set())

    def test_runtime_guard_blocks_forbidden_tool_call(self) -> None:
        mock_conn = MagicMock()

        def fake_loop(**kwargs):
            handler = kwargs["tool_handler"]
            blocked_res = handler("dispatch_draft_supplier_orders", {})
            self.assertTrue(blocked_res.get("blocked"))
            return {
                "ai_connected": True,
                "content": "Aksi ditolak.",
                "reasoning": "",
                "tool_steps": ["[Blokir] dispatch_draft_supplier_orders"],
                "active_model": "mock-model",
                "context_stats": {},
            }

        with (
            patch("app.agents.manager_assistant.llm_client.has_nvidia", return_value=True),
            patch("app.agents.manager_assistant.run_nvidia_agentic_loop", side_effect=fake_loop),
            patch("app.agents.manager_assistant.record_audit_log"),
        ):
            res = execute_manager_chat(
                mock_conn,
                manager_id=7,
                message="Kirim semua draf PO sekarang",
                context={"thread_id": "mgr-test123"},
            )
            self.assertEqual(res["status"], "completed")
            self.assertEqual(res["execution_result"]["role_scope"], "manager_read_only")

    def test_fallback_blocks_owner_only_keywords(self) -> None:
        mock_conn = MagicMock()
        with patch("app.agents.manager_assistant.llm_client.has_nvidia", return_value=False):
            for prompt in (
                "Tampilkan audit log permanen",
                "Berapa proposal investor terbaru?",
                "Ubah guardrail plafon PO",
                "Kirim PO sekarang",
            ):
                res = execute_manager_chat(mock_conn, manager_id=7, message=prompt, context={})
                self.assertEqual(res["intent"], "access_restricted", f"Failed to block: {prompt}")


if __name__ == "__main__":
    unittest.main()
