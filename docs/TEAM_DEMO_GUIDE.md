# Panduan Live Demo & Handoff Tim — BRISE-Agent BI

> **Status Kesiapan Aplikasi:** `SIAP DEMO` (Seluruh 28 automated test / 256 assertions lulus, PostgreSQL 18.7 terisi data seeder lengkap, aset Vite/Tailwind v4 sudah di-build di `public/build/manifest.json`, dan tidak ditemukan `TODO`/`FIXME`/link mati).
>
> **Tanggal Pengecekan:** 19 Desember 2026 | **Mode Aktif Saat Ini:** `AI_DRIVER=mock`, `APP_DEMO_MODE=true`, `DB_CONNECTION=pgsql`

---

## 1. Ringkasan Eksekutif & Batas Cakupan

Aplikasi ini adalah sisi **web full-stack** dari **BRISE-Agent BI** untuk **BRISE Coffee Shop Jember** (Tech League 2026 — Tim Rembo Tok Dalang).

### Sudah Jalan Nyata (Web Laravel + PostgreSQL)
- **Autentikasi & RBAC Ketat**: Login standar + *Quick Demo Switcher* (khusus saat `APP_DEMO_MODE=true`), serta penegakan otorisasi di backend melalui Eloquent Policy (`AgentActionProposalPolicy`, `BusinessRulePolicy`, `PartnershipInquiryPolicy`, `ReservationPolicy`).
- **Master Data & Operasional (CRUD)**: Menu & Resep BOM (14 menu), Bahan Baku & Mutasi Stok (16 bahan), Pemasok (4 pemasok), Penjualan Harian (2.173 transaksi historis), dan Aturan Bisnis/Guardrail (`business_rules`).
- **Dasbor BI & Visualisasi Peramalan**: Grafik Chart.js omzet historis vs proyeksi kuantil `q10`/`q50`/`q90` (7/14 hari), indikator WAPE/MAE, panel stok kritis, dan penanda **Forecast Reliability Gate** (`low_confidence`).
- **Pusat Persetujuan HITL (3 Tingkat)**: Antrean terpadu PO, Promo Bundling, Balasan Kemitraan, dan Reservasi dengan aksi `Approve`, `Edit & Approve`, `Reject` (wajib `rejection_reason` → disimpan ke `agent_memories`), serta cetak draf PO (`/approvals/{proposal}/po-print`).
- **Triase Kemitraan & Agen Reservasi**: Portal Publik tanpa login (`/portal`), ekstraksi tiket kemitraan, penguncian meja transaksional anti *double-booking*, dan kalender/okupansi slot per jam.
- **Audit Log Permanen (Read-Only)**: Tanpa route `PUT`/`PATCH`/`DELETE`, menampilkan SLA (`< 60 detik`), durasi eksekusi (`execution_ms`), dan inspektor JSON.
- **Adapter Layanan AI + Graceful Degradation**: Pola `App\Contracts\AiServiceInterface` dengan `MockAiService` (aktif sekarang) dan `HttpAiService` (siap memanggil FastAPI eksternal tanpa HTTP 500 bila timeout/429/503).

### Masih Menggunakan `MockAiService` (Di Luar Cakupan Web)
Saat `AI_DRIVER=mock`, komponen berikut mengembalikan data deterministik dari database/mock lokal sembari menunggu layanan rekan tim (Python/FastAPI/LangGraph/N-HiTS/StatsForecast/LightGBM):
- Eksekusi model peramalan aktual (`POST /api/v1/forecast/trigger` & `GET /api/v1/forecast/latest`).
- Pemindaian proaktif berbasis LLM/agent graph (`POST /api/v1/ops/proactive-check`).
- Evaluasi & *fit score* LLM untuk ajuan kemitraan (`POST /api/v1/partnerships/evaluate`).
- Pemrosesan bahasa alami percakapan reservasi (`POST /api/v1/reservations/chat-turn`).
- Resume `interrupt()` LangGraph & penulisan memori jangka panjang sisi AI (`POST /api/v1/proposals/resume`).

> **Catatan Konfigurasi Non-Rahasia (`.env`)**:
> `APP_URL=http://localhost:8000` | `APP_DEMO_MODE=true` | `AI_DRIVER=mock` | `AI_BASE_URL=http://127.0.0.1:8001` | `AI_TIMEOUT=8` | `DB_CONNECTION=pgsql` | `DB_HOST=127.0.0.1:5432` | `DB_DATABASE=brise` | `CACHE_STORE=database` | `SESSION_DRIVER=database` | `QUEUE_CONNECTION=database`.

