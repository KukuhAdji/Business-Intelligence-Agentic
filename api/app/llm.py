from __future__ import annotations

from typing import Any

import httpx

from app.config import get_settings


class LlmClient:
    """Unified LLM client for FastAPI: NVIDIA NIM (OpenAI-compatible), Gemini, and fallback provider."""

    def has_nvidia(self) -> bool:
        return bool(get_settings().nvidia_api_key.strip())

    def provider_label(self) -> str:
        settings = get_settings()
        if settings.nvidia_api_key.strip():
            return f"NVIDIA NIM ({settings.nvidia_model})"
        if settings.gemini_api_key.strip():
            return f"Gemini ({settings.gemini_model})"
        if settings.fallback_llm_base_url.strip() and settings.fallback_llm_api_key.strip():
            return f"Failover ({settings.fallback_llm_model})"
        return "Deterministic DB Tool Engine"

    def chat_completions_nvidia(
        self,
        messages: list[dict[str, Any]],
        *,
        model: str | None = None,
        tools: list[dict[str, Any]] | None = None,
        tool_choice: str | None = "auto",
        temperature: float | None = None,
        top_p: float | None = None,
        max_tokens: int | None = None,
        enable_thinking: bool | None = None,
        timeout: float | None = None,
    ) -> tuple[int, dict[str, Any] | None, str]:
        """Low-level OpenAI-compatible NVIDIA NIM chat completions request."""
        settings = get_settings()
        api_key = settings.nvidia_api_key.strip()
        if not api_key:
            return 0, None, "NVIDIA_API_KEY belum dikonfigurasi di brise-ai/api/.env."

        url = f"{settings.nvidia_base_url.rstrip('/')}/chat/completions"
        req_timeout = float(timeout if timeout is not None else max(15, min(180, settings.nvidia_timeout)))

        payload: dict[str, Any] = {
            "model": model or settings.nvidia_model,
            "messages": messages,
            "temperature": settings.nvidia_temperature if temperature is None else temperature,
            "top_p": settings.nvidia_top_p if top_p is None else top_p,
            "max_tokens": settings.nvidia_max_tokens if max_tokens is None else max_tokens,
            "stream": False,
            "chat_template_kwargs": {
                "enable_thinking": settings.nvidia_enable_thinking if enable_thinking is None else enable_thinking,
            },
        }
        if tools:
            payload["tools"] = tools
            if tool_choice is not None:
                payload["tool_choice"] = tool_choice

        try:
            with httpx.Client(
                timeout=httpx.Timeout(req_timeout, connect=min(15.0, req_timeout)),
            ) as client:
                resp = client.post(
                    url,
                    headers={
                        "Authorization": f"Bearer {api_key}",
                        "Accept": "application/json",
                        "Content-Type": "application/json",
                    },
                    json=payload,
                )
                if 200 <= resp.status_code < 300:
                    return resp.status_code, resp.json(), ""
                return resp.status_code, None, resp.text[:500]
        except httpx.TimeoutException as exc:
            return 504, None, str(exc)
        except httpx.HTTPError as exc:
            return 503, None, str(exc)
        except Exception as exc:
            return 500, None, str(exc)

    def generate_text(self, system_prompt: str, user_prompt: str, temperature: float = 0.25) -> str | None:
        settings = get_settings()

        if settings.nvidia_api_key.strip():
            fast_models = [*(settings.nvidia_fallback_model_list()[:1]), settings.nvidia_model]
            seen: list[str] = []
            for m in fast_models:
                if m and m not in seen:
                    seen.append(m)
            for candidate in seen:
                status, data, _ = self.chat_completions_nvidia(
                    [
                        {"role": "system", "content": system_prompt},
                        {"role": "user", "content": user_prompt},
                    ],
                    model=candidate,
                    temperature=temperature,
                    max_tokens=700,
                    enable_thinking=False,
                    timeout=20.0,
                )
                if 200 <= status < 300 and isinstance(data, dict):
                    choices = data.get("choices") or []
                    if choices:
                        text = str((choices[0].get("message") or {}).get("content") or "").strip()
                        if text:
                            return text

        if settings.gemini_api_key.strip():
            text = self._call_gemini(
                api_key=settings.gemini_api_key.strip(),
                model=settings.gemini_model,
                system_prompt=system_prompt,
                user_prompt=user_prompt,
                temperature=temperature,
            )
            if text:
                return text

        if settings.fallback_llm_base_url.strip() and settings.fallback_llm_api_key.strip():
            text = self._call_openai_compat(
                base_url=settings.fallback_llm_base_url.strip(),
                api_key=settings.fallback_llm_api_key.strip(),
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
