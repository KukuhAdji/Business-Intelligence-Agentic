from __future__ import annotations

from typing import Any, Literal

from pydantic import BaseModel, Field


class MenuRecommendRequest(BaseModel):
    session_id: str = Field(..., min_length=1, max_length=120)
    prompt: str = Field(..., min_length=2, max_length=1000)
    context: dict[str, Any] = Field(default_factory=dict)


class BookingChatRequest(BaseModel):
    session_id: str = Field(..., min_length=1, max_length=120)
    message: str = Field(..., min_length=1, max_length=1000)
    context: dict[str, Any] = Field(default_factory=dict)


class PartnershipChatRequest(BaseModel):
    session_id: str = Field(..., min_length=1, max_length=120)
    message: str = Field(..., min_length=2, max_length=1200)
    context: dict[str, Any] = Field(default_factory=dict)


class PartnershipEvaluateRequest(BaseModel):
    inquiry_id: int
    inquiry: dict[str, Any] = Field(default_factory=dict)


class RunNhitsForecastRequest(BaseModel):
    horizon_days: Literal[7, 14, 30] = 30
    ingredient_ids: list[int] | None = None
    triggered_by: int | None = None


class EvaluateAlertsRequest(BaseModel):
    forecast_run_id: int | None = None
    triggered_by: int | None = None


class DispatchPoRequest(BaseModel):
    owner_id: int | None = None
    note: str | None = Field(default=None, max_length=500)


class OwnerCommandRequest(BaseModel):
    owner_id: int
    command: str = Field(..., min_length=2, max_length=1500)
    context: dict[str, Any] = Field(default_factory=dict)


class ManagerChatRequest(BaseModel):
    manager_id: int
    message: str = Field(..., min_length=2, max_length=1500)
    context: dict[str, Any] = Field(default_factory=dict)


class SupplierWebhookRequest(BaseModel):
    token: str = Field(..., min_length=16, max_length=256)
    decision: Literal["confirm", "reject"]
    note: str | None = Field(default=None, max_length=500)


class SupplierConfirmedNotifyRequest(BaseModel):
    order_id: int
    supplier_note: str | None = Field(default=None, max_length=500)
    po_code: str | None = None
    stock_alert_id: int | None = None
    supplier_name: str | None = None
    supplier_email: str | None = None
    items_summary: str | None = None
    expected_delivery_date: str | None = None


class ProposalResumeRequest(BaseModel):
    ai_proposal_ref: str
    decision: Literal["approve", "edit", "reject"]
    edited_payload: dict[str, Any] | None = None
    rejection_reason: str | None = None
    decided_by_user_id: int | None = None