---

## 2. Tech Stack Lengkap (Aktual dari Repo)

| Lapisan | Teknologi & Versi Eksak | Sumber |
|---|---|---|
| Runtime PHP | `PHP 8.4.29` (constraint: `^8.3`) | `php -v`, `composer.json` |
| Backend Framework | `laravel/framework: v13.48.0` (`^13.17`) | `composer.lock` |
| REPL / CLI Tools | `laravel/tinker: v3.2.0` (`^3.0`) | `composer.lock` |
| Testing | `phpunit/phpunit: 12.5.50` (`^12.5.12`), `mockery/mockery: 1.6.15`, `fakerphp/faker: v1.24.1` | `composer.lock` |
| Dev Quality Tools | `laravel/pint: v1.33.0`, `laravel/pail: v1.3.0`, `laravel/pao: v1.1.6`, `nunomaduro/collision: v8.9.6` | `composer.lock` |
| CSS & Build | `tailwindcss: 4.3.5`, `@tailwindcss/vite: 4.3.5`, `vite: 8.4.4`, `laravel-vite-plugin: 3.2.1` | `node_modules/*/package.json` |
| Interaktivitas & Grafik | `alpinejs: 3.17.6`, `chart.js: 4.6.3` (Blade, tanpa jQuery/Bootstrap) | `node_modules/*/package.json` |
| Script Runner | `concurrently: 10.1.0` | `node_modules/*/package.json` |
| Database | `PostgreSQL 18.7` (24 tabel, `2.59 MB`, source of truth = Laravel migrations) | `php artisan db:show` |
| Docker Services | `postgres:18-alpine` (`5432`), `redis:8-alpine` (`6379`), `php:8.4-cli` (`8000`), `ai-service` profile `ai` (`8001`) | `docker-compose.yml` |

> **Info Env Docker:** `config/services.php` membaca `AI_SERVICE_URL` dengan fallback ke `AI_BASE_URL`, jadi keduanya kompatibel antara `.env` lokal (`AI_BASE_URL`) dan `docker-compose.yml` (`AI_SERVICE_URL`).

---

## 3. Akun Demo & Cara Mulai Cepat

### Akun Hasil Seeder (`database/seeders/UserAndTableSeeder.php`)

| Peran | Nama | Email | Password | Hak Akses Utama |
|---|---|---|---|---|
| **Owner** | Raka Pratama (Owner) | `owner@brise.id` | `password` | Akses penuh, satu-satunya yang boleh Approve/Edit/Reject **Tingkat 3** (PO, keputusan final kemitraan, eskalasi Reliability Gate). |
| **Store Manager** | Nadia Kusuma (Store Manager) | `manager@brise.id` | `password` | Operasional BI, persetujuan **Tingkat 2** (promo, klarifikasi awal mitra, reservasi 7–15 org). **Ditolak 403** untuk aksi Tingkat 3. |
| **Publik (Tamu)** | *(tanpa login)* | — | — | Hanya `/portal`, `/portal/kemitraan`, dan `/portal/reservasi`. Tidak ada akses ke stok, omzet, pemasok, atau proposal internal. |

### Perintah PowerShell untuk Menjalankan Aplikasi Lokal

```powershell
# 1. Jalankan server Laravel lokal (PostgreSQL sudah aktif di 127.0.0.1:5432)
php artisan serve --port=8000

# 2. (Opsional) Jika nanti mengubah CSS/JS, build ulang aset frontend:
# npm run build
```

> **Jangan jalankan `migrate:fresh` saat data demo sedang dipakai.** Jika setelah meeting ingin mereset data demo ke kondisi awal:
> ```powershell
> php artisan migrate:fresh --seed
> ```

