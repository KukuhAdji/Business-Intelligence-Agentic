# BRISE-Agent BI (Web Full-Stack)

Aplikasi web Business Intelligence & operasional untuk **BRISE Coffee Shop Jember** (Tech League 2026 — Tim Rembo Tok Dalang). Dibangun dengan **Laravel 13**, **PostgreSQL 18**, **Blade + Alpine.js + Tailwind CSS v4 + Chart.js**, serta integrasi terpisah ke layanan AI FastAPI melalui `App\Contracts\AiServiceInterface`.

---

## Fitur Utama

1. **Dasbor BI & Monitoring Stok Kritis**: Grafik historis omzet 14 hari + peramalan `q10 / q50 / q90`, kartu proyeksi 7/14 hari, daftar bahan baku di bawah ROP, dan banner status koneksi layanan AI.
2. **Peramalan Stok & Omzet (`/forecasts`)**: Visualisasi *fan chart* quantile, tabel perbandingan kebutuhan bahan baku, serta *Forecast Reliability Gate* (`low_confidence` otomatis menaikkan tingkat persetujuan).
3. **Pusat Persetujuan HITL & Agen Operasi Proaktif (`/approvals`)**:
   - **Tingkat 1**: Otomatis (catat ke `agent_audit_logs`).
   - **Tingkat 2**: Antrean persetujuan 1 klik oleh Store Manager / Owner (draf promo dengan guardrail `min_promo_margin_pct`, reservasi 7–15 orang, klarifikasi kemitraan).
   - **Tingkat 3 (Hard-Gate)**: Hanya **Owner** yang dapat Approve/Edit/Reject PO (dengan guardrail `plafon_po_idr`) & keputusan final kemitraan. Penolakan wajib disertai `rejection_reason` yang disimpan ke `agent_memories`.
4. **Portal Publik (`/portal`)**: Form Ajuan Kemitraan (`/portal/kemitraan`) dan Asisten Reservasi Meja (`/portal/reservasi`) dengan penguncian `DB::transaction()` + `lockForUpdate()` anti double-booking.
5. **Audit Log Permanen (`/audit-logs`)**: *Read-only*, immutable (tanpa rute edit/hapus), mencatat aktor, tier, status, waktu eksekusi (`execution_ms`), dan timestamp (`created_at`).

---

| Peran | Email | Kata Sandi Awal | Halaman Awal |
| --- | --- | --- | --- |
| Pemilik (Owner) | `owner@brise-jember.id` | `BriseOwner#2026!` | `/owner/dashboard` |
| Manager | `manager@brise-jember.id` | `BriseManager#2026!` | `/manager/dashboard` |
| User Umum | Daftar mandiri di `/register` | Sesuai input pengguna | `/aktivitas-saya` |

## Prasyarat Setup Lokal

Pastikan terpasang di sistem Anda (Windows PowerShell, macOS, atau Linux):
- **PHP 8.3+** (dengan ekstensi `pdo_pgsql` / `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`)
- **Composer 2.x**
- **Node.js 20+ & npm**
- **PostgreSQL 18** (atau jalankan via Docker Compose di bawah; untuk mode dev cepat dapat menggunakan SQLite)
- **Redis 8** (opsional saat dev lokal; default `.env.example` menggunakan `database` driver untuk session/cache/queue)

---

## Langkah Setup Lokal (Cross-Platform)

Jalankan perintah berikut dari root direktori proyek (`brise`):

1. **Install dependensi PHP & Node.js**:
   ```powershell
   composer install
   npm install
   ```

2. **Salin file `.env` dan generate application key**:
   - **Windows (PowerShell)**:
     ```powershell
     Copy-Item .env.example .env
     php artisan key:generate
     ```
   - **macOS / Linux**:
     ```sh
     cp .env.example .env
     php artisan key:generate
     ```

3. **Konfigurasi Database di `.env`**:
   Sesuaikan `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` dengan instance PostgreSQL lokal Anda (atau jalankan `docker compose up -d postgres redis`).

4. **Jalankan Migrasi & Seeder Data Demo**:
   ```powershell
   php artisan migrate --seed
   ```
   Seeder akan mengisi akun **Owner** (`owner@brise.id`), **Store Manager** (`manager@brise.id`), data master menu/bahan baku/pemasok, transaksi historis, hasil peramalan awal, dan proposal contoh.

5. **Build Aset Frontend (Tailwind CSS v4 & Vite)**:
   ```powershell
   npm run build
   ```
   *(Untuk mode development dengan hot-reload, jalankan `npm run dev` di terminal terpisah.)*

6. **Jalankan Server Aplikasi**:
   ```powershell
   php artisan serve
   ```
   Buka `http://localhost:8000` di browser.

---

## Variabel `.env` Penting

| Variabel | Default | Keterangan |
| :--- | :--- | :--- |
| `AI_DRIVER` | `mock` | `mock` menggunakan `MockAiService` deterministik; `http` memanggil FastAPI melalui `HttpAiService` dengan *graceful degradation*. |
| `AI_SERVICE_URL` | `http://127.0.0.1:8001` | Base URL layanan FastAPI AI (misal `http://ai-service:8001` di jaringan Docker). |
| `AI_SERVICE_TOKEN` | `change-me-in-production` | Bearer token otentikasi service-to-service ke FastAPI. |
| `AI_TIMEOUT` | `8` | Batas timeout request HTTP ke layanan AI (dalam detik, 3–10 detik). |
| `APP_DEMO_MODE` | `true` | Mengaktifkan *Quick Demo Switcher* (Owner / Store Manager) di header untuk mempermudah penjurian sambil tetap menegakkan Policy backend secara ketat. Set `false` di produksi. |

---

## Integrasi Docker Compose (Laravel + PostgreSQL + Redis + FastAPI)

File `docker-compose.yml` telah disiapkan untuk menjalankan database, cache, aplikasi web, serta terhubung dengan container FastAPI rekan tim pada jaringan `brise-net`.

1. **Menjalankan PostgreSQL & Redis saja (untuk dev lokal)**:
   ```powershell
   docker compose up -d postgres redis
   ```

2. **Menjalankan Stack Web + PostgreSQL + Redis + FastAPI AI**:
   Pastikan repositori/image FastAPI rekan tim tersedia (default build context `../brise-ai` atau variabel `AI_IMAGE`), lalu jalankan:
   ```powershell
   docker compose --profile ai up -d
   ```
   Atur pada `.env`:
   ```dotenv
   AI_DRIVER=http
   AI_SERVICE_URL=http://ai-service:8001
   AI_SERVICE_TOKEN=token-rahasia-tim
   ```
   Jika layanan FastAPI offline, timeout, atau mengembalikan HTTP 429/503, `HttpAiService` otomatis melakukan *graceful degradation*: aplikasi tetap mengembalikan HTTP 200 dengan data historis/peramalan terakhir dari PostgreSQL dan menampilkan banner **"Layanan AI sedang tidak terhubung"**.

---

## Menjalankan Automated Test Suite

Jalankan seluruh pengujian PHPUnit (termasuk RBAC & Hard-Gate Tier 3, Boundary Value Analysis, Anti Double-Booking, Graceful Degradation, dan Audit Log Immutability):

```powershell
php artisan test
```
