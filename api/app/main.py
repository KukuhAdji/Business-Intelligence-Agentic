from __future__ import annotations

import asyncio
from contextlib import asynccontextmanager
from datetime import datetime, timezone
import hashlib
import logging
import secrets
from typing import Any, AsyncIterator
from urllib.parse import urlparse

from fastapi import Depends, FastAPI, Header, HTTPException
from fastapi.middleware.cors import CORSMiddleware

from app.agents.concierge import (
    cleanup_expired_confirmations,
    evaluate_partnership_proposal,
    handle_booking_chat_turn,
    handle_partnership_chat_turn,
    recommend_menu_by_preference,
)
from app.agents.executive import execute_owner_command
from app.agents.manager_assistant import execute_manager_chat
from app.agents.supply_chain import (
    compose_owner_supplier_confirmed_message,
    dispatch_supplier_po,
    evaluate_stock_alerts_and_orders,
    run_nhits_forecast_30d,
)
from app.config import get_settings
from app.db import check_db_health, create_notification, get_db, record_audit_log
from app.forecasting.nhits_model import get_nhits_artifact_status
from app.llm import llm_client
from app.schemas import (
    BookingChatRequest,
    DispatchPoRequest,
    EvaluateAlertsRequest,
    ManagerChatRequest,
    MenuRecommendRequest,
    OwnerCommandRequest,
    PartnershipChatRequest,
    PartnershipEvaluateRequest,
    ProposalResumeRequest,
    RunNhitsForecastRequest,
    SupplierConfirmedNotifyRequest,
    SupplierWebhookRequest,
)

logger = logging.getLogger(__name__)


async def _periodic_confirmation_cleanup() -> None:
    """Autonomous background loop deleting unconfirmed bookings (>10m) and expiring partnerships (>48h)."""
    while True:
        try:
            def _run_cleanup() -> dict[str, Any]:
                with get_db() as conn:
                    return cleanup_expired_confirmations(conn)

            summary = await asyncio.to_thread(_run_cleanup)
            if (
                summary.get("deleted_bookings_count")
                or summary.get("expired_partnerships_count")
                or summary.get("expired_supplier_orders_count")
            ):
                logger.info("Agentic cleanup completed: %s", summary)
        except asyncio.CancelledError:
            raise
        except Exception as exc:
            logger.warning("Agentic periodic cleanup skipped: %s", exc)
        await asyncio.sleep(30)


@asynccontextmanager
async def _lifespan(_app: FastAPI) -> AsyncIterator[None]:
    cleanup_task = asyncio.create_task(_periodic_confirmation_cleanup())
    try:
        yield
    finally:
        cleanup_task.cancel()
        try:
            await cleanup_task
        except asyncio.CancelledError:
            pass


app = FastAPI(
    title="BRISE-Agent BI FastAPI Service",
    version="2.1.0",
    description="Layanan Agentic AI dan Deep Learning N-HiTS 30 Hari untuk BRISE Coffee & Eatery Jember.",
    lifespan=_lifespan,
)

def _allowed_cors_origins() -> list[str]:
    origins = {"http://127.0.0.1:8000", "http://localhost:8000"}
    raw_web = (get_settings().web_app_url or "").strip().rstrip("/")
    if raw_web:
        parsed = urlparse(raw_web)
        if parsed.scheme in ("http", "https") and parsed.netloc:
            origins.add(f"{parsed.scheme}://{parsed.netloc}")
    return sorted(origins)


app.add_middleware(
    CORSMiddleware,
    allow_origins=_allowed_cors_origins(),
    allow_methods=["GET", "POST", "OPTIONS"],
    allow_headers=["Authorization", "Content-Type", "Accept", "X-Webhook-Secret"],
)


def verify_service_token(authorization: str | None = Header(default=None)) -> None:
    expected = (get_settings().ai_service_token or "").strip()
    if not expected:
        raise HTTPException(status_code=503, detail="AI_SERVICE_TOKEN_NOT_CONFIGURED")
    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(status_code=401, detail="UNAUTHORIZED_SERVICE_TOKEN")
    provided = authorization.removeprefix("Bearer ").strip()
    if not secrets.compare_digest(provided, expected):
        raise HTTPException(status_code=403, detail="UNAUTHORIZED_SERVICE_TOKEN")


@app.get("/api/v1/health")
def health_check() -> dict[str, Any]:
    db_ok, db_msg = check_db_health()
    artifact_info = get_nhits_artifact_status(get_settings().resolved_model_dir())
    artifact_loaded = bool(artifact_info.get("loaded", False))
    healthy = db_ok and artifact_loaded

    if healthy:
        msg = (
            f"Layanan AI FastAPI aktif dengan model terlatih {artifact_info['model_label']} "
            f"(WAPE CV {artifact_info.get('benchmark_wape_14d_pct', '-')}%), terhubung ke Supabase PostgreSQL."
        )
    elif db_ok:
        msg = "FastAPI & Supabase aktif, namun artefak model N-HiTS belum termuat (mode fallback)."
    else:
        msg = "FastAPI aktif namun koneksi database Supabase terganggu."

    return {
        "status": "healthy" if healthy else "degraded",
        "service": "brise-agent-bi-fastapi",
        "database_connected": db_ok,
        "database_info": "PostgreSQL connected" if db_ok else "Database unavailable",
        "nhits_artifact_loaded": artifact_loaded,
        "nhits_model": artifact_info["model_label"],
        "nhits_artifact_info": artifact_info,
        "llm_provider": llm_client.provider_label(),
        "message": msg,
    }


