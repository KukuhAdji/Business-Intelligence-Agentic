from __future__ import annotations

from functools import lru_cache
from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict

API_ROOT = Path(__file__).resolve().parent.parent


class Settings(BaseSettings):
    model_config = SettingsConfigDict(
        env_file=str(API_ROOT / ".env"),
        env_file_encoding="utf-8",
        extra="ignore",
    )

    database_url: str = ""
    ai_service_token: str = ""
    ai_webhook_secret: str = ""
    web_app_url: str = "http://127.0.0.1:8000"

    po_storage_dir: str = "../../Business-Intelligence-Agentic/storage/app/public/po-documents"
    model_artifact_dir: str = "../artifacts/models"

    gemini_api_key: str = ""
    gemini_model: str = "gemini-2.5-flash"

    fallback_llm_base_url: str = ""
    fallback_llm_api_key: str = ""
    fallback_llm_model: str = "llama-3.3-70b-versatile"

    whatsapp_api_url: str = ""
    whatsapp_api_token: str = ""
    whatsapp_phone_number_id: str = ""

    resend_api_key: str = ""
    mail_from_address: str = "operasional@brise-jember.id"

    def resolved_po_dir(self) -> Path:
        path = (API_ROOT / self.po_storage_dir).resolve()
        path.mkdir(parents=True, exist_ok=True)
        return path

    def resolved_model_dir(self) -> Path:
        path = (API_ROOT / self.model_artifact_dir).resolve()
        path.mkdir(parents=True, exist_ok=True)
        return path


@lru_cache(maxsize=1)
def get_settings() -> Settings:
    return Settings()
