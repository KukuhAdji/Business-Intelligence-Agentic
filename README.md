# BRISE-AI — Dataset & Persiapan Model N-HiTS

Direktori ini berisi pipeline pembangkitan, validasi, dan sinkronisasi **dataset sintetis terkalibrasi 2 tahun (730 hari)** untuk **BRISE Coffee Shop Jember**, yang dirancang 100% sinkron dengan skema PostgreSQL Laravel (`Business-Intelligence-Agentic`) dan kontrak API `docs/API_CONTRACT.md`.

---

## 1. Struktur File yang Dihasilkan

```text
brise-ai/
├── notebooks/
│   └── train_nhits_brise.ipynb     # Notebook training N-HiTS (preprocessing, FE, optimizer, early stopping, benchmark)
├── scripts/
│   ├── generate_brise_dataset.py   # Generator deterministik 730 hari + 14 hari future exog
│   ├── validate_dataset.py         # Audit integritas, rekonsiliasi BOM, & baseline backtest
│   └── sync_to_postgres.py         # Sinkronisasi 90 hari POS & stok ke PostgreSQL Laravel
└── data/
    ├── raw/
    │   ├── master_suppliers.csv        # 4 pemasok lokal Jember/Jatim (SUP-01..SUP-04)
    │   ├── master_ingredients.csv      # 16 bahan baku (ING-ARB-01..ING-ICE-16)
    │   ├── master_menu_items.csv       # 14 menu (MNU-01..MNU-14) + COGS & margin
    │   ├── master_recipe_bom.csv       # Resep BOM eksak (gram/ml/pcs)
    │   ├── calendar_jember.csv         # 744 hari kalender lokal + akademik UNEJ/Polije + cuaca
    │   ├── sales_transactions_90d.csv  # Transaksi POS granular 90 hari terakhir (siap DB)
    │   └── stock_movements_90d.csv     # Mutasi stok in/out/waste 90 hari terakhir (siap DB)
    └── processed/
        ├── daily_menu_sales.csv        # Penjualan harian 14 menu x 730 hari (10.220 baris)
        ├── nhits_revenue_panel.csv     # Format Nixtla: REV_TOTAL + 4 kategori omset (3.650 baris)
        ├── nhits_ingredients_panel.csv # Format Nixtla: 16 bahan baku hasil BOM (11.680 baris)
        ├── nhits_all_targets_panel.csv # Panel gabungan 22 seri: 5 omset + 16 bahan + 1 traffic
        ├── nhits_futr_exog_14d.csv     # Future exogenous covariates 14 hari ke depan (siap predict)
        ├── nhits_static_features.csv   # Static metadata per seri (perishable, lead time, cost)
        ├── hourly_traffic_profile.csv  # Profil okupansi per jam 08:00–21:00 (untuk agen reservasi)
        ├── sync_historical_90d.sql     # SQL transaksional siap impor ke DB PostgreSQL `brise`
        └── dataset_summary.json        # Ringkasan statistik, CV volatilitas, & tanggal anomali
```

---

## 2. Pola Multi-Frekuensi yang Ditanamkan (Khusus BRISE Jember)

Dataset dirancang agar mencerminkan karakteristik nyata kedai kopi dekat kampus (UNEJ & Polije Jember) sekaligus memanfaatkan keunggulan arsitektur **N-HiTS (Multi-Rate Input Pooling + Hierarchical Interpolation)**:

1. **Tren Organik 2 Tahun:** Pertumbuhan bertahap +14% selama 730 hari.
2. **Siklus Mingguan (High-Frequency):** Senin–Kamis stabil (~Rp 3,2 jt/hari), lonjakan Jumat malam (komunitas mahasiswa UNEJ), puncak Sabtu–Minggu (~Rp 5,1 jt/hari, rasio ~1,57x).
3. **Siklus Bulanan (*Payday*):** Kenaikan +13% di awal/akhir bulan (tgl 25–5) dan penurunan -7% di pertengahan bulan ("tanggal tua" tgl 16–22).
4. **Kalender Akademik Kampus Jember:**
   - `is_exam_week` (UTS/UAS): lonjakan kopi & pastry untuk belajar malam.
   - `is_graduation_ospek` (Wisuda / PKKMB Agustus & November): lonjakan kunjungan rombongan.
   - `is_semester_break` (Libur semester Jan & Jul–Agu): penurunan kunjungan mahasiswa.
5. **Kalender Nasional & Musim Tropis Jember:** Hari libur nasional Indonesia 2024–2027, pola **Ramadan** (bergeser ke jam ngabuburit/bukber 17:00–21:00), **Lebaran**, **Nataru**, curah hujan monsun (`rain_mm`), suhu harian (`avg_temp_c`), `promo_flag`, dan `local_event_flag`.
6. **Sinyal Organik untuk *Forecast Reliability Gate*:** Menu `MNU-05` (*Vanilla Oat Latte*) memiliki pola permintaan *bursty/intermittent* yang terkonversi via BOM ke `ING-VNL-07` (*Sirup Vanila Racikan*), sehingga interval kuantil `q10–q90` melebar secara alami dan memicu status `low_confidence` tanpa *hardcode*.
7. **Episode Anomali Penurunan Omset:** 3 episode gangguan operasional singkat (`is_anomaly_dip = 1`, misal badai/perbaikan jalan Jl. Kalimantan) untuk menguji fitur *Anomaly Detection*.

---

## 3. Cara Menjalankan Ulang Generator & Validasi