@app.post("/api/v1/concierge/menu-recommend", dependencies=[Depends(verify_service_token)])
def concierge_menu_recommend(payload: MenuRecommendRequest) -> dict[str, Any]:
    with get_db() as conn:
        return recommend_menu_by_preference(
            conn,
            session_id=payload.session_id,
            prompt=payload.prompt,
            context=payload.context,
        )


@app.post("/api/v1/concierge/booking-chat", dependencies=[Depends(verify_service_token)])
def concierge_booking_chat(payload: BookingChatRequest) -> dict[str, Any]:
    with get_db() as conn:
        return handle_booking_chat_turn(
            conn,
            session_id=payload.session_id,
            message=payload.message,
            context=payload.context,
        )


@app.post("/api/v1/concierge/partnership-chat", dependencies=[Depends(verify_service_token)])
def concierge_partnership_chat(payload: PartnershipChatRequest) -> dict[str, Any]:
    with get_db() as conn:
        return handle_partnership_chat_turn(
            conn,
            session_id=payload.session_id,
            message=payload.message,
            context=payload.context,
        )


@app.post("/api/v1/concierge/partnership", dependencies=[Depends(verify_service_token)])
def concierge_partnership_evaluate(payload: PartnershipEvaluateRequest) -> dict[str, Any]:
    with get_db() as conn:
        return evaluate_partnership_proposal(
            conn,
            inquiry_id=payload.inquiry_id,
            inquiry=payload.inquiry,
        )


@app.post("/api/v1/concierge/cleanup-expired", dependencies=[Depends(verify_service_token)])
def concierge_cleanup_expired() -> dict[str, Any]:
    with get_db() as conn:
        return cleanup_expired_confirmations(conn)


@app.post("/api/v1/forecasts/run-nhits", dependencies=[Depends(verify_service_token)])
def forecasts_run_nhits(payload: RunNhitsForecastRequest) -> dict[str, Any]:
    with get_db() as conn:
        return run_nhits_forecast_30d(
            conn,
            horizon_days=payload.horizon_days,
            ingredient_ids=payload.ingredient_ids,
            triggered_by=payload.triggered_by,
        )


@app.post("/api/v1/supply-chain/evaluate-alerts", dependencies=[Depends(verify_service_token)])
def supply_chain_evaluate_alerts(payload: EvaluateAlertsRequest) -> dict[str, Any]:
    with get_db() as conn:
        return evaluate_stock_alerts_and_orders(
            conn,
            forecast_run_id=payload.forecast_run_id,
            triggered_by=payload.triggered_by,
        )


@app.post("/api/v1/supply-chain/dispatch-po/{order_id}", dependencies=[Depends(verify_service_token)])
def supply_chain_dispatch_po(order_id: int, payload: DispatchPoRequest) -> dict[str, Any]:
    with get_db() as conn:
        try:
            return dispatch_supplier_po(
                conn,
                order_id=order_id,
                owner_id=payload.owner_id,
                note=payload.note,
            )
        except ValueError as exc:
            raise HTTPException(status_code=422, detail=str(exc)) from exc


@app.post("/api/v1/supply-chain/supplier-confirmed", dependencies=[Depends(verify_service_token)])
def supply_chain_supplier_confirmed(payload: SupplierConfirmedNotifyRequest) -> dict[str, Any]:
    with get_db() as conn:
        try:
            return compose_owner_supplier_confirmed_message(
                conn,
                order_id=payload.order_id,
                supplier_note=payload.supplier_note,
                context_override=payload.model_dump(exclude_none=True),
            )
        except ValueError as exc:
            raise HTTPException(status_code=404, detail=str(exc)) from exc


@app.post("/api/v1/owner/command", dependencies=[Depends(verify_service_token)])
def owner_command(payload: OwnerCommandRequest) -> dict[str, Any]:
    with get_db() as conn:
        return execute_owner_command(
            conn,
            owner_id=payload.owner_id,
            command=payload.command,
            context=payload.context,
        )


@app.post("/api/v1/manager/chat", dependencies=[Depends(verify_service_token)])
def manager_chat(payload: ManagerChatRequest) -> dict[str, Any]:
    with get_db() as conn:
        return execute_manager_chat(
            conn,
            manager_id=payload.manager_id,
            message=payload.message,
            context=payload.context,
        )


