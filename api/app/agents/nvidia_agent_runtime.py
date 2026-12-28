from __future__ import annotations

import hashlib
import json
import logging
import math
import re
import secrets
import time
from typing import Any, Callable

from app.config import get_settings
from app.llm import llm_client

logger = logging.getLogger(__name__)

# In-memory TTL cache for Layer-1 history compaction checkpoints (2 hours TTL).
_COMPACT_CACHE: dict[str, tuple[float, str]] = {}
_COMPACT_CACHE_TTL_SECONDS = 7200.0
_COMPACT_CACHE_MAX_ENTRIES = 256

_EMOJI_RE = re.compile(r"[\U0001F300-\U0001FAFF\u2600-\u27BF\uFE0F]")
_OVERFLOW_RE = re.compile(
    r"context.{0,20}(length|limit|window|exceeded)|maximum context|too many tokens|token limit",
    re.IGNORECASE,
)


def _str_limit(text: str, limit: int, suffix: str = "...") -> str:
    if len(text) <= limit:
        return text
    return text[:limit].rstrip() + suffix


def sanitize_editorial_reply(text: str) -> str:
    """Strip decorative emojis/pictographs for clean editorial prose."""
    cleaned = _EMOJI_RE.sub("", text or "")
    cleaned = re.sub(r"[ \t]{2,}", " ", cleaned)
    return cleaned.strip()


def estimate_tokens(text: str) -> int:
    if not text:
        return 0
    return int(math.ceil(len(text) / 3.5))


def estimate_messages_tokens(messages: list[dict[str, Any]]) -> int:
    total = 0
    for m in messages:
        total += 6
        content = m.get("content")
        if isinstance(content, str):
            total += estimate_tokens(content)
        tool_calls = m.get("tool_calls")
        if isinstance(tool_calls, list):
            total += estimate_tokens(json.dumps(tool_calls, ensure_ascii=False, default=str))
    return total


def context_input_budget(context_window: int, max_tokens: int, compact_threshold_pct: int) -> int:
    by_pct = int(math.floor(context_window * (compact_threshold_pct / 100.0)))
    by_output_reserve = max(2048, context_window - max_tokens - 2048)
    return max(1024, min(by_pct, by_output_reserve))


def effective_max_tokens(
    messages: list[dict[str, Any]],
    tool_schema_tokens: int,
    context_window: int,
    max_tokens: int,
) -> int:
    used = estimate_messages_tokens(messages) + tool_schema_tokens
    remaining = max(512, context_window - used - 512)
    return min(max_tokens, remaining)


def _cache_get(key: str) -> str | None:
    now = time.monotonic()
    item = _COMPACT_CACHE.get(key)
    if not item:
        return None
    expires_at, value = item
    if expires_at <= now:
        _COMPACT_CACHE.pop(key, None)
        return None
    return value


def _cache_set(key: str, value: str) -> None:
    now = time.monotonic()
    if len(_COMPACT_CACHE) >= _COMPACT_CACHE_MAX_ENTRIES:
        expired = [k for k, (exp, _) in _COMPACT_CACHE.items() if exp <= now]
        for k in expired:
            _COMPACT_CACHE.pop(k, None)
        if len(_COMPACT_CACHE) >= _COMPACT_CACHE_MAX_ENTRIES:
            oldest_key = min(_COMPACT_CACHE, key=lambda k: _COMPACT_CACHE[k][0])
            _COMPACT_CACHE.pop(oldest_key, None)
    _COMPACT_CACHE[key] = (now + _COMPACT_CACHE_TTL_SECONDS, value)


def clear_compaction_cache() -> None:
    """Clear in-memory compaction cache (useful for isolated tests)."""
    _COMPACT_CACHE.clear()