### Data Seeder yang Sudah Tersedia di Database
- **Pengguna**: 2 (`owner@brise.id`, `manager@brise.id`)
- **Meja**: 9 (`IN-01` s.d. `IN-04`, `OUT-01` s.d. `OUT-03`, `MC-01` kap. 10, `MC-02` VIP kap. 16)
- **Bahan Baku / Menu / Pemasok**: 16 bahan, 14 menu, 4 pemasok
- **Penjualan Historis**: 2.173 transaksi
- **Peramalan**: 1 run (`FCR-20261218-001`, 14 hari) — bahan **Sirup Vanila Racikan** (`ING-VNL-07`) sengaja berstatus `low_confidence`
- **Antrean Proposal HITL**: 6 total (**4 `pending_approval`**):
  - `PRP-202612-001` — PO Susu Segar Pasteurisasi 30 L (`tier: 3`, `high_confidence`)
  - `PRP-202612-002` — PO Sirup Vanila Racikan (`tier: 3`, `low_confidence`, eskalasi Reliability Gate)
  - `PRP-202612-003` — Draf Promo Bundling "Morning Croissant + Americano" (`tier: 2`, margin 56.2%)
  - `PRP-202612-004` — Balasan Klarifikasi Awal KFIJ (`tier: 2`)
  - `PRP-202612-005` — Reservasi otomatis `RSV-BRS101` (`executed`)
  - `PRP-202612-006` — Draf Diskon 40% Vanilla Oat Latte (`rejected`, tersimpan di `agent_memories`)
- **Kemitraan**: 2 (`PRT-202612-001` KFIJ, `PRT-202612-002` BEM FE UNEJ)
- **Reservasi**: 3 (`RSV-BRS101` 4 org confirmed, `RSV-BRS102` 9 org pending, `RSV-BRS103` 14 org VIP pending)
- **Audit Log & Memori**: 3 `agent_audit_logs`, 3 `agent_memories`

---

## 4. Peta URL / Route Penting (47 Route Terdaftar)

| Modul | Method | URL | Nama Route / Fungsi |
|---|---|---|---|
| **Portal Publik** | `GET` | `/portal` | Beranda tamu (tanpa login) |
| | `GET` / `POST` | `/portal/kemitraan` | Form & submit Ajuan Kemitraan/Acara |
| | `GET` | `/portal/reservasi` | Antarmuka chat Agen Reservasi |
| | `POST` | `/portal/reservasi/chat` | API chat/cek ketersediaan/konfirmasi reservasi |
| **Auth & Demo Switcher** | `GET` / `POST` | `/login` | Halaman login + tombol *Quick Demo Switcher* (`APP_DEMO_MODE=true`) |
| | `POST` | `/demo-switch` | Ganti peran cepat Owner ↔ Store Manager |
| | `POST` | `/logout` | Keluar sesi |
| **Dasbor BI** | `GET` | `/` → `/dashboard` | Dasbor BI utama (KPI, grafik omzet, stok kritis) |
| **Peramalan** | `GET` | `/forecasts` | Grafik kuantil `q10`–`q90`, tabel ROP, riwayat run |
| | `POST` | `/forecasts/run` | Trigger peramalan terbaru |
| **Pusat Persetujuan HITL** | `GET` | `/approvals` | Antrean proposal terpadu + panel detail kanan |
| | `POST` | `/approvals/scan` | Pemicu Agen Operasi Proaktif |
| | `POST` | `/approvals/{proposal}/approve` | Approve 1 klik |
| | `PATCH` | `/approvals/{proposal}/edit-approve` | Edit & Approve (validasi plafon PO / margin promo) |
| | `POST` | `/approvals/{proposal}/reject` | Reject (wajib `rejection_reason` → `agent_memories`) |
| | `GET` | `/approvals/{proposal}/po-print` | Cetak / unduh draf PO yang sudah disetujui |
| **Kemitraan (Internal)** | `GET` | `/partnerships` | Daftar & *Fit Score* ajuan kemitraan |
| | `POST` | `/partnerships/{partnershipInquiry}/clarification` | Kirim balasan klarifikasi (Tingkat 2) |
| | `POST` | `/partnerships/{partnershipInquiry}/decide` | Keputusan final & kunci ruang (Tingkat 3 — khusus Owner) |
| **Reservasi (Internal)** | `GET` | `/reservations` | Grid okupansi slot per jam & daftar reservasi |
| | `POST` | `/reservations/{reservation}/confirm` | Konfirmasi reservasi |
| | `POST` | `/reservations/{reservation}/escalate` | Eskalasi ke Store Manager |
| | `POST` | `/reservations/{reservation}/reject` | Tolak reservasi (wajib alasan) |
| **Audit Log** | `GET` | `/audit-logs` | Jejak audit permanen (*read-only*, inspektor JSON) |
| **Master Data** | `GET`/`POST`/`PUT`/`DELETE` | `/master/menus` | Menu & Resep BOM (`/master/menus/{menuItem}/bom`) |
| | `GET`/`POST`/`PUT`/`DELETE` | `/master/ingredients` | Bahan Baku & Mutasi Stok (`/master/ingredients/{ingredient}/movements`) |
| | `GET`/`POST`/`PUT`/`DELETE` | `/master/suppliers` | Pemasok |
| | `GET`/`POST`/`DELETE` | `/master/sales` | Penjualan Harian |
| | `GET`/`PUT` | `/master/business-rules` | Aturan Bisnis / Guardrail |