@app.post("/api/v1/proposals/resume", dependencies=[Depends(verify_service_token)])
def proposals_resume(payload: ProposalResumeRequest) -> dict[str, Any]:
    with get_db() as conn:
        record_audit_log(
            conn,
            tool_name="proposal_resume_sync",
            actor_type="agent",
            actor_id=payload.decided_by_user_id,
            tier=2,
            input_summary={"ai_proposal_ref": payload.ai_proposal_ref, "decision": payload.decision},
            output_summary={"resumed_status": "executed"},
            status="success",
            execution_ms=15,
        )
    return {
        "ai_proposal_ref": payload.ai_proposal_ref,
        "decision": payload.decision,
        "resumed_status": "executed",
        "memory_recorded": bool(payload.rejection_reason),
    }


@app.post("/api/v1/webhooks/supplier-response")
def webhook_supplier_response(
    payload: SupplierWebhookRequest,
    x_webhook_secret: str | None = Header(default=None),
) -> dict[str, Any]:
    expected_secret = (get_settings().ai_webhook_secret or "").strip()
    if expected_secret:
        if not x_webhook_secret or not secrets.compare_digest(x_webhook_secret.strip(), expected_secret):
            raise HTTPException(status_code=403, detail="INVALID_WEBHOOK_SECRET")

    token_hash = hashlib.sha256(payload.token.encode("utf-8")).hexdigest()
    with get_db() as conn:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT * FROM supplier_orders WHERE confirmation_token_hash = %s FOR UPDATE",
                (token_hash,),
            )
            order = cur.fetchone()
            if not order:
                raise HTTPException(status_code=404, detail="Token konfirmasi PO tidak ditemukan.")

            if str(order.get("status") or "") == "delivered":
                raise HTTPException(status_code=409, detail="PO sudah diterima di gudang sehingga status tidak dapat diubah.")

            expires_at = order.get("confirmation_expires_at")
            if isinstance(expires_at, datetime):
                expires_utc = expires_at if expires_at.tzinfo else expires_at.replace(tzinfo=timezone.utc)
                if expires_utc <= datetime.now(timezone.utc) and str(order.get("status") or "") != "confirmed_by_supplier":
                    cur.execute(
                        "UPDATE supplier_orders SET status = 'expired_unconfirmed', updated_at = NOW() WHERE id = %s",
                        (order["id"],),
                    )
                    if order.get("stock_alert_id"):
                        cur.execute(
                            "UPDATE stock_alerts SET status = 'notified_owner', updated_at = NOW() WHERE id = %s AND status = 'po_dispatched'",
                            (order["stock_alert_id"],),
                        )
                    conn.commit()
                    raise HTTPException(status_code=410, detail="Tautan konfirmasi PO sudah kedaluwarsa (melewati 1x24 jam).")

            new_status = "confirmed_by_supplier" if payload.decision == "confirm" else "rejected_by_supplier"
            note = payload.note or (
                "Mitra menyanggupi pengiriman sesuai jadwal."
                if payload.decision == "confirm"
                else "Mitra melaporkan kendala stok."
            )

            cur.execute(
                """
                UPDATE supplier_orders
                SET status = %s, supplier_response_note = %s, supplier_responded_at = NOW(), updated_at = NOW()
                WHERE id = %s
                """,
                (new_status, note, order["id"]),
            )
            if order.get("stock_alert_id"):
                if payload.decision == "confirm":
                    cur.execute(
                        "UPDATE stock_alerts SET status = 'confirmed_by_supplier', updated_at = NOW() WHERE id = %s",
                        (order["stock_alert_id"],),
                    )
                else:
                    cur.execute(
                        "UPDATE stock_alerts SET status = 'notified_owner', updated_at = NOW() WHERE id = %s AND status != 'resolved'",
                        (order["stock_alert_id"],),
                    )

        if payload.decision == "confirm":
            conn.commit()
            owner_msg = compose_owner_supplier_confirmed_message(
                conn,
                order_id=int(order["id"]),
                supplier_note=note,
            )
            create_notification(
                conn,
                role_target="owner",
                notif_type="supplier_confirmed",
                title=owner_msg["title"],
                body=owner_msg["message"],
                action_url=f"/owner/notifikasi-stok?selected={order['stock_alert_id']}" if order.get("stock_alert_id") else "/owner/notifikasi-stok",
                payload={
                    "po_code": order["po_code"],
                    "decision": payload.decision,
                    "supplier_name": owner_msg["supplier_name"],
                    "supplier_email": owner_msg["supplier_email"],
                    "ai_generated": owner_msg["ai_generated"],
                    "ai_model": owner_msg["ai_model"],
                },
            )
        else:
            create_notification(
                conn,
                role_target="owner",
                notif_type="supplier_rejected",
                title=f"Mitra Menolak / Kendala Stok pada {order['po_code']}",
                body=note,
                action_url=f"/owner/notifikasi-stok?selected={order['stock_alert_id']}" if order.get("stock_alert_id") else "/owner/notifikasi-stok",
                payload={"po_code": order["po_code"], "decision": payload.decision},
            )
        record_audit_log(
            conn,
            tool_name="webhook_supplier_response",
            actor_type="agent",
            actor_id=None,
            tier=1,
            input_summary={"po_code": order["po_code"], "decision": payload.decision},
            output_summary={"status": new_status},
            status="success",
            execution_ms=25,
        )

    return {"ok": True, "po_code": order["po_code"], "status": new_status}
