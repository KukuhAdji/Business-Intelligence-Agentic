# API Contract: BRISE-Agent BI (Laravel ↔ FastAPI AI Service)

Dokumen ini menjadi kontrak resmi integrasi REST antara aplikasi web **Laravel 13** (`App\Services\AI\HttpAiService`) dan layanan **FastAPI + LangGraph AI** eksternal.

---

## 1. Konfigurasi & Autentikasi

- **Base URL**: dikonfigurasi melalui `AI_BASE_URL` di `.env` (contoh: `http://127.0.0.1:8001`).
- **Driver Switch**: `AI_DRIVER=mock` (menggunakan `MockAiService`) atau `AI_DRIVER=http` (menggunakan `HttpAiService`).
- **Timeout**: `AI_TIMEOUT=8` detik (rentang disarankan `5–10` detik; `connectTimeout` maksimal 4 detik).
- **Header Wajib di Setiap Request**:
  ```http
  Authorization: Bearer <AI_SERVICE_TOKEN>
  Accept: application/json
  Content-Type: application/json
  ```

---

## 2. Daftar Endpoint Kontrak

| # | Method & Path | Pemanggil di `AiServiceInterface` | Fungsi Utama |
|---|---|---|---|
| 1 | `GET /api/v1/health` | `healthCheck()` | Cek kesiapan layanan FastAPI & model |
| 2 | `POST /api/v1/forecast/trigger` | `triggerForecast()` | Memicu peramalan omzet & bahan baku |
| 3 | `GET /api/v1/forecast/latest` | `fetchLatestForecast()` | Mengambil hasil forecast terbaru (Q10/Q50/Q90, WAPE, MAE) |
| 4 | `POST /api/v1/ops/proactive-check` | `runProactiveOpsCheck()` | Pemindaian ROP, risiko perishable, & pembuatan draf PO/Promo |
| 5 | `POST /api/v1/partnerships/evaluate` | `evaluatePartnershipInquiry()` | Ekstraksi parameter ajuan mitra, `fit_score`, & draf balasan |
| 6 | `POST /api/v1/reservations/chat-turn` | `handleReservationChatTurn()` | Pemrosesan percakapan reservasi & klasifikasi tier |
| 7 | `POST /api/v1/proposals/resume` | `resumeProposalDecision()` | Resume interrupt LangGraph setelah keputusan HITL manusia |

---

## 3. Detail Request & Response per Endpoint

### 3.1 `GET /api/v1/health`

**Response `200 OK`**:
```json
{
  "status": "healthy",
  "service": "brise-ai-agent",
  "models_loaded": ["nhits-quantile", "lightgbm-ops"],
  "message": "Layanan AI siap menerima permintaan."
}
```

---

### 3.2 `POST /api/v1/forecast/trigger`

Memicu eksekusi model peramalan (N-HiTS / StatsForecast / LightGBM) untuk `horizon_days` ke depan.

**Request Body**:
```json
{
  "horizon_days": 14,
  "ingredient_ids": [3, 7]
}
```
> `ingredient_ids` bersifat opsional (`null` berarti seluruh bahan aktif + total omzet).

**Response `200 OK`**:
```json
{
  "run_code": "FCR-20261218-002",
  "horizon_days": 14,
  "model_used": "N-HiTS + LightGBM Quantile Ensemble",
  "wape": 0.1125,
  "mae": 182000.0,
  "confidence_status": "high_confidence",
  "results_count": 42
}
```

---

### 3.3 `GET /api/v1/forecast/latest?run_code=...`

**Response `200 OK`**:
```json
{
  "forecast_run": {
    "run_code": "FCR-20261218-002",
    "horizon_days": 14,
    "model_used": "N-HiTS + LightGBM Quantile Ensemble",
    "wape": 0.1125,
    "mae": 182000.0,
    "confidence_status": "high_confidence",
    "results": [
      {
        "target_type": "ingredient",
        "target_id": 7,
        "forecast_date": "2026-12-19",
        "q10": 115.5,
        "q50": 210.0,
        "q90": 367.5,
        "rop_suggested": 2400.0,
        "confidence_status": "low_confidence"
      }
    ]
  }
}
```

---

### 3.4 `POST /api/v1/ops/proactive-check`

Menjalankan agen proaktif untuk memeriksa stok di bawah ROP, risiko bahan mudah rusak (*perishable*), serta menghasilkan draf proposal PO (Tingkat 3) atau Promo (Tingkat 2). Jika bahan berstatus `low_confidence`, **Forecast Reliability Gate** wajib menaikkan `tier` satu tingkat lebih tinggi dan menyetel `is_escalated_by_gate: true`.

**Request Body**:
```json
{
  "trigger_source": "manual_dashboard",
  "business_rules": {
    "plafon_po_idr": 15000000,
    "min_promo_margin_pct": 35.0
  }
}
```

