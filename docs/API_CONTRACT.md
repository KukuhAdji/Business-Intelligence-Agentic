# API Contract: BRISE-Agent BI v2.0 (Laravel <-> FastAPI PyTorch N-HiTS Service)

Dokumen ini menjadi kontrak resmi integrasi REST antara aplikasi web **Laravel 13** (`App\Services\AI\HttpAiService`) dan layanan **Python FastAPI + PyTorch N-HiTS + 3-Agent Service** (`brise-ai/api/`). Seluruh transaksi berjalan langsung terhadap database **Supabase PostgreSQL** produksi tanpa mode demo atau respons mock.

---

## 1. Konfigurasi & Autentikasi

- **Base URL**: dikonfigurasi melalui `AI_SERVICE_URL` di `.env` (default lokal: `http://127.0.0.1:8001`).
- **Timeout**: `AI_TIMEOUT=15` detik (endpoint interaktif), `AI_FORECAST_TIMEOUT=120` detik (eksekusi pelatihan + inferensi PyTorch N-HiTS 30 hari).
- **Header Wajib pada Seluruh Endpoint Terproteksi**:
  ```http
  Authorization: Bearer <AI_SERVICE_TOKEN>
  Accept: application/json
  Content-Type: application/json
  ```

---

## 2. Daftar Endpoint Kontrak

| # | Method & Path | Pemanggil di `HttpAiService` | Agen / Fungsi Utama |
|---|---|---|---|
| 1 | `GET /api/v1/health` | `healthCheck()` | Pemeriksaan konektivitas FastAPI, PyTorch, dan Supabase PostgreSQL |
| 2 | `POST /api/v1/concierge/menu-recommend` | `recommendMenu()` | Customer Concierge Agent: rekomendasi menu berbasis rasa, diet, anggaran, dan riwayat menu |
| 3 | `POST /api/v1/concierge/booking-chat` | `handleBookingChat()` | Customer Concierge Agent: percakapan reservasi, validasi kapasitas, dan klasifikasi Tier |
| 4 | `POST /api/v1/concierge/partnership-chat` | `handlePartnershipChat()` | Customer Concierge Agent: diskusi awal kerja sama dan ekstraksi parameter acara |
| 5 | `POST /api/v1/concierge/partnership` | `evaluatePartnershipInquiry()` | Customer Concierge Agent: evaluasi ajuan kerja sama, skor kecocokan (`fit_score`), dan draf balasan |
| 6 | `POST /api/v1/forecasts/run-nhits` | `runNhitsForecast()` | PyTorch N-HiTS Multi-Quantile (`q10/q50/q90`, 30 hari) + pemicu otomatis Supply Chain Agent |
| 7 | `POST /api/v1/supply-chain/evaluate-alerts` | `evaluateSupplyChainAlerts()` | Supply Chain Agent: evaluasi defisit 30 hari, pembuatan `stock_alerts`, dan draf/auto-dispatch PO |
| 8 | `POST /api/v1/supply-chain/dispatch-po/{orderId}` | `dispatchSupplierPo()` | Supply Chain Agent: penerbitan PDF PO resmi, token konfirmasi 72 jam, dan pengiriman ke mitra (WhatsApp/Email) |
| 9 | `POST /api/v1/owner/command` | `executeOwnerCommand()` | Executive Command Agent (khusus Owner): analisa bisnis lintas tabel, manajemen PO, stok, dan keputusan strategis |
| 10 | `POST /api/v1/proposals/resume` | `resumeProposalDecision()` | Pencatatan resume keputusan HITL (Owner/Manager) dan memori jangka panjang penolakan |
| 11 | `POST /api/v1/webhooks/supplier-response` | Webhook eksternal mitra | Sinkronisasi status konfirmasi/penolakan PO bertoken dari mitra stok |

---

## 3. Penanganan Error & Graceful Degradation

| HTTP Status | Kondisi | Perilaku di Laravel (`HttpAiService`) |
|---|---|---|
| `401` / `403` | Token layanan tidak cocok | Catat warning di log Laravel, kembalikan status `ai_connected: false` tanpa crash |
| `422` | Payload tidak valid | Kembalikan pesan validasi terstruktur ke pengguna |
| `429` | Batas kuota LLM upstream tercapai | Tampilkan banner status `Gangguan Koneksi AI` dan tetap sajikan data ril dari Supabase PostgreSQL |
| `503` / Timeout | Layanan FastAPI belum aktif atau timeout | Aplikasi web Laravel tetap menampilkan data historis/forecast terakhir dari PostgreSQL secara utuh tanpa HTTP 500 |