---

## 5. Skenario Live Demo & Pengujian (10–15 Menit)

> **Urutan Disarankan Saat Share Screen:** Buka **`http://localhost:8000/login`** terlebih dahulu, lalu ikuti langkah 1–7 di bawah ini.

### Langkah 1 — Login, Dasbor BI & Peramalan (*Forecast Reliability Gate*) (±2 menit)
1. Buka `http://localhost:8000/login`, klik tombol **`Masuk sebagai Owner`**.
2. Di **`/dashboard`**, tunjukkan 4 kartu KPI (**Proyeksi Omzet**, **Bahan Baku Kritis**, **Antrean Persetujuan**, **Status Agen & Latensi** `MOCK`), grafik **Omzet Historis vs Prediksi 14 Hari** (`q10`–`q90`), dan **Panel Stok Kritis & Mudah Rusak**.
3. Klik **`Detail Peramalan →`** (atau menu sidebar **`Peramalan Stok & Omzet`** → `/forecasts`).
4. Di tabel **Perbandingan ROP, Stok Saat Ini & Kebutuhan Harian Prediksi**, tunjuk baris **Sirup Vanila Racikan** (`ING-VNL-07`) yang memiliki badge merah **`Keyakinan Rendah (Reliability Gate)`**.
5. Klik nama **`Sirup Vanila Racikan`** untuk menampilkan kurva kuantil dengan rentang `q10`–`q90` yang lebar.

### Langkah 2 — Pemicu Agen Operasi Proaktif & Pusat Persetujuan HITL (±2 menit)
1. Klik menu sidebar **`Pusat Persetujuan`** (`/approvals`).
2. Tunjukkan ringkasan guardrail aktif: Plafon PO **Rp 15.000.000**, Margin Promo Min. **35,0%**.
3. Klik tombol **`Pindai Stok & Omzet (Simulasi Agen)`** di kanan atas untuk memicu `POST /approvals/scan` via `MockAiService`.
4. Klik kartu **`PRP-202612-002`** (*Penerbitan PO Sirup Vanila Racikan (Dieskalasi Gate)*) — tunjukkan badge **`Tingkat 3`** dan **`Low Confidence (Gate)`**.

### Langkah 3 — Uji Negatif RBAC: Store Manager Diblokir di Tingkat 3 (±2 menit)
1. Di topbar kanan atas, klik tombol **`Ganti ke Manager`** (Quick Demo Switcher).
2. Masih di `/approvals`, klik **`PRP-202612-001`** atau **`PRP-202612-002`** (PO Tingkat 3).
   - **Hasil yang diharapkan:** Muncul banner merah **`Memerlukan Persetujuan Owner (Hard-Gate Tingkat 3)`** dan tombol `Approve` / `Edit & Approve` / `Reject` tidak ditampilkan.
3. Klik menu **`Triase Kemitraan`** (`/partnerships`) — tunjukkan bagian **Keputusan Final Kerja Sama & Penguncian Ruang (Tingkat 3 — Khusus Owner)** berlabel **`Dikunci: Hanya Owner`**, sementara draf klarifikasi Tingkat 2 tetap bisa diproses.
4. *(Penjelasan teknis ke tim)*: Proteksi tidak hanya di UI — jika Store Manager memaksa request `POST /approvals/{id}/approve`, `PATCH /approvals/{id}/edit-approve`, `POST /approvals/{id}/reject`, atau `POST /partnerships/{id}/decide`, `AgentActionProposalPolicy::decide()` dan `PartnershipInquiryPolicy` langsung membalas **HTTP 403 Forbidden** (sudah dibuktikan di `StageFiveTest::test_1_rbac_and_hard_gate_tier_3_enforced`).

### Langkah 4 — Kembali ke Owner: Edit & Approve PO + Reject Wajib Alasan (±2,5 menit)
1. Klik **`Ganti ke Owner`** di topbar kanan atas.
2. Kembali ke `/approvals`, pilih **`PRP-202612-001`** (*PO Susu Segar Pasteurisasi 30 Liter*):
   - Klik **`Edit & Approve`**.
   - Ubah quantity dari `30000` menjadi `25000` (ml).
   - Isi **Catatan Perubahan (Opsional)**: `Disesuaikan dengan kapasitas chiller minggu ini`.
   - Klik **`Simpan Perubahan & Setujui`**.
   - *(Opsional)* Setelah status menjadi `executed`, klik **`Cetak / Unduh Draf PO`** (`/approvals/{id}/po-print`).