```powershell
# Generate ulang (bisa ubah --end-date agar selalu pas dengan tanggal demo lomba)
python .\brise-ai\scripts\generate_brise_dataset.py --days 730 --horizon 14 --end-date 2026-12-25 --tx-days 90

# Jika ingin mengekspor transaksi POS granular penuh 730 hari (~100rb baris):
# python .\brise-ai\scripts\generate_brise_dataset.py --days 730 --full-tx

# Jalankan audit validasi (rekonsiliasi BOM 0.000 + rolling-origin backtest baseline)
python .\brise-ai\scripts\validate_dataset.py
```

---

## 4. Quickstart Melatih Model N-HiTS (`NeuralForecast`)

Pasang pustaka Python terlebih dahulu di virtual environment Anda:

```powershell
pip install neuralforecast statsforecast pandas numpy scikit-learn
```

Contoh skrip minimal untuk melatih **N-HiTS Quantile (`q10`, `q50`, `q90`)** dengan *future exogenous covariates* dan *rolling-origin cross-validation*:

```python
import pandas as pd
from neuralforecast import NeuralForecast
from neuralforecast.models import NHITS
from neuralforecast.losses.pytorch import MQLoss

# 1. Load panel omset & bahan baku (atau pisahkan nhits_revenue_panel.csv & nhits_ingredients_panel.csv)
df = pd.read_csv("brise-ai/data/processed/nhits_all_targets_panel.csv", parse_dates=["ds"])
futr_df = pd.read_csv("brise-ai/data/processed/nhits_futr_exog_14d.csv", parse_dates=["ds"])
stat_df = pd.read_csv("brise-ai/data/processed/nhits_static_features.csv")

futr_exog_cols = [
    "dow_sin", "dow_cos", "month_sin", "month_cos",
    "is_weekend", "is_friday", "is_saturday", "is_sunday",
    "is_payday", "is_midmonth_dip", "is_national_holiday", "is_nataru",
    "is_ramadan", "is_lebaran", "is_campus_active", "is_exam_week",
    "is_semester_break", "is_graduation_ospek", "promo_flag", "local_event_flag",
]
hist_exog_cols = ["rain_mm", "is_heavy_rain", "avg_temp_c", "promo_discount_pct", "event_pax"]

# 2. Konfigurasi N-HiTS Multi-Quantile (q10, q50, q90) sesuai API_CONTRACT.md
model = NHITS(
    h=14,
    input_size=56,                      # 8 minggu lookback
    loss=MQLoss(quantiles=[0.1, 0.5, 0.9]),
    n_pool_kernel_size=[7, 2, 1],       # Multi-rate pooling: mingguan, 2-harian, harian
    n_freq_downsample=[7, 2, 1],        # Hierarchical interpolation multi-skala
    futr_exog_list=futr_exog_cols,
    hist_exog_list=hist_exog_cols,
    scaler_type="robust",
    max_steps=800,
    learning_rate=1e-3,
    random_seed=42,
)

nf = NeuralForecast(models=[model], freq="D")

# 3. Rolling-origin backtesting (4 window x 14 hari = 56 hari uji)
cv_df = nf.cross_validation(df=df, n_windows=4, step_size=14)
print(cv_df.head())

# 4. Fit penuh & prediksi 14 hari ke depan
nf.fit(df=df)
fcst_df = nf.predict(futr_df=futr_df)
# Kolom output: NHITS-lo-80 (atau NHITS-q0.1), NHITS-median (q50), NHITS-hi-80 (q90)
print(fcst_df.head())
```

### Aturan Penentuan *Forecast Reliability Gate* & `rop_suggested`

Sesuai `docs/API_CONTRACT.md`:
- **Relative Uncertainty Width:** `rel_width = (q90 - q10) / max(q50, 1e-6)`
  - `high_confidence`: `rel_width <= 0.45` dan WAPE backtest seri `< 0.15`
  - `medium_confidence`: `0.45 < rel_width <= 0.75`
  - `low_confidence`: `rel_width > 0.75` atau WAPE seri `>= 0.25` (otomatis menaikkan tier persetujuan di Laravel!)
- **Saran Reorder Point (`rop_suggested`):**
  - `rop_suggested = sum(q50 selama lead_time_days) + safety_stock`
  - dengan `safety_stock = sum((q90 - q50) selama lead_time_days)` (langsung memanfaatkan kuantil atas N-HiTS!).

---

## 5. Sinkronisasi Data Historis 90 Hari ke PostgreSQL Laravel

Agar grafik historis 14 hari di `/dashboard` memiliki skala yang **100% menyambung mulus** dengan hasil prediksi N-HiTS (~Rp 3,2jt–5,1jt/hari), jalankan salah satu cara berikut:

```powershell
# Cek statistik tanpa mengubah DB
python .\brise-ai\scripts\sync_to_postgres.py --dry-run

# Export ulang file SQL transaksional (aman untuk semua environment)
python .\brise-ai\scripts\sync_to_postgres.py --export-sql

# Cara A — Eksekusi via psql lokal:
psql -U postgres -d brise -f .\brise-ai\data\processed\sync_historical_90d.sql

# Cara B — Eksekusi via Docker Compose (dari folder Business-Intelligence-Agentic):
Get-Content ..\brise-ai\data\processed\sync_historical_90d.sql | docker compose exec -T postgres psql -U postgres -d brise

# Cara C — Eksekusi langsung via Python (jika psycopg / psycopg2 sudah terpasang):
python .\brise-ai\scripts\sync_to_postgres.py --apply-db
```

> **Aman untuk demo:** skrip ini **hanya** memperbarui `sales_transactions`, `stock_movements`, dan snapshot `ingredients.current_stock` dalam satu transaksi (`BEGIN ... COMMIT`). Data akun demo, meja, reservasi, kemitraan, proposal HITL, audit log, dan memori agen tidak diubah.