def compact_older_history(
    older_messages: list[dict[str, str]],
    thread_id: str | None = None,
) -> str:
    """Layer 1 helper: compress older turns into a dense, fact-preserving checkpoint."""
    transcript_lines: list[str] = []
    for m in older_messages:
        speaker = "OWNER" if m["role"] == "user" else "AGENT"
        transcript_lines.append(f"{speaker}: {_str_limit(m['content'], 1600, '...')}")
    transcript = "\n\n".join(transcript_lines)

    digest = hashlib.sha1(transcript.encode("utf-8")).hexdigest()
    cache_key = f"brise.ctx_compact.{thread_id or 'anon'}.{digest}"
    cached = _cache_get(cache_key)
    if cached:
        return cached

    settings = get_settings()
    fallbacks = settings.nvidia_fallback_model_list()
    fast_model = fallbacks[0] if fallbacks else settings.nvidia_model
    summary = ""

    status, body, err = llm_client.chat_completions_nvidia(
        [
            {
                "role": "system",
                "content": (
                    "Kompres riwayat percakapan bisnis berikut menjadi memori faktual terstruktur dalam bahasa Indonesia (maksimal 12 poin). "
                    "WAJIB pertahankan semua angka eksak (Rp, %, stok), kode (SKU, PO, PRP, PRT, RSV), keputusan yang sudah dieksekusi, "
                    "dan preferensi/batasan Owner. JANGAN mengarang fakta baru."
                ),
            },
            {
                "role": "user",
                "content": _str_limit(transcript, 36000, "..."),
            },
        ],
        model=fast_model,
        temperature=0.1,
        max_tokens=900,
        enable_thinking=False,
        timeout=20.0,
    )

    if 200 <= status < 300 and isinstance(body, dict):
        choices = body.get("choices") or []
        if choices:
            summary = str((choices[0].get("message") or {}).get("content") or "").strip()
    elif err:
        logger.warning("Context compaction API fallback used: %s", err)

    if not summary:
        bullets: list[str] = []
        for m in older_messages[-8:]:
            prefix = "Instruksi Owner" if m["role"] == "user" else "Hasil Agen"
            compact_text = re.sub(r"\s+", " ", m["content"]).strip()
            bullets.append(f"- {prefix}: {_str_limit(compact_text, 220, '...')}")
        summary = "\n".join(bullets)

    _cache_set(cache_key, summary)
    return summary


def prepare_history_with_compaction(
    *,
    system_prompt: str,
    history_messages: list[dict[str, Any]],
    user_message: str,
    tool_schema_tokens: int,
    budget_tokens: int,
    thread_id: str | None = None,
) -> tuple[list[dict[str, str]], bool, int]:
    """Layer 1: Keep recent 4 messages verbatim and compact older turns when approaching token budget."""
    clean_history: list[dict[str, str]] = []
    for h in history_messages:
        if isinstance(h, dict) and h.get("role") in ("user", "assistant") and h.get("content") is not None:
            clean_history.append({"role": str(h["role"]), "content": str(h["content"])})

    if not clean_history:
        return [], False, 0

    base_tokens = estimate_tokens(system_prompt) + estimate_tokens(user_message) + tool_schema_tokens + 32
    history_tokens = estimate_messages_tokens(clean_history)

    if (base_tokens + history_tokens) <= budget_tokens:
        return clean_history, False, 0

    keep_recent_count = min(4, len(clean_history))
    older_messages = clean_history[: len(clean_history) - keep_recent_count]
    recent_messages = clean_history[-keep_recent_count:]

    if not older_messages:
        per_msg_char_cap = max(
            800,
            int(math.floor((max(1000, budget_tokens - base_tokens) * 3.2) / max(1, len(recent_messages)))),
        )
        trimmed = [
            {"role": m["role"], "content": _str_limit(m["content"], per_msg_char_cap, " ...[dipadatkan]")}
            for m in recent_messages
        ]
        return trimmed, True, len(recent_messages)

    compacted_summary = compact_older_history(older_messages, thread_id=thread_id)
    checkpoint_message = {
        "role": "system",
        "content": (
            "[MEMORI PERCAKAPAN TERKOMPRESI — FAKTA TERVERIFIKASI]\n"
            f"Ringkasan padat dari {len(older_messages)} pesan sebelumnya agar konteks tidak hilang dan tidak terjadi halusinasi. "
            "Gunakan angka dan kode yang tercatat di bawah ini secara persis:\n\n"
            f"{compacted_summary}"
        ),
    }

    return [checkpoint_message, *recent_messages], True, len(older_messages)