3. Pilih **`PRP-202612-003`** (*Draf Promo Bundling "Morning Croissant + Americano"*):
   - Klik **`Reject`**.
   - Coba klik **`Konfirmasi Tolak Usulan`** dalam keadaan kosong → browser/validasi menolak (wajib diisi, min. 5 karakter).
   - Ketik **Alasan Penolakan**: `Fokus promo akhir pekan untuk menu minuman dingin saja karena stok croissant terbatas.`
   - Klik **`Konfirmasi Tolak Usulan`**.
   - Jelaskan bahwa alasan ini disimpan ke `agent_action_proposals.rejection_reason` **dan** tabel `agent_memories` (`category: rejection_reason`).

### Langkah 5 — Audit Log Read-Only & SLA (±1 menit)
1. Klik menu sidebar **`Audit Log Permanen`** (`/audit-logs`).
2. Tunjukkan badge **`Mode Hanya Baca (Immutable)`**, kartu **Kepatuhan SLA (< 60 detik)**, serta log baru dari langkah 2 dan 4.
3. Klik tombol **`Inspeksi JSON`** pada salah satu baris untuk menampilkan `Input Summary` dan `Output Summary`.

### Langkah 6 — Portal Publik (Tanpa Login): Kemitraan & Agen Reservasi (±3 menit)
Buka jendela *Incognito* (atau klik **`Portal Publik`** di sidebar) → `http://localhost:8000/portal`.

#### 6A. Ajuan Kemitraan (`/portal/kemitraan`)
1. Klik **`Ajukan Kemitraan / Acara`**.
2. Isi contoh data:
   - Nama Organisasi / Komunitas: `Komunitas Kopi & Buku Jember`
   - Nama Penanggung Jawab: `Rina Kartika`
   - Nomor WhatsApp / Telepon: `081234567890`
   - Email Kontak: `rina@kopibuku.id`
   - Judul Acara: `Bedah Buku & Seduh Sore`
   - Jenis Acara: `Workshop / Kelas`
   - Estimasi Jumlah Peserta: `25`
   - Estimasi Anggaran: `2000000`
   - Deskripsi Lengkap: `Diskusi buku 2 jam di Meeting Corner VIP dengan paket kopi & snack.`
3. Klik **`Kirim Ajuan Kemitraan`** → tunjukkan banner **`Tiket Diterima`** dengan nomor tiket (`PRT-...`) dan waktu respons **`< 30 dtk`**.

#### 6B. Agen Reservasi Meja (`/portal/reservasi`) — Boundary `party_size` & Anti Double-Booking
Gunakan panel kanan **Detail Pemesanan** (tanggal = besok, jam = `19:00`, durasi `2 Jam`):
1. **Boundary `party_size = 6` (Auto-Confirm, Tingkat 1)**:
   - Jumlah Orang: `6`, Area Pilihan: `Outdoor (Teras/Taman)`, uncheck `Tamu VIP / Khusus`.
   - Nama: `Dian Saputra`, No. WA: `081200000006`.
   - Klik **`Konfirmasi Reservasi`** → status hijau **`Terkonfirmasi Otomatis`**, **`Tingkat 1`**, dapat kode `RSV-...`.
2. **Boundary `party_size = 10` (rentang 7–15 → Pending Approval, Tingkat 2)**:
   - Jumlah Orang: `10`, Area Pilihan: `Meeting Corner`, uncheck VIP.
   - Nama: `Tim Desain Unet`, No. WA: `081200000010`, Jam: `13:00`.
   - Klik **`Konfirmasi Reservasi`** → status kuning **`Menunggu Persetujuan Manager`**, **`Tingkat 2`**.
3. **Boundary `party_size = 18` atau VIP (`> 15` / VIP → Escalated)**:
   - Jumlah Orang: `18` (atau centang **`Tamu VIP / Khusus`**), Jam: `16:00`.
   - Nama: `Rombongan Himpunan`, No. WA: `081200000018`.
   - Klik **`Konfirmasi Reservasi`** → status ungu **`Dieskalasi ke Store Manager`**.