**Response `200 OK`**:
```json
{
  "checked_ingredients": 16,
  "below_rop_count": 2,
  "proposals": [
    {
      "ai_proposal_ref": "ai-run-po-vanilla-20261218",
      "proposal_type": "po",
      "tier": 3,
      "confidence_level": "low_confidence",
      "is_escalated_by_gate": true,
      "title": "Penerbitan PO Sirup Vanila Racikan (Dieskalasi Gate)",
      "summary": "Stok di bawah ROP dan forecast berstatus low_confidence.",
      "payload": {
        "supplier_id": 3,
        "items": [
          {
            "ingredient_sku": "ING-VNL-07",
            "quantity": 5000,
            "unit": "ml",
            "unit_cost_idr": 85,
            "subtotal_idr": 425000
          }
        ],
        "total_idr": 425000
      }
    }
  ]
}
```

---

### 3.5 `POST /api/v1/partnerships/evaluate`

Mengevaluasi ajuan kemitraan/event dari form publik.

**Request Body**:
```json
{
  "inquiry_id": 1,
  "inquiry": {
    "organization_name": "Komunitas Film Independen Jember (KFIJ)",
    "event_title": "Screening & Diskusi Film Pendek",
    "event_type": "community_screening",
    "requested_date": "2026-12-28",
    "guests_estimate": 30,
    "budget_idr": 3500000,
    "description": "Pemutaran film pendek + paket kopi untuk 30 orang."
  }
}
```

**Response `200 OK`**:
```json
{
  "inquiry_id": 1,
  "ai_proposal_ref": "ai-run-partner-1",
  "fit_score": 86.5,
  "extracted_params": {
    "guests_estimate": 30,
    "budget_idr": 3500000,
    "recommended_area": "MC-02 (Meeting Corner VIP)",
    "catering_needed": true
  },
  "draft_reply": "Halo tim KFIJ, terima kasih telah menghubungi BRISE...",
  "recommended_tier": 2
}
```

---

### 3.6 `POST /api/v1/reservations/chat-turn`

Memproses satu giliran percakapan reservasi meja.

**Request Body**:
```json
{
  "session_id": "sess-web-9912a",
  "message": "Halo, mau booking meja untuk 9 orang besok jam 2 siang di area meeting.",
  "context": {
    "party_size": 9,
    "is_vip": false
  }
}
```

**Response `200 OK`**:
```json
{
  "session_id": "sess-web-9912a",
  "reply_text": "Permintaan reservasi untuk 9 orang telah kami teruskan ke Store Manager untuk konfirmasi cepat (Tingkat 2).",
  "intent": "create_reservation",
  "extracted_slots": {
    "party_size": 9,
    "is_vip": false,
    "recommended_tier": 2,
    "recommended_status": "pending_approval"
  }
}
```

---

### 3.7 `POST /api/v1/proposals/resume` (Mekanisme Resume Interrupt HITL)

Dipanggil oleh Laravel setelah **Owner** atau **Store Manager** melakukan aksi `approve`, `edit`, atau `reject` pada proposal berstatus `pending_approval`.

- **Otorisasi di sisi Laravel**:
  - `AgentActionProposalPolicy::decide()` memblokir `Store Manager` dengan HTTP `403` jika `tier >= 3`, `is_escalated_by_gate == true`, atau `proposal_type` adalah `po` / `partnership_decision`.
- **Aturan `reject`**:
  - `rejection_reason` **wajib diisi**. Laravel menyimpannya di `agent_action_proposals.rejection_reason` sekaligus ke tabel `agent_memories` (`category: rejection_reason`), lalu mengirimkannya ke endpoint ini agar graf AI menyimpannya ke memori jangka panjang.

**Request Body**:
```json
{
  "ai_proposal_ref": "ai-run-po-milk-20261218",
  "decision": "edit",
  "edited_payload": {
    "items": [
      {
        "ingredient_sku": "ING-MLK-03",
        "quantity": 25000,
        "unit": "ml"
      }
    ],
    "total_idr": 550000
  },
  "rejection_reason": null,
  "decided_by_user_id": 1
}
```
> Nilai valid `decision`: `"approve"`, `"edit"`, `"reject"`.

**Response `200 OK`**:
```json
{
  "ai_proposal_ref": "ai-run-po-milk-20261218",
  "decision": "edit",
  "resumed_status": "executed",
  "memory_recorded": false
}
```

---

## 4. Kode Error Standar & Mekanisme Failover

| HTTP Status | Kode Error | Arti | Perilaku Graceful Degradation di Laravel (`HttpAiService`) |
|---|---|---|---|
| `401` / `403` | `UNAUTHORIZED_SERVICE_TOKEN` | Bearer token tidak valid atau hilang | Log warning, kembalikan fallback DB + `ai_connected: false` |
| `422` | `VALIDATION_ERROR` | Payload JSON tidak sesuai skema FastAPI | Log warning, kembalikan fallback terstruktur |
| `429` | `AI_RATE_LIMITED` | Kuota LLM/API upstream terlampaui | Tidak melempar HTTP 500 ke user; tampilkan data DB terakhir + banner *"Layanan AI sedang tidak terhubung..."* |
| `503` / Timeout | `AI_SERVICE_UNAVAILABLE` | FastAPI offline, model belum siap, atau timeout > 8s | Tidak melempar HTTP 500 ke user; gunakan data historis/forecast terakhir di PostgreSQL + `fallback_used: true` |

**Format Error Standar dari FastAPI**:
```json
{
  "error": {
    "code": "AI_RATE_LIMITED",
    "message": "Upstream LLM rate limit exceeded, retry after 30s.",
    "retry_after_seconds": 30
  }
}
```