def prune_older_tool_outputs(messages: list[dict[str, Any]]) -> int:
    """Layer 2: Soft-prune bulky older tool outputs while keeping the latest 2 tool messages intact."""
    tool_indices = [idx for idx, m in enumerate(messages) if m.get("role") == "tool"]
    if len(tool_indices) <= 2:
        return 0

    pruned = 0
    for idx in tool_indices[:-2]:
        content = str(messages[idx].get("content") or "")
        if len(content) > 600:
            name = str(messages[idx].get("name") or "tool")
            messages[idx]["content"] = json.dumps(
                {
                    "pruned": True,
                    "tool": name,
                    "note": "Output detail telah dibaca di putaran sebelumnya; ringkasan awal dipertahankan.",
                    "preview": _str_limit(content, 320, "..."),
                },
                ensure_ascii=False,
            )
            pruned += 1
    return pruned


def is_context_overflow_error(status: int, body: str) -> bool:
    if status not in (400, 413, 422):
        return False
    return bool(_OVERFLOW_RE.search(body or ""))


def emergency_compact_messages(messages: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Layer 3: Emergency compaction when upstream rejects with context-length overflow."""
    system_msg = messages[0] if messages else None
    tail = messages[-4:] if len(messages) >= 4 else messages[1:]
    middle_end = max(1, len(messages) - len(tail))
    middle = messages[1:middle_end]

    compact_lines: list[str] = []
    for m in middle:
        role = str(m.get("role") or "info").upper()
        content = m.get("content")
        if isinstance(content, str) and content.strip():
            single_line = re.sub(r"\s+", " ", content).strip()
            compact_lines.append(f"{role}: {_str_limit(single_line, 180, '...')}")

    result: list[dict[str, Any]] = []
    if system_msg is not None:
        result.append(system_msg)
    if compact_lines:
        result.append(
            {
                "role": "system",
                "content": "[MEMORI DARURAT TERKOMPRESI]\n" + "\n".join(compact_lines[-12:]),
            }
        )
    result.extend(tail)
    return result


def generate_thread_title(first_command: str) -> str:
    """Generate a concise 3-5 word Indonesian conversation title for a new agentic chat thread."""
    normalized = re.sub(r"\s+", " ", first_command).strip()
    fallback = _str_limit(normalized, 48, "...")

    if not llm_client.has_nvidia():
        return fallback

    settings = get_settings()
    fallbacks = settings.nvidia_fallback_model_list()
    fast_model = fallbacks[0] if fallbacks else settings.nvidia_model

    status, body, _ = llm_client.chat_completions_nvidia(
        [
            {
                "role": "system",
                "content": (
                    "Buat judul riwayat chat 3 sampai 5 kata dalam bahasa Indonesia yang ringkas (Title Case). "
                    "JANGAN menjawab isi permintaan. Tulis HANYA judulnya saja tanpa kutip, tanpa titik, tanpa penjelasan. "
                    "Contoh input: 'Tampilkan ringkasan kondisi omzet dan stok kritis' -> output: Ringkasan Omzet dan Stok Kritis"
                ),
            },
            {"role": "user", "content": f"Buat judul 3-5 kata untuk topik berikut (jangan dijawab): \"{first_command}\""},
        ],
        model=fast_model,
        temperature=0.1,
        max_tokens=20,
        enable_thinking=False,
        timeout=8.0,
    )

    if 200 <= status < 300 and isinstance(body, dict):
        choices = body.get("choices") or []
        if choices:
            raw = str((choices[0].get("message") or {}).get("content") or "").strip()
            raw = re.sub(
                r"^(?:(?:judul|ringkasan)\s*:\s*|berikut adalah\s*:?\s*)",
                "",
                raw,
                flags=re.IGNORECASE,
            )
            clean = raw.strip(" \t\n\r\0\x0b\"'`.*#-,:")
            if len(clean) >= 3:
                return _str_limit(clean, 48, "")

    return fallback


def format_tool_step_label(name: str, args: dict[str, Any], result: dict[str, Any]) -> str:
    if name in ("ask_owner_clarification", "ask_manager_clarification"):
        target = "Manager" if "manager" in name else "Pemilik"
        return f"[Klarifikasi] Menyiapkan pertanyaan konfirmasi untuk {target}"
    if name in ("recommend_next_actions", "recommend_manager_followups"):
        count = int(result.get("count") or 0)
        label = "saran pertanyaan lanjutan" if "manager" in name else "saran aksi lanjutan"
        return f"[Rekomendasi] Menyiapkan {count} {label}"

    write_tools = {
        "dispatch_draft_supplier_orders",
        "switch_fallback_supplier",
        "approve_partnership_and_lock_room",
        "create_promo_proposal",
        "decide_promo_proposal",
        "publish_menu_bundling_promo",
        "update_business_guardrail",
        "trigger_supply_chain_scan",
    }
    prefix = "[Tangan]" if name in write_tools else "[Mata]"
    summary = f" -> {result['message']}" if result.get("message") else ""
    return f"{prefix} {name}(){summary}"


def run_nvidia_agentic_loop(
    *,
    system_prompt: str,
    user_message: str,
    tools: list[dict[str, Any]],
    tool_handler: Callable[[str, dict[str, Any]], dict[str, Any]],
    history_messages: list[dict[str, Any]] | None = None,
    thread_id: str | None = None,
    max_tool_rounds: int = 6,
) -> dict[str, Any]:
    """OpenAI-compatible NVIDIA NIM tool-calling loop with 3-layer smart context compaction."""
    settings = get_settings()
    if not settings.nvidia_api_key.strip():
        return {
            "ai_connected": False,
            "content": "",
            "reasoning": "",
            "tool_steps": ["NVIDIA_API_KEY belum dikonfigurasi di brise-ai/api/.env"],
            "error_message": "NVIDIA_API_KEY belum diisi di brise-ai/api/.env.",
        }

    context_window = max(4096, int(settings.nvidia_context_window))
    max_tokens = max(1024, min(32768, int(settings.nvidia_max_tokens)))
    compact_threshold_pct = max(50, min(92, int(settings.nvidia_compact_threshold_pct)))
    input_budget = context_input_budget(context_window, max_tokens, compact_threshold_pct)

    tool_steps: list[str] = []
    tool_schema_tokens = estimate_tokens(json.dumps(tools, ensure_ascii=False)) if tools else 0

    # Layer 1: Proactive fact-preserving history compaction.
    prepared_history, was_compacted, compacted_count = prepare_history_with_compaction(
        system_prompt=system_prompt,
        history_messages=history_messages or [],
        user_message=user_message,
        tool_schema_tokens=tool_schema_tokens,
        budget_tokens=input_budget,
        thread_id=thread_id,
    )

    if was_compacted:
        tool_steps.append(
            f"[Konteks] Auto-compact {compacted_count} pesan lama ke memori terverifikasi (anti lupa & halusinasi)"
        )

    messages: list[dict[str, Any]] = [
        {"role": "system", "content": system_prompt},
        *prepared_history,
        {"role": "user", "content": user_message},
    ]

    final_content = ""
    final_reasoning = ""

    candidate_models: list[str] = []
    for m in [settings.nvidia_model, *settings.nvidia_fallback_model_list()]:
        if m and m not in candidate_models:
            candidate_models.append(m)

    active_model = settings.nvidia_model
    last_usage = {"prompt_tokens": 0, "completion_tokens": 0, "total_tokens": 0}
    emergency_compacted = False

    for round_idx in range(1, max_tool_rounds + 1):
        # Layer 2: Mid-loop soft pruning of bulky older tool outputs.
        if round_idx > 1 and (estimate_messages_tokens(messages) + tool_schema_tokens) > input_budget:
            pruned = prune_older_tool_outputs(messages)
            if pruned > 0:
                was_compacted = True
                tool_steps.append(f"[Konteks] Memangkas {pruned} output tool lama agar konteks tetap optimal")

        body: dict[str, Any] | None = None
        last_status = 0
        last_error_body = ""
        use_tools = tools if (tools and round_idx < max_tool_rounds) else None

        for try_model in list(candidate_models):
            req_max_tokens = effective_max_tokens(messages, tool_schema_tokens, context_window, max_tokens)
            status, attempt_body, err_text = llm_client.chat_completions_nvidia(
                messages,
                model=try_model,
                tools=use_tools,
                tool_choice="auto" if use_tools else None,
                max_tokens=req_max_tokens,
            )

            if 200 <= status < 300 and isinstance(attempt_body, dict):
                body = attempt_body
                active_model = try_model
                candidate_models = [try_model]
                break

            last_status = status
            last_error_body = err_text
            logger.warning("NVIDIA NIM non-success (%s) on model %s: %s", status, try_model, err_text)

            # Layer 3: Reactive context-overflow recovery (HTTP 400/413/422 token limit).
            if not emergency_compacted and is_context_overflow_error(status, err_text):
                emergency_compacted = True
                was_compacted = True
                messages = emergency_compact_messages(messages)
                tool_steps.append("[Konteks] Kuota konteks terlampaui — pemadatan memori otomatis & kirim ulang")
                retry_max_tokens = effective_max_tokens(messages, tool_schema_tokens, context_window, max_tokens)
                r_status, r_body, _ = llm_client.chat_completions_nvidia(
                    messages,
                    model=try_model,
                    tools=use_tools,
                    tool_choice="auto" if use_tools else None,
                    max_tokens=retry_max_tokens,
                )
                if 200 <= r_status < 300 and isinstance(r_body, dict):
                    body = r_body
                    active_model = try_model
                    candidate_models = [try_model]
                    break

            if status not in (404, 429, 500, 502, 503, 504):
                break

        if body is None:
            return {
                "ai_connected": False,
                "content": "",
                "reasoning": "",
                "tool_steps": [*tool_steps, f"NVIDIA NIM mengembalikan HTTP {last_status}"],
                "error_message": f"NVIDIA NIM API mengembalikan status HTTP {last_status}. Periksa NVIDIA_API_KEY dan model {active_model}.",
            }

        usage = body.get("usage")
        if isinstance(usage, dict):
            last_usage = {
                "prompt_tokens": int(usage.get("prompt_tokens") or 0),
                "completion_tokens": int(usage.get("completion_tokens") or 0),
                "total_tokens": int(usage.get("total_tokens") or 0),
            }

        choices = body.get("choices") or []
        message = choices[0].get("message") if choices and isinstance(choices[0], dict) else None
        if not isinstance(message, dict):
            return {
                "ai_connected": False,
                "content": "",
                "reasoning": "",
                "tool_steps": [*tool_steps, "Respons NVIDIA NIM tidak memiliki choices[0].message"],
                "error_message": "Respons dari NVIDIA NIM tidak valid.",
            }

        assistant_content = str(message.get("content") or "").strip() if isinstance(message.get("content"), str) else ""
        reasoning_content = (
            str(message.get("reasoning_content") or "").strip()
            if isinstance(message.get("reasoning_content"), str)
            else ""
        )
        tool_calls = message.get("tool_calls") if isinstance(message.get("tool_calls"), list) else []

        if reasoning_content:
            final_reasoning = reasoning_content

        if not tool_calls:
            if assistant_content:
                final_content = assistant_content
                if not tool_steps:
                    tool_steps.append(f"Analisis langsung oleh {active_model}")
            break

        messages.append(
            {
                "role": "assistant",
                "content": assistant_content if assistant_content else None,
                "tool_calls": tool_calls,
            }
        )

        for call in tool_calls:
            call_id = str(call.get("id") or f"call_{secrets.token_hex(4)}")
            fn_obj = call.get("function") or {}
            fn_name = str(fn_obj.get("name") or "")
            raw_args = fn_obj.get("arguments", "{}")
            if isinstance(raw_args, str):
                try:
                    decoded = json.loads(raw_args)
                    args = decoded if isinstance(decoded, dict) else {}
                except json.JSONDecodeError:
                    args = {}
            elif isinstance(raw_args, dict):
                args = raw_args
            else:
                args = {}

            try:
                tool_result = tool_handler(fn_name, args)
            except Exception as exc:
                logger.exception("Agentic tool execution error (%s): %s", fn_name, exc)
                tool_result = {
                    "error": "Data untuk operasi ini sementara tidak dapat diambil. Jangan tampilkan detail teknis internal kepada pengguna."
                }

            tool_steps.append(format_tool_step_label(fn_name, args, tool_result))
            messages.append(
                {
                    "role": "tool",
                    "tool_call_id": call_id,
                    "name": fn_name,
                    "content": json.dumps(tool_result, ensure_ascii=False, default=str),
                }
            )

    # Guaranteed final synthesis if loop ended on a tool call or thinking consumed all tokens.
    if not final_content:
        synthesis_messages = [
            *messages,
            {
                "role": "user",
                "content": (
                    "Sekarang tuliskan jawaban akhir yang lengkap, ringkas, dan berbasis seluruh data hasil tool di atas "
                    "dalam format Markdown (dan LaTeX jika ada rumus). Tanpa emoji dan tanpa memanggil tool lagi."
                ),
            },
        ]
        s_status, s_body, _ = llm_client.chat_completions_nvidia(
            synthesis_messages,
            model=active_model,
            temperature=0.5,
            max_tokens=effective_max_tokens(synthesis_messages, 0, context_window, max_tokens),
            enable_thinking=False,
        )
        if 200 <= s_status < 300 and isinstance(s_body, dict):
            s_choices = s_body.get("choices") or []
            if s_choices:
                synth_text = str((s_choices[0].get("message") or {}).get("content") or "").strip()
                if synth_text:
                    final_content = synth_text
            s_usage = s_body.get("usage")
            if isinstance(s_usage, dict):
                last_usage = {
                    "prompt_tokens": int(s_usage.get("prompt_tokens") or last_usage["prompt_tokens"]),
                    "completion_tokens": int(s_usage.get("completion_tokens") or last_usage["completion_tokens"]),
                    "total_tokens": int(s_usage.get("total_tokens") or last_usage["total_tokens"]),
                }

    estimated_prompt = estimate_messages_tokens(messages) + tool_schema_tokens
    prompt_tokens = last_usage["prompt_tokens"] if last_usage["prompt_tokens"] > 0 else estimated_prompt
    completion_tokens = (
        last_usage["completion_tokens"] if last_usage["completion_tokens"] > 0 else estimate_tokens(final_content)
    )
    total_tokens = (
        last_usage["total_tokens"] if last_usage["total_tokens"] > 0 else (prompt_tokens + completion_tokens)
    )

    return {
        "ai_connected": True,
        "content": final_content if final_content else "Analisis selesai diproses oleh agen.",
        "reasoning": final_reasoning,
        "tool_steps": tool_steps,
        "error_message": "",
        "active_model": active_model,
        "context_stats": {
            "prompt_tokens": prompt_tokens,
            "completion_tokens": completion_tokens,
            "total_tokens": total_tokens,
            "context_window": context_window,
            "usage_pct": round((total_tokens / max(1, context_window)) * 100.0, 1),
            "compacted": was_compacted,
        },
    }
