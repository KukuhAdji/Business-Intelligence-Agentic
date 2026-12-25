from __future__ import annotations

import httpx

from app.config import get_settings


class LlmClient:
    """Gemini 2.5 Flash primary client with OpenAI-compatible failover."""

    def provider_label(self) -> str:
        settings = get_settings()
        if settings.gemini_api_key:
            return f"Gemini ({settings.gemini_model})"
        if settings.fallback_llm_base_url and settings.fallback_llm_api_key:
            return f"Failover ({settings.fallback_llm_model})"
        return "Deterministic DB Tool Engine"

    def generate_text(self, system_prompt: str, user_prompt: str, temperature: float = 0.25) -> str | None:
        settings = get_settings()

        if settings.gemini_api_key:
            text = self._call_gemini(
                api_key=settings.gemini_api_key,
                model=settings.gemini_model,
                system_prompt=system_prompt,
                user_prompt=user_prompt,
                temperature=temperature,
            )
            if text:
                return text

        if settings.fallback_llm_base_url and settings.fallback_llm_api_key:
            text = self._call_openai_compat(
                base_url=settings.fallback_llm_base_url,
                api_key=settings.fallback_llm_api_key,
                model=settings.fallback_llm_model,
                system_prompt=system_prompt,
                user_prompt=user_prompt,
                temperature=temperature,
            )
            if text:
                return text

        return None

    def _call_gemini(
        self,
        *,
        api_key: str,
        model: str,
        system_prompt: str,
        user_prompt: str,
        temperature: float,
    ) -> str | None:
        url = f"https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent"
        payload = {
            "system_instruction": {"parts": [{"text": system_prompt}]},
            "contents": [{"role": "user", "parts": [{"text": user_prompt}]}],
            "generationConfig": {"temperature": temperature, "maxOutputTokens": 650},
        }
        try:
            with httpx.Client(timeout=18.0) as client:
                resp = client.post(url, params={"key": api_key}, json=payload)
                if resp.status_code != 200:
                    return None
                data = resp.json()
                candidates = data.get("candidates") or []
                if not candidates:
                    return None
                parts = candidates[0].get("content", {}).get("parts", [])
                text = "".join(str(p.get("text", "")) for p in parts).strip()
                return text or None
        except Exception:
            return None

    def _call_openai_compat(
        self,
        *,
        base_url: str,
        api_key: str,
        model: str,
        system_prompt: str,
        user_prompt: str,
        temperature: float,
    ) -> str | None:
        url = f"{base_url.rstrip('/')}/chat/completions"
        payload = {
            "model": model,
            "temperature": temperature,
            "max_tokens": 650,
            "messages": [
                {"role": "system", "content": system_prompt},
                {"role": "user", "content": user_prompt},
            ],
        }
        try:
            with httpx.Client(timeout=18.0) as client:
                resp = client.post(
                    url,
                    headers={"Authorization": f"Bearer {api_key}"},
                    json=payload,
                )
                if resp.status_code != 200:
                    return None
                choices = resp.json().get("choices") or []
                if not choices:
                    return None
                text = str(choices[0].get("message", {}).get("content", "")).strip()
                return text or None
        except Exception:
            return None


llm_client = LlmClient()
