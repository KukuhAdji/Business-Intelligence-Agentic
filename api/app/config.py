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

    nvidia_base_url: str = "https://integrate.api.nvidia.com/v1"
    nvidia_api_key: str = ""
    nvidia_model: str = "nvidia/nemotron-3.5-super-vl-120b-a12b"
    nvidia_fallback_models: str = "nvidia/nemotron-3.5-lightning-30b-a3b,nvidia/nemotron-3-nano-omni-30b-a3b-reasoning"
    nvidia_temperature: float = 1.0
    nvidia_top_p: float = 0.95
    nvidia_max_tokens: int = 16384
    nvidia_context_window: int = 262144
    nvidia_compact_threshold_pct: int = 78
    nvidia_enable_thinking: bool = True
    nvidia_timeout: int = 90

    fallback_llm_base_url: str = ""
    fallback_llm_api_key: str = ""
    fallback_llm_model: str = "llama-3.3-70b-versatile"

    whatsapp_api_url: str = ""
    whatsapp_api_token: str = ""
    whatsapp_phone_number_id: str = ""

    smtp_host: str = ""
    smtp_port: int = 587
    smtp_username: str = ""
    smtp_password: str = ""
    smtp_use_tls: bool = True

    resend_api_key: str = ""
    mail_from_address: str = "briseagent@gmail.com"
    mail_from_name: str = "BRISE Agentic AI"

    def nvidia_fallback_model_list(self) -> list[str]:
        return [m.strip() for m in self.nvidia_fallback_models.split(",") if m.strip()]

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