4. **Uji Anti Double-Booking (Jadwal Bentrok)**:
   - Pilih tanggal & jam yang **sama persis** dengan booking #1 (besok `19:00`, durasi `2 Jam`, `6` orang, klik meja yang sama jika muncul di chat atau isi area sama).
   - Klik **`Konfirmasi Reservasi`** → sistem menolak bentrok jadwal dan menawarkan slot alternatif tanpa membuat duplikat. *(Verifikasi transaksi `lockForUpdate()` juga tercakup di `StageFiveTest::test_3`.)*

### Langkah 7 — Bukti Pengujian Otomatis (`php artisan test`) (±1 menit)
Jalankan di terminal PowerShell saat share screen:
```powershell
php artisan test
```
Output aktual (terverifikasi 19 Des 2026):
```json
{"tool":"phpunit","result":"passed","tests":28,"passed":28,"assertions":256,"duration_ms":15248}
```

---

## 6. Poin Handoff untuk Rekan Tim (Integrasi AI, QA & Deployment)

### Ringkasan Kontrak REST (`docs/API_CONTRACT.md`)
- **Base URL**: `AI_BASE_URL` / `AI_SERVICE_URL` (contoh lokal: `http://127.0.0.1:8001`; Docker: `http://ai-service:8001`).
- **Header Wajib**:
  ```http
  Authorization: Bearer <AI_SERVICE_TOKEN>
  Accept: application/json
  Content-Type: application/json
  ```
- **Timeout**: `AI_TIMEOUT=8` detik (connect timeout disarankan maks. 4 detik).

| # | Method & Endpoint | Fungsi |
|---|---|---|
| 1 | `GET /api/v1/health` | Cek status layanan AI & model yang dimuat |
| 2 | `POST /api/v1/forecast/trigger` | Picu eksekusi N-HiTS / StatsForecast / LightGBM (`horizon_days`, `ingredient_ids`) |
| 3 | `GET /api/v1/forecast/latest?run_code=...` | Ambil hasil `q10`/`q50`/`q90`, `wape`, `mae`, `rop_suggested`, `confidence_status` |
| 4 | `POST /api/v1/ops/proactive-check` | Pemindaian ROP & pembuatan draf PO/Promo (`is_escalated_by_gate`) |
| 5 | `POST /api/v1/partnerships/evaluate` | Ekstraksi parameter ajuan mitra, `fit_score`, & `draft_reply` |
| 6 | `POST /api/v1/reservations/chat-turn` | Satu giliran percakapan reservasi & `recommended_tier` |
| 7 | `POST /api/v1/proposals/resume` | **Resume `interrupt()` LangGraph** setelah keputusan HITL (`decision`: `approve` \| `edit` \| `reject`, `edited_payload`, `rejection_reason`, `decided_by_user_id`) |

### Kode Error Standar & Failover
| HTTP Status | Kode Error | Perilaku Laravel (`HttpAiService`) |
|---|---|---|
| `401` / `403` | `UNAUTHORIZED_SERVICE_TOKEN` | Log warning, fallback DB + `ai_connected: false` |
| `422` | `VALIDATION_ERROR` | Log warning, kembalikan fallback terstruktur |
| `429` | `AI_RATE_LIMITED` | **Tanpa HTTP 500** — tampilkan data DB terakhir + banner *"Layanan AI sedang tidak terhubung"* |
| `503` / Timeout | `AI_SERVICE_UNAVAILABLE` | **Tanpa HTTP 500** — gunakan data historis/forecast terakhir di PostgreSQL + `fallback_used: true` |

### Daftar Kesepakatan yang Perlu Diputuskan Malam Ini
1. **API Contract Final**: Konfirmasi path, struktur payload JSON, `AI_SERVICE_TOKEN`, dan mekanisme resume `interrupt()` pada `POST /api/v1/proposals/resume` antara Laravel dan FastAPI/LangGraph.
2. **Feedback UI/UX & Pengujian Blackbox / SUS**: Kumpulkan catatan tim terkait keterbacaan tabel ROP, alur split-view Pusat Persetujuan, UX chat reservasi, serta jadwal uji *blackbox* dan kuesioner SUS.
3. **Rencana Deployment & Docker**: Konfirmasi apakah layanan AI rekan tim akan bergabung ke `docker-compose.yml` melalui `--profile ai` (folder `../brise-ai`) dan penyesuaian `.env` produksi (`APP_DEMO_MODE=false`, `AI_DRIVER=http`, Redis untuk cache/session/queue).
