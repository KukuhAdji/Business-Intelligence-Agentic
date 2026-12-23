# PROJECT CONTEXT: BRISE-Agent BI (Web Full-Stack Scope Only)

## 1. Peran & Batas Pengerjaan
- Proyek: **BRISE-Agent BI**, aplikasi web Business Intelligence & operasional untuk satu gerai (**BRISE Coffee Shop Jember**), Tech League 2026 (Tim Rembo Tok Dalang).
- **FOKUS KETAT**: Bangun HANYA sisi aplikasi web full-stack (Laravel + UI + PostgreSQL + kontrak integrasi REST).
- **DI LUAR CAKUPAN (JANGAN DIBUAT)**: Python, FastAPI, LangGraph, PyTorch, N-HiTS, StatsForecast, panggilan langsung ke Gemini/OpenRouter API, atau skrip scraping. Seluruh logika AI dikerjakan rekan tim di layanan terpisah.
- Komunikasi ke layanan AI wajib melalui pola Adapter/Interface: `App\Contracts\AiServiceInterface` dengan 2 implementasi:
  1. `MockAiService` (default saat `AI_DRIVER=mock`) — mengembalikan data sintetis deterministik yang realistis untuk BRISE Coffee Shop.
  2. `HttpAiService` (saat `AI_DRIVER=http`) — memanggil REST endpoint FastAPI memakai service Bearer token, timeout ketat, serta **graceful degradation** (jika FastAPI/LLM offline atau timeout, aplikasi TIDAK boleh menampilkan error 500; tetap tampilkan data historis/peramalan terakhir di DB dengan banner status "Layanan AI sedang tidak terhubung").

## 2. Tech Stack & Aturan Versi (WAJIB DIPATUHI)
- Backend: **Laravel 13.x** (PHP 8.3+), **PostgreSQL 18** (source of truth skema database = Laravel migrations), **Redis 8** (cache/queue/session bila aktif; fallback aman ke database driver saat dev lokal tanpa Redis).
- Frontend: **Blade**, **Alpine.js**, **Tailwind CSS v4**, **Chart.js** (tanpa jQuery, tanpa Bootstrap).
- Testing: **Pest / PHPUnit**.
- Aturan *breaking change* modern (JANGAN gunakan sintaks lama):
  - Laravel 13: middleware CSRF bernama `PreventRequestForgery` (jangan tulis `VerifyCsrfToken`).
  - Tailwind CSS v4: konfigurasi CSS-first memakai `@import "tailwindcss";` dan blok `@theme { ... }` (jangan buat `tailwind.config.js` gaya v3).
  - Biarkan Composer dan npm me-resolve versi minor yang saling kompatibel; jangan melakukan pin versi minor secara buta.
- Hindari asumsi skrip shell khusus Linux (`bash`-only); gunakan perintah PHP/Artisan/Composer/npm yang aman dijalankan di PowerShell/Windows maupun Docker.

## 3. Aktor, RBAC & Mode Demo Juri
- **Owner**: akses penuh. SATU-SATUNYA peran yang boleh Approve/Edit/Reject aksi **Tingkat 3** (penerbitan PO & keputusan akhir kerja sama/acara).
- **Store Manager**: akses operasional BI, dapat menyetujui aksi **Tingkat 2** (draf promo/bundling, reservasi 7–15 orang, balasan klarifikasi awal mitra), dan menerima eskalasi reservasi > 15 orang / VIP. DILARANG menyetujui aksi Tingkat 3 (wajib ditolak di Policy/backend, bukan sekadar disembunyikan di UI).
- **Publik (tanpa login)**: hanya bisa mengakses Portal Reservasi dan Form Ajuan Kemitraan. Zero access ke data stok, omzet, pemasok, maupun proposal internal.
- **Mode Demo Penjurian (`APP_DEMO_MODE=true` di `.env`)**: karena juri perlu meninjau aplikasi dengan cepat, sediakan halaman/tombol *Quick Demo Switcher* (Owner / Store Manager) hanya jika `APP_DEMO_MODE=true`, namun tetap lewati autentikasi & Policy backend secara ketat.

## 4. Aturan Otonomi 3 Tingkat (HITL) & Guardrail
- **Tingkat 1 (Rendah)**: baca stok/forecast, ekstraksi ajuan, reservasi grup ≤ 6 orang → otomatis & dicatat ke `agent_audit_logs`.
- **Tingkat 2 (Menengah)**: draf promo (margin wajib di atas batas minimum), reservasi grup 7–15 orang, pesan klarifikasi awal mitra → status `pending_approval`, persetujuan 1 klik oleh Store Manager/Owner.
- **Tingkat 3 (Tinggi)**: penerbitan PO, persetujuan akhir kemitraan/acara → **hard-gate** `pending_approval`, HANYA Owner yang dapat mengeksekusi.
- **Forecast Reliability Gate**: jika akurasi forecast berstatus `low_confidence`, tandai di UI dan naikkan tingkat persetujuan proposal terkait satu tingkat lebih tinggi.
- **Alasan Penolakan**: aksi Reject pada proposal agen wajib menyertakan `rejection_reason` yang disimpan ke tabel memori operasional jangka panjang agar layanan AI dapat membacanya pada iterasi berikutnya.

## 5. Gaya UI & Bahasa
- Seluruh label antarmuka, status ramah pengguna, notifikasi, dan data contoh memakai **Bahasa Indonesia** yang natural (istilah teknis seperti `PO`, `ROP`, `WAPE`, `Audit Log` tetap boleh dipertahankan).
- Arah desain: SaaS operasional kedai kopi yang bersih, hangat, kontras tajam, dan responsif (latar netral/putih tulang, tipografi rapi, aksen espresso/amber/emerald untuk status aman-waspada-kritis — hindari desain neon ungu-biru generik atau gradien berlebihan).

## 6. Cara Kerja Agen (Wajib)
- **Plan first**: sebelum membuat/mengubah banyak file, sajikan ringkasan rencana singkat dan daftar file yang akan disentuh. Tunggu konfirmasi untuk perubahan skala besar.
- Kerjakan satu modul tuntas per giliran (tanpa stub `// TODO` pada logika bisnis utama).
- Gunakan Form Request validation, Eloquent Policies, DB Transaction, dan `lockForUpdate()` untuk operasi kritis (terutama penguncian reservasi meja).