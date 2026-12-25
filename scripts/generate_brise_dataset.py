#!/usr/bin/env python3
"""
Calibrated Synthetic Dataset Generator for BRISE-Agent BI (BRISE Coffee Shop Jember).

Generates 730 days (2 years) of realistic coffee shop time-series and operational data
strictly synchronized with the Laravel PostgreSQL schema:
  - 4 Suppliers (SUP-01 .. SUP-04)
  - 16 Ingredients (ING-ARB-01 .. ING-ICE-16)
  - 14 Menu Items (MNU-01 .. MNU-14)
  - Exact Recipe BOM mappings (gram / ml / pcs)

Outputs:
  data/raw/
    - master_suppliers.csv
    - master_ingredients.csv
    - master_menu_items.csv
    - master_recipe_bom.csv
    - calendar_jember.csv
    - sales_transactions_90d.csv (or full history with --full-tx)
    - stock_movements_90d.csv
  data/processed/
    - daily_menu_sales.csv
    - nhits_revenue_panel.csv
    - nhits_ingredients_panel.csv
    - nhits_all_targets_panel.csv
    - nhits_futr_exog_14d.csv
    - nhits_static_features.csv
    - hourly_traffic_profile.csv
    - dataset_summary.json
"""

from __future__ import annotations

import argparse
import json
import math
from dataclasses import dataclass
from datetime import date, datetime, timedelta
from pathlib import Path
from typing import Dict, List, Optional, Tuple

import numpy as np
import pandas as pd


# ---------------------------------------------------------------------------
# 1. Master Data (100% exact mirror of InventoryAndMenuSeeder.php)
# ---------------------------------------------------------------------------

SUPPLIERS: List[dict] = [
    {
        "code": "SUP-01",
        "name": "Koperasi Kopi Raung Jember",
        "contact_name": "Pak Hendro Wijaya",
        "phone": "081234560101",
        "email": "order@kopiraung.id",
        "lead_time_days": 2,
        "rating": 4.85,
    },
    {
        "code": "SUP-02",
        "name": "Susu Segar Nusantara Jember",
        "contact_name": "Ibu Sari Dewi",
        "phone": "081234560202",
        "email": "distribusi@susunusantara.id",
        "lead_time_days": 1,
        "rating": 4.70,
    },
    {
        "code": "SUP-03",
        "name": "Toko Bahan Kue & Sirup Harmoni",
        "contact_name": "Koh Budi Santoso",
        "phone": "081234560303",
        "email": "sales@harmonibahan.id",
        "lead_time_days": 2,
        "rating": 4.55,
    },
    {
        "code": "SUP-04",
        "name": "Kemasan Ramah Lingkungan Jatim",
        "contact_name": "Mbak Rina Kartika",
        "phone": "081234560404",
        "email": "cs@kemasanjatim.id",
        "lead_time_days": 4,
        "rating": 4.40,
    },
]

INGREDIENTS: List[dict] = [
    {"sku": "ING-ARB-01", "name": "Biji Kopi Arabika Ijen", "unit": "gram", "target_end_stock": 14500.0, "reorder_point": 6000.0, "unit_cost_idr": 240, "shelf_life_days": 180, "category": "non_perishable", "supplier_code": "SUP-01"},
    {"sku": "ING-RBS-02", "name": "Biji Kopi Robusta Jember", "unit": "gram", "target_end_stock": 9200.0, "reorder_point": 4000.0, "unit_cost_idr": 150, "shelf_life_days": 180, "category": "non_perishable", "supplier_code": "SUP-01"},
    {"sku": "ING-MLK-03", "name": "Susu Segar Pasteurisasi", "unit": "ml", "target_end_stock": 11500.0, "reorder_point": 15000.0, "unit_cost_idr": 22, "shelf_life_days": 5, "category": "perishable", "supplier_code": "SUP-02"},
    {"sku": "ING-OAT-04", "name": "Susu Oat Barista", "unit": "ml", "target_end_stock": 8400.0, "reorder_point": 5000.0, "unit_cost_idr": 42, "shelf_life_days": 30, "category": "perishable", "supplier_code": "SUP-02"},
    {"sku": "ING-ARN-05", "name": "Gula Aren Cair", "unit": "ml", "target_end_stock": 7500.0, "reorder_point": 3000.0, "unit_cost_idr": 35, "shelf_life_days": 90, "category": "non_perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-HZL-06", "name": "Sirup Hazelnut", "unit": "ml", "target_end_stock": 4200.0, "reorder_point": 2000.0, "unit_cost_idr": 110, "shelf_life_days": 180, "category": "non_perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-VNL-07", "name": "Sirup Vanila Racikan", "unit": "ml", "target_end_stock": 1800.0, "reorder_point": 2200.0, "unit_cost_idr": 85, "shelf_life_days": 14, "category": "perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-MTC-08", "name": "Bubuk Matcha Uji", "unit": "gram", "target_end_stock": 1600.0, "reorder_point": 700.0, "unit_cost_idr": 420, "shelf_life_days": 120, "category": "non_perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-CHC-09", "name": "Bubuk Cokelat Premium", "unit": "gram", "target_end_stock": 3200.0, "reorder_point": 1200.0, "unit_cost_idr": 180, "shelf_life_days": 150, "category": "non_perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-MNG-10", "name": "Puree Mangga Segar", "unit": "ml", "target_end_stock": 2800.0, "reorder_point": 2500.0, "unit_cost_idr": 48, "shelf_life_days": 4, "category": "perishable", "supplier_code": "SUP-02"},
    {"sku": "ING-LMN-11", "name": "Lemon Segar", "unit": "gram", "target_end_stock": 3500.0, "reorder_point": 1500.0, "unit_cost_idr": 30, "shelf_life_days": 7, "category": "perishable", "supplier_code": "SUP-02"},
    {"sku": "ING-MNT-12", "name": "Daun Mint Segar", "unit": "gram", "target_end_stock": 450.0, "reorder_point": 300.0, "unit_cost_idr": 60, "shelf_life_days": 4, "category": "perishable", "supplier_code": "SUP-02"},
    {"sku": "ING-CRS-13", "name": "Butter Croissant Frozen", "unit": "pcs", "target_end_stock": 38.0, "reorder_point": 25.0, "unit_cost_idr": 8500, "shelf_life_days": 14, "category": "perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-BRW-14", "name": "Brownies Panggang", "unit": "pcs", "target_end_stock": 24.0, "reorder_point": 15.0, "unit_cost_idr": 7200, "shelf_life_days": 5, "category": "perishable", "supplier_code": "SUP-03"},
    {"sku": "ING-CUP-15", "name": "Cup Plastik 16oz + Lid", "unit": "pcs", "target_end_stock": 650.0, "reorder_point": 400.0, "unit_cost_idr": 950, "shelf_life_days": None, "category": "non_perishable", "supplier_code": "SUP-04"},
    {"sku": "ING-ICE-16", "name": "Es Batu Kristal", "unit": "gram", "target_end_stock": 25000.0, "reorder_point": 15000.0, "unit_cost_idr": 3, "shelf_life_days": 2, "category": "perishable", "supplier_code": "SUP-02"},
]

# Menu items with calibrated weekday baseline demand (units/day) & behavioral tags.
# Scale calibrated to Rp ~3.1M weekday / Rp ~4.8M weekend (matches ForecastAndAgentSeeder).
MENUS: List[dict] = [
    {
        "sku": "MNU-01", "name": "Es Kopi Susu BRISE", "category": "coffee", "price_idr": 24000,
        "base_daily_qty": 24.0, "temp_pref": "cold", "campus_affinity": 1.20, "weekend_boost": 1.05,
        "ramadan_mult": 0.95, "promo_eligible": True, "noise_cv": 0.08,
        "bom": [("ING-ARB-01", 12), ("ING-RBS-02", 6), ("ING-MLK-03", 140), ("ING-ARN-05", 25), ("ING-ICE-16", 120), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-02", "name": "Americano Ijen", "category": "coffee", "price_idr": 20000,
        "base_daily_qty": 17.5, "temp_pref": "cold", "campus_affinity": 1.25, "weekend_boost": 0.92,
        "ramadan_mult": 0.88, "promo_eligible": True, "noise_cv": 0.09,
        "bom": [("ING-ARB-01", 18), ("ING-ICE-16", 100), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-03", "name": "Cappuccino Hangat", "category": "coffee", "price_idr": 26000,
        "base_daily_qty": 9.5, "temp_pref": "hot", "campus_affinity": 1.10, "weekend_boost": 1.00,
        "ramadan_mult": 0.92, "promo_eligible": False, "noise_cv": 0.11,
        "bom": [("ING-ARB-01", 18), ("ING-MLK-03", 150)],
    },
    {
        "sku": "MNU-04", "name": "Hazelnut Latte", "category": "coffee", "price_idr": 29000,
        "base_daily_qty": 7.5, "temp_pref": "neutral", "campus_affinity": 1.05, "weekend_boost": 1.08,
        "ramadan_mult": 1.05, "promo_eligible": False, "noise_cv": 0.12,
        "bom": [("ING-ARB-01", 18), ("ING-MLK-03", 150), ("ING-HZL-06", 20), ("ING-CUP-15", 1)],
    },
    {
        # Intentionally higher stochastic volatility + intermittent bursts to trigger
        # Forecast Reliability Gate (low_confidence) organically on ING-VNL-07!
        "sku": "MNU-05", "name": "Vanilla Oat Latte", "category": "coffee", "price_idr": 32000,
        "base_daily_qty": 7.5, "temp_pref": "neutral", "campus_affinity": 1.00, "weekend_boost": 1.15,
        "ramadan_mult": 1.08, "promo_eligible": False, "noise_cv": 0.35, "intermittent_burst": True,
        "bom": [("ING-ARB-01", 18), ("ING-OAT-04", 160), ("ING-VNL-07", 20), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-06", "name": "Aren Macchiato", "category": "coffee", "price_idr": 28000,
        "base_daily_qty": 7.0, "temp_pref": "cold", "campus_affinity": 1.10, "weekend_boost": 1.08,
        "ramadan_mult": 1.06, "promo_eligible": False, "noise_cv": 0.12,
        "bom": [("ING-ARB-01", 12), ("ING-RBS-02", 6), ("ING-MLK-03", 150), ("ING-ARN-05", 20), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-07", "name": "V60 Manual Brew Ijen", "category": "coffee", "price_idr": 27000,
        "base_daily_qty": 6.5, "temp_pref": "hot", "campus_affinity": 0.95, "weekend_boost": 1.12,
        "ramadan_mult": 0.85, "promo_eligible": False, "noise_cv": 0.13,
        "bom": [("ING-ARB-01", 16)],
    },
    {
        "sku": "MNU-08", "name": "Matcha Latte", "category": "non_coffee", "price_idr": 28000,
        "base_daily_qty": 8.5, "temp_pref": "cold", "campus_affinity": 1.15, "weekend_boost": 1.12,
        "ramadan_mult": 1.18, "promo_eligible": False, "noise_cv": 0.11,
        "bom": [("ING-MTC-08", 8), ("ING-MLK-03", 170), ("ING-ICE-16", 100), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-09", "name": "Signature Dark Chocolate", "category": "non_coffee", "price_idr": 27000,
        "base_daily_qty": 6.5, "temp_pref": "hot", "campus_affinity": 1.05, "weekend_boost": 1.10,
        "ramadan_mult": 1.22, "promo_eligible": False, "noise_cv": 0.12,
        "bom": [("ING-CHC-09", 22), ("ING-MLK-03", 170), ("ING-ICE-16", 100), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-10", "name": "Mango Breeze", "category": "non_coffee", "price_idr": 25000,
        "base_daily_qty": 7.0, "temp_pref": "very_cold", "campus_affinity": 1.00, "weekend_boost": 1.18,
        "ramadan_mult": 1.30, "promo_eligible": True, "noise_cv": 0.14,
        "bom": [("ING-MNG-10", 60), ("ING-LMN-11", 15), ("ING-ICE-16", 130), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-11", "name": "Lemon Mint Sparkle", "category": "non_coffee", "price_idr": 23000,
        "base_daily_qty": 6.0, "temp_pref": "very_cold", "campus_affinity": 0.95, "weekend_boost": 1.15,
        "ramadan_mult": 1.28, "promo_eligible": False, "noise_cv": 0.14,
        "bom": [("ING-LMN-11", 30), ("ING-MNT-12", 4), ("ING-ARN-05", 15), ("ING-ICE-16", 130), ("ING-CUP-15", 1)],
    },
    {
        "sku": "MNU-12", "name": "Butter Croissant", "category": "pastry", "price_idr": 22000,
        "base_daily_qty": 10.5, "temp_pref": "hot", "campus_affinity": 1.05, "weekend_boost": 1.15,
        "ramadan_mult": 1.12, "promo_eligible": True, "noise_cv": 0.11,
        "bom": [("ING-CRS-13", 1)],
    },
    {
        "sku": "MNU-13", "name": "Fudge Brownies", "category": "pastry", "price_idr": 20000,
        "base_daily_qty": 8.0, "temp_pref": "hot", "campus_affinity": 1.00, "weekend_boost": 1.15,
        "ramadan_mult": 1.25, "promo_eligible": True, "noise_cv": 0.12,
        "bom": [("ING-BRW-14", 1)],
    },
    {
        "sku": "MNU-14", "name": "Paket Meeting Coffee Break", "category": "food", "price_idr": 45000,
        "base_daily_qty": 2.5, "temp_pref": "neutral", "campus_affinity": 1.15, "weekend_boost": 0.85,
        "ramadan_mult": 1.35, "promo_eligible": False, "noise_cv": 0.18, "event_driven": True,
        "bom": [("ING-ARB-01", 18), ("ING-MLK-03", 100), ("ING-CRS-13", 1), ("ING-CUP-15", 1)],
    },
]


# ---------------------------------------------------------------------------
# 2. Indonesian & Jember Academic Calendar (2024 - 2027)
# ---------------------------------------------------------------------------

# Official / approximate Indonesian national holidays (2024 - 2027)
INDONESIA_NATIONAL_HOLIDAYS = {
    # 2024 (late)
    date(2024, 12, 25), date(2024, 12, 26),
    # 2025
    date(2025, 1, 1), date(2025, 1, 27), date(2025, 1, 29),
    date(2025, 3, 29), date(2025, 3, 31), date(2025, 4, 1),
    date(2025, 4, 18), date(2025, 5, 1), date(2025, 5, 12), date(2025, 5, 29),
    date(2025, 6, 1), date(2025, 6, 6), date(2025, 6, 27),
    date(2025, 8, 17), date(2025, 9, 5), date(2025, 12, 25), date(2025, 12, 26),
    # 2026
    date(2026, 1, 1), date(2026, 1, 16), date(2026, 2, 17),
    date(2026, 3, 19), date(2026, 3, 20), date(2026, 3, 21),
    date(2026, 4, 3), date(2026, 5, 1), date(2026, 5, 14), date(2026, 5, 27), date(2026, 5, 31),
    date(2026, 6, 1), date(2026, 6, 16),
    date(2026, 8, 17), date(2026, 8, 25), date(2026, 12, 25), date(2026, 12, 26),
    # 2027 (early horizon support)
    date(2027, 1, 1), date(2027, 1, 5), date(2027, 2, 6),
    date(2027, 3, 9), date(2027, 3, 10),
}

RAMADAN_WINDOWS = [
    (date(2025, 3, 1), date(2025, 3, 30)),
    (date(2026, 2, 18), date(2026, 3, 19)),
    (date(2027, 2, 8), date(2027, 3, 8)),
]

LEBARAN_WINDOWS = [
    (date(2025, 3, 31), date(2025, 4, 6)),
    (date(2026, 3, 20), date(2026, 3, 26)),
    (date(2027, 3, 9), date(2027, 3, 15)),
]


def in_windows(d: date, windows: List[Tuple[date, date]]) -> Tuple[bool, int]:
    """Return (is_inside, 1-based day index within window)."""
    for start, end in windows:
        if start <= d <= end:
            return True, (d - start).days + 1
    return False, 0


def classify_jember_campus_phase(d: date) -> str:
    """
    Approximate UNEJ & Polije Jember academic calendar phases:
      - semester_break: Jan 1-20, Jul 1 - Aug 14
      - graduation_ospek: Aug 15-31, Nov 8-18
      - exam_week: Apr 10-21, Jun 10-24, Oct 10-21, Dec 5-18
      - active_semester: remaining weeks
    """
    m, day = d.month, d.day
    if (m == 1 and day <= 20) or (m == 7) or (m == 8 and day <= 14):
        return "semester_break"
    if (m == 8 and day >= 15) or (m == 11 and 8 <= day <= 18):
        return "graduation_ospek"
    if (
        (m == 4 and 10 <= day <= 21)
        or (m == 6 and 10 <= day <= 24)
        or (m == 10 and 10 <= day <= 21)
        or (m == 12 and 5 <= day <= 18)
    ):
        return "exam_week"
    return "active_semester"


def build_calendar_and_weather(
    start_date: date,
    total_days: int,
    rng: np.random.Generator,
) -> pd.DataFrame:
    """Build daily Jember calendar, academic flags, weather, promos, and community events."""
    rows = []
    dates = [start_date + timedelta(days=i) for i in range(total_days)]

    # Pick 3 realistic multi-day downward anomaly episodes (e.g. heavy storm / roadwork on Jl. Kalimantan)
    # placed comfortably inside historical period (not inside future horizon)
    hist_limit = max(30, total_days - 14)
    anomaly_days = set()
    if hist_limit > 200:
        # Episode 1: ~day 140 (3 days roadwork / water pipe repair)
        for k in range(3):
            anomaly_days.add(dates[140 + k])
        # Episode 2: ~day 420 (2 days extreme storm)
        for k in range(2):
            anomaly_days.add(dates[420 + k])
        # Episode 3: recent mild dip ~12 days before end of history (for anomaly detection demo!)
        for k in range(2):
            idx = hist_limit - 13 + k
            if 0 <= idx < hist_limit:
                anomaly_days.add(dates[idx])

    for i, d in enumerate(dates):
        dow = d.weekday()  # 0=Mon .. 6=Sun
        day_of_month = d.day
        month = d.month
        day_of_year = d.timetuple().tm_yday

        is_weekend = 1 if dow in (4, 5, 6) else 0  # Fri, Sat, Sun (matches BRISE business logic)
        is_payday = 1 if (day_of_month >= 25 or day_of_month <= 5) else 0
        is_midmonth_dip = 1 if (16 <= day_of_month <= 22) else 0
        is_holiday = 1 if d in INDONESIA_NATIONAL_HOLIDAYS else 0
        is_ramadan, ramadan_day = in_windows(d, RAMADAN_WINDOWS)
        is_lebaran, lebaran_day = in_windows(d, LEBARAN_WINDOWS)
        is_nataru = 1 if ((month == 12 and day_of_month >= 24) or (month == 1 and day_of_month <= 2)) else 0

        campus_phase = classify_jember_campus_phase(d)
        is_campus_active = 1 if campus_phase in ("active_semester", "exam_week", "graduation_ospek") else 0
        is_exam_week = 1 if campus_phase == "exam_week" else 0
        is_semester_break = 1 if campus_phase == "semester_break" else 0
        is_graduation_ospek = 1 if campus_phase == "graduation_ospek" else 0

        # Tropical Jember monsoon simulation: wet season Nov-Mar, dry season Jun-Sep
        # Cosine peaks in Jan (wet) and troughs in Jul (dry)
        wet_intensity = 0.5 * (1.0 + math.cos(2.0 * math.pi * (day_of_year - 15) / 365.25))
        rain_prob = 0.10 + 0.52 * wet_intensity
        if d in anomaly_days:
            rain_mm = float(np.round(rng.uniform(32.0, 58.0), 1))
        elif rng.random() < rain_prob:
            rain_mm = float(np.round(rng.gamma(shape=1.6, scale=4.0 + 9.0 * wet_intensity), 1))
        else:
            rain_mm = 0.0
        is_heavy_rain = 1 if rain_mm >= 25.0 else 0

        # Jember temperature: 25.5-31.5 C (cooler when wet/rainy, hotter in dry season Aug-Oct)
        temp_seasonal = 28.4 - 1.6 * wet_intensity + 0.8 * math.sin(2.0 * math.pi * (day_of_year - 200) / 365.25)
        avg_temp_c = float(np.round(temp_seasonal - 0.05 * min(rain_mm, 35.0) + rng.normal(0.0, 0.7), 1))

        # Scheduled promos: mainly slower Tue/Wed/Thu weekdays (~20% of Tue-Thu) to boost traffic
        if dow in (1, 2, 3) and not is_holiday and not is_lebaran and rng.random() < 0.22:
            promo_flag = 1
            promo_discount_pct = float(rng.choice([10.0, 12.0, 15.0], p=[0.45, 0.35, 0.20]))
        elif is_nataru or (is_ramadan and ramadan_day >= 10 and dow in (3, 4)):
            promo_flag = 1
            promo_discount_pct = 10.0
        else:
            promo_flag = 0
            promo_discount_pct = 0.0

        # Local community / campus events (screening film, workshop BEM UNEJ, live acoustic)
        # Occurs ~2-3 times per month, mostly Fri/Sat/Wed during active campus
        event_prob = 0.14 if (dow in (2, 4, 5) and is_campus_active and not is_lebaran) else 0.02
        local_event_flag = 1 if rng.random() < event_prob else 0
        event_pax = int(rng.integers(14, 34)) if local_event_flag else 0

        is_anomaly_dip = 1 if d in anomaly_days else 0

        rows.append(
            {
                "ds": d.isoformat(),
                "day_of_week": dow,
                "day_of_month": day_of_month,
                "month": month,
                "dow_sin": round(math.sin(2.0 * math.pi * dow / 7.0), 6),
                "dow_cos": round(math.cos(2.0 * math.pi * dow / 7.0), 6),
                "month_sin": round(math.sin(2.0 * math.pi * (month - 1) / 12.0), 6),
                "month_cos": round(math.cos(2.0 * math.pi * (month - 1) / 12.0), 6),
                "is_weekend": is_weekend,
                "is_friday": 1 if dow == 4 else 0,
                "is_saturday": 1 if dow == 5 else 0,
                "is_sunday": 1 if dow == 6 else 0,
                "is_payday": is_payday,
                "is_midmonth_dip": is_midmonth_dip,
                "is_national_holiday": is_holiday,
                "is_nataru": is_nataru,
                "is_ramadan": int(is_ramadan),
                "ramadan_day": ramadan_day,
                "is_lebaran": int(is_lebaran),
                "lebaran_day": lebaran_day,
                "campus_phase": campus_phase,
                "is_campus_active": is_campus_active,
                "is_exam_week": is_exam_week,
                "is_semester_break": is_semester_break,
                "is_graduation_ospek": is_graduation_ospek,
                "promo_flag": promo_flag,
                "promo_discount_pct": promo_discount_pct,
                "local_event_flag": local_event_flag,
                "event_pax": event_pax,
                "rain_mm": rain_mm,
                "is_heavy_rain": is_heavy_rain,
                "avg_temp_c": avg_temp_c,
                "is_anomaly_dip": is_anomaly_dip,
            }
        )

    return pd.DataFrame(rows)


# ---------------------------------------------------------------------------
# 3. Daily Menu Demand & BOM Simulation
# ---------------------------------------------------------------------------

DOW_MULTIPLIERS = {
    0: 0.87,  # Monday
    1: 0.92,  # Tuesday
    2: 0.98,  # Wednesday
    3: 1.02,  # Thursday
    4: 1.28,  # Friday (komunitas UNEJ malam)
    5: 1.50,  # Saturday (peak)
    6: 1.38,  # Sunday
}

# Hourly traffic weights (08:00 - 21:00 -> 14 operating hours)
HOURLY_WEIGHTS_NORMAL = np.array(
    [0.055, 0.075, 0.065, 0.055, 0.070, 0.065, 0.060, 0.075, 0.095, 0.100, 0.095, 0.085, 0.065, 0.040]
)
HOURLY_WEIGHTS_NORMAL /= HOURLY_WEIGHTS_NORMAL.sum()

HOURLY_WEIGHTS_RAMADAN = np.array(
    [0.015, 0.015, 0.015, 0.020, 0.025, 0.025, 0.030, 0.045, 0.090, 0.180, 0.190, 0.155, 0.120, 0.075]
)
HOURLY_WEIGHTS_RAMADAN /= HOURLY_WEIGHTS_RAMADAN.sum()


def compute_menu_cogs_and_margin() -> Tuple[pd.DataFrame, pd.DataFrame]:
    """Compute exact COGS and margin_pct for each menu item from BOM."""
    ing_cost = {ing["sku"]: ing["unit_cost_idr"] for ing in INGREDIENTS}
    ing_unit = {ing["sku"]: ing["unit"] for ing in INGREDIENTS}

    menu_rows = []
    bom_rows = []
    for m in MENUS:
        cogs = int(round(sum(ing_cost[sku] * qty for sku, qty in m["bom"])))
        margin_pct = round(((m["price_idr"] - cogs) / m["price_idr"]) * 100.0, 2)
        menu_rows.append(
            {
                "sku": m["sku"],
                "name": m["name"],
                "category": m["category"],
                "price_idr": m["price_idr"],
                "cogs_idr": cogs,
                "margin_pct": margin_pct,
                "is_available": True,
            }
        )
        for ing_sku, qty in m["bom"]:
            bom_rows.append(
                {
                    "menu_sku": m["sku"],
                    "ingredient_sku": ing_sku,
                    "quantity_required": float(qty),
                    "unit": ing_unit[ing_sku],
                }
            )

    return pd.DataFrame(menu_rows), pd.DataFrame(bom_rows)


def simulate_daily_sales(
    cal_hist: pd.DataFrame,
    menu_df: pd.DataFrame,
    rng: np.random.Generator,
) -> Tuple[pd.DataFrame, pd.DataFrame]:
    """Simulate realistic daily menu quantities, revenue, COGS, and hourly traffic."""
    cogs_map = dict(zip(menu_df["sku"], menu_df["cogs_idr"]))
    n_days = len(cal_hist)

    # Smooth AR(1) store-wide latent mood/demand factor (captures realistic multi-day inertia)
    ar_store = np.zeros(n_days)
    for t in range(1, n_days):
        ar_store[t] = 0.50 * ar_store[t - 1] + rng.normal(0.0, 0.025)

    daily_rows = []
    hourly_rows = []

    for idx, cal in cal_hist.iterrows():
        ds = cal["ds"]
        dow = int(cal["day_of_week"])

        # Gentle organic growth over 2 years (+14% from day 0 to day 730)
        trend_mult = 0.93 + 0.14 * (idx / max(1, n_days - 1))
        dow_mult = DOW_MULTIPLIERS[dow]

        # Payday & mid-month cycle
        payday_mult = 1.13 if cal["is_payday"] else (0.93 if cal["is_midmonth_dip"] else 1.00)

        # National holiday & Nataru
        holiday_mult = 1.15 if cal["is_national_holiday"] else 1.00
        nataru_mult = 1.16 if cal["is_nataru"] else 1.00

        # Lebaran effect: Day 1-2 sharp drop (limited hours), Day 3-7 strong surge
        if cal["is_lebaran"]:
            if cal["lebaran_day"] <= 2:
                lebaran_mult = 0.42
            else:
                lebaran_mult = 1.32
        else:
            lebaran_mult = 1.00

        # Ramadan curve: week 1 softer (-14%), weeks 2-4 bukber recovery (+6%)
        if cal["is_ramadan"]:
            ramadan_store_mult = 0.86 if cal["ramadan_day"] <= 7 else 1.05
        else:
            ramadan_store_mult = 1.00

        # Weather footfall penalty on heavy rain
        rain_footfall_mult = 0.87 if cal["is_heavy_rain"] else (0.96 if cal["rain_mm"] > 8.0 else 1.00)

        # Downward operational anomaly (roadwork / storm disruption)
        anomaly_mult = 0.76 if cal["is_anomaly_dip"] else 1.00

        # Shared store multiplier + slight daily idiosyncratic shock
        store_shock = math.exp(ar_store[idx] + rng.normal(0.0, 0.025))
        store_mult = (
            trend_mult
            * dow_mult
            * payday_mult
            * holiday_mult
            * nataru_mult
            * lebaran_mult
            * ramadan_store_mult
            * rain_footfall_mult
            * anomaly_mult
            * store_shock
        )

        total_items_today = 0

        for m in MENUS:
            # Campus phase affinity per menu
            if cal["is_exam_week"]:
                campus_mult = 1.0 + 0.18 * m["campus_affinity"]
            elif cal["is_graduation_ospek"]:
                campus_mult = 1.0 + 0.16 * m["campus_affinity"]
            elif cal["is_semester_break"]:
                campus_mult = 1.0 - 0.19 * m["campus_affinity"]
            else:
                campus_mult = 1.02

            # Temperature & rain preference per drink/pastry
            temp_diff = cal["avg_temp_c"] - 28.0
            if m["temp_pref"] == "hot":
                weather_menu_mult = 1.0 - 0.045 * temp_diff + (0.12 if cal["rain_mm"] > 5.0 else 0.0)
            elif m["temp_pref"] == "very_cold":
                weather_menu_mult = 1.0 + 0.065 * temp_diff - (0.10 if cal["rain_mm"] > 10.0 else 0.0)
            elif m["temp_pref"] == "cold":
                weather_menu_mult = 1.0 + 0.030 * temp_diff
            else:
                weather_menu_mult = 1.0

            weather_menu_mult = max(0.70, min(1.38, weather_menu_mult))

            # Weekend mix tilt
            wk_tilt = m["weekend_boost"] if cal["is_weekend"] else 1.0

            # Ramadan menu tilt
            ram_tilt = m["ramadan_mult"] if cal["is_ramadan"] else 1.0

            # Promo lift on eligible items
            if cal["promo_flag"] and m["promo_eligible"]:
                promo_lift = 1.26
                item_disc_pct = cal["promo_discount_pct"]
            else:
                promo_lift = 1.0
                item_disc_pct = 0.0

            expected_qty = (
                m["base_daily_qty"]
                * store_mult
                * campus_mult
                * weather_menu_mult
                * wk_tilt
                * ram_tilt
                * promo_lift
            )

            # Event catering uplift for Paket Meeting Coffee Break
            if m.get("event_driven") and cal["local_event_flag"]:
                expected_qty += float(cal["event_pax"]) * 0.65

            # Special overdispersed / intermittent burst dynamics for Vanilla Oat Latte (MNU-05 -> ING-VNL-07)
            # Creates genuine wide quantile uncertainty (q10-q90) so N-HiTS triggers Forecast Reliability Gate organically!
            if m.get("intermittent_burst"):
                regime = rng.choice(["quiet", "normal", "viral_burst"], p=[0.24, 0.58, 0.18])
                if regime == "quiet":
                    expected_qty *= rng.uniform(0.38, 0.62)
                elif regime == "viral_burst":
                    expected_qty *= rng.uniform(1.55, 2.15)
                # Overdispersed Gamma-Poisson draw
                shape = 5.0
                lam = max(0.5, rng.gamma(shape=shape, scale=max(0.5, expected_qty) / shape))
                qty_sold = int(rng.poisson(lam))
            else:
                # Calibrated Gamma-Poisson draw with realistic dispersion
                cv = m["noise_cv"]
                # Keep variance cleanly above Poisson baseline without drowning out signal
                lam = max(0.5, expected_qty * math.exp(rng.normal(0.0, cv * 0.55)))
                qty_sold = int(rng.poisson(lam))

            # Ensure Paket Meeting stays >= 0 and staples >= 1 on normal days
            if m["sku"] in ("MNU-01", "MNU-02") and qty_sold < 2:
                qty_sold = 2

            gross_idr = qty_sold * m["price_idr"]
            # Keep discount strictly compliant with min_promo_margin_pct (35% guardrail)
            discount_idr = int(round(gross_idr * (item_disc_pct / 100.0) / 100.0) * 100) if item_disc_pct > 0 else 0
            revenue_idr = max(0, gross_idr - discount_idr)
            cogs_idr = qty_sold * cogs_map[m["sku"]]

            daily_rows.append(
                {
                    "ds": ds,
                    "menu_sku": m["sku"],
                    "menu_name": m["name"],
                    "category": m["category"],
                    "qty_sold": qty_sold,
                    "unit_price_idr": m["price_idr"],
                    "discount_idr": discount_idr,
                    "revenue_idr": revenue_idr,
                    "cogs_idr": cogs_idr,
                    "gross_profit_idr": revenue_idr - cogs_idr,
                    "promo_flag": int(item_disc_pct > 0),
                }
            )
            total_items_today += qty_sold

        # Distribute daily items across 14 operating hours (08:00 - 21:00) for crowd/reservation modeling
        weights = HOURLY_WEIGHTS_RAMADAN if cal["is_ramadan"] else HOURLY_WEIGHTS_NORMAL
        if cal["is_weekend"]:
            # Shift slightly heavier toward evening (17:00-21:00) on weekends
            wk_shift = np.array([0.85, 0.90, 0.95, 0.95, 1.00, 1.00, 1.00, 1.02, 1.05, 1.08, 1.12, 1.12, 1.10, 1.05])
            weights = weights * wk_shift
            weights /= weights.sum()

        hourly_counts = rng.multinomial(total_items_today, weights)
        # Store seating capacity = 54 seats (sum of UserAndTableSeeder: 2+2+4+4+4+6+6+10+16 = 54)
        for h_offset, count in enumerate(hourly_counts):
            hour = 8 + h_offset
            est_guests = int(round(count * 1.18))  # avg 1.18 guests per item order during stay window
            occupancy_pct = min(100.0, round((est_guests / 54.0) * 100.0, 1))
            hourly_rows.append(
                {
                    "ds": ds,
                    "hour": hour,
                    "items_sold": int(count),
                    "est_guests": est_guests,
                    "est_occupancy_pct": occupancy_pct,
                    "is_peak_hour": 1 if occupancy_pct >= 70.0 else 0,
                }
            )

    return pd.DataFrame(daily_rows), pd.DataFrame(hourly_rows)


# ---------------------------------------------------------------------------
# 4. Exact BOM Explosion -> Ingredient Daily Demand
# ---------------------------------------------------------------------------

def explode_bom_daily(daily_menu_df: pd.DataFrame, bom_df: pd.DataFrame) -> pd.DataFrame:
    """Compute exact daily ingredient consumption from daily menu sales and recipe BOM."""
    merged = daily_menu_df[["ds", "menu_sku", "qty_sold"]].merge(
        bom_df[["menu_sku", "ingredient_sku", "quantity_required", "unit"]],
        on="menu_sku",
        how="inner",
    )
    merged["consumption"] = merged["qty_sold"] * merged["quantity_required"]

    ing_daily = (
        merged.groupby(["ds", "ingredient_sku", "unit"], as_index=False)["consumption"]
        .sum()
        .rename(columns={"ingredient_sku": "unique_id", "consumption": "y"})
    )

    # Guarantee complete (all 16 ingredients x all dates) grid even if a day had 0 qty
    all_dates = sorted(daily_menu_df["ds"].unique())
    grid = pd.MultiIndex.from_product(
        [all_dates, [ing["sku"] for ing in INGREDIENTS]],
        names=["ds", "unique_id"],
    ).to_frame(index=False)

    unit_map = {ing["sku"]: ing["unit"] for ing in INGREDIENTS}
    ing_daily = grid.merge(ing_daily[["ds", "unique_id", "y"]], on=["ds", "unique_id"], how="left")
    ing_daily["y"] = ing_daily["y"].fillna(0.0).round(3)
    ing_daily["unit"] = ing_daily["unique_id"].map(unit_map)
    return ing_daily.sort_values(["unique_id", "ds"]).reset_index(drop=True)


# ---------------------------------------------------------------------------
# 5. Granular POS Transactions & Stock Movements (for PostgreSQL Sync)
# ---------------------------------------------------------------------------

def expand_granular_transactions(
    daily_menu_df: pd.DataFrame,
    cal_df: pd.DataFrame,
    tx_days: int,
    rng: np.random.Generator,
) -> pd.DataFrame:
    """
    Expand the latest `tx_days` of daily_menu_sales into granular POS sales_transactions rows
    whose daily sums match daily_menu_sales 100% identically.
    """
    unique_dates = sorted(daily_menu_df["ds"].unique())
    selected_dates = set(unique_dates[-tx_days:]) if tx_days < len(unique_dates) else set(unique_dates)
    sub = daily_menu_df[daily_menu_df["ds"].isin(selected_dates)].copy()
    cal_map = cal_df.set_index("ds").to_dict(orient="index")

    payment_choices = ["qris", "cash", "debit"]
    payment_probs = [0.64, 0.22, 0.14]

    tx_rows = []
    tx_seq = 1

    for ds in sorted(selected_dates):
        day_df = sub[sub["ds"] == ds]
        cal = cal_map[ds]
        weights = HOURLY_WEIGHTS_RAMADAN if cal["is_ramadan"] else HOURLY_WEIGHTS_NORMAL
        date_compact = ds.replace("-", "")

        for _, row in day_df.iterrows():
            remaining = int(row["qty_sold"])
            if remaining <= 0:
                continue

            total_disc = int(row["discount_idr"])
            unit_price = int(row["unit_price_idr"])
            menu_sku = row["menu_sku"]

            # Split daily qty into realistic basket chunks (mostly 1-2, larger chunks for Paket Meeting)
            chunks = []
            while remaining > 0:
                if menu_sku == "MNU-14" and remaining >= 4:
                    q = min(remaining, int(rng.integers(4, 10)))
                else:
                    q = min(remaining, int(rng.choice([1, 2, 3], p=[0.74, 0.21, 0.05])))
                chunks.append(q)
                remaining -= q

            # Allocate discount proportionally so sum(total_idr) matches daily_menu_sales exactly
            total_qty = sum(chunks)
            disc_remaining = total_disc

            for c_idx, q in enumerate(chunks):
                gross = q * unit_price
                if c_idx == len(chunks) - 1:
                    disc = min(gross, disc_remaining)
                else:
                    disc = int(round(total_disc * (q / total_qty) / 100.0) * 100)
                    disc = min(gross, disc, disc_remaining)
                disc_remaining -= disc

                hour = 8 + int(rng.choice(14, p=weights))
                minute = int(rng.integers(0, 60))
                second = int(rng.integers(0, 60))
                sold_at = f"{ds} {hour:02d}:{minute:02d}:{second:02d}+07:00"

                tx_rows.append(
                    {
                        "transaction_code": f"TRX-{date_compact}-{tx_seq:05d}",
                        "menu_sku": menu_sku,
                        "quantity": q,
                        "unit_price_idr": unit_price,
                        "discount_idr": disc,
                        "total_idr": gross - disc,
                        "payment_method": str(rng.choice(payment_choices, p=payment_probs)),
                        "sold_at": sold_at,
                    }
                )
                tx_seq += 1

    return pd.DataFrame(tx_rows)


def generate_stock_movements(
    ing_daily_df: pd.DataFrame,
    tx_days: int,
    rng: np.random.Generator,
) -> pd.DataFrame:
    """
    Generate realistic daily stock_movements (`in`, `out`, `waste`) for the latest `tx_days`
    using EXACT BOM daily consumption, ending aligned with InventoryAndMenuSeeder demo stocks.
    """
    unique_dates = sorted(ing_daily_df["ds"].unique())
    selected_dates = unique_dates[-tx_days:] if tx_days < len(unique_dates) else unique_dates
    sup_lead = {s["code"]: s["lead_time_days"] for s in SUPPLIERS}

    mov_rows = []
    for ing in INGREDIENTS:
        sku = ing["sku"]
        rop = float(ing["reorder_point"])
        target_end = float(ing["target_end_stock"])
        lead_days = sup_lead[ing["supplier_code"]]
        is_perishable = ing["category"] == "perishable"
        shelf_life = ing["shelf_life_days"]

        sub = ing_daily_df[(ing_daily_df["unique_id"] == sku) & (ing_daily_df["ds"].isin(selected_dates))].sort_values("ds")
        demands = sub["y"].to_numpy(dtype=float)
        dates_arr = sub["ds"].to_numpy()

        # Start stock comfortably above ROP
        stock = max(rop * 1.6, target_end * 1.3)
        pending_order_arrival: Optional[Tuple[int, float]] = None

        for i, (ds, daily_out) in enumerate(zip(dates_arr, demands)):
            is_last_3_days = i >= len(dates_arr) - 3

            # Receive pending PO in the morning (07:00 WIB)
            if pending_order_arrival is not None and pending_order_arrival[0] == i:
                qty_in = pending_order_arrival[1]
                stock += qty_in
                mov_rows.append(
                    {
                        "ingredient_sku": sku,
                        "movement_type": "in",
                        "quantity_delta": round(qty_in, 3),
                        "stock_after": round(stock, 3),
                        "reference_type": "po",
                        "notes": f"Penerimaan PO pemasok {ing['supplier_code']} (lead time {lead_days} hr)",
                        "occurred_at": f"{ds} 07:00:00+07:00",
                    }
                )
                pending_order_arrival = None

            # Record exact BOM sales deduction at closing (22:00 WIB)
            stock_after_out = max(0.0, stock - daily_out)
            mov_rows.append(
                {
                    "ingredient_sku": sku,
                    "movement_type": "out",
                    "quantity_delta": round(-daily_out, 3),
                    "stock_after": round(stock_after_out, 3),
                    "reference_type": "sales_daily",
                    "notes": "Pemakaian harian aktual berdasarkan konversi BOM penjualan POS",
                    "occurred_at": f"{ds} 22:00:00+07:00",
                }
            )
            stock = stock_after_out

            # Occasional realistic spoilage waste on short-shelf-life perishables (<= 7 days)
            if is_perishable and shelf_life is not None and shelf_life <= 7 and not is_last_3_days:
                if i % max(4, shelf_life) == 0 and stock > daily_out * 0.4 and rng.random() < 0.35:
                    waste_qty = round(min(stock * 0.08, daily_out * 0.12), 3)
                    if ing["unit"] == "pcs":
                        waste_qty = float(max(1, int(round(waste_qty))))
                    if waste_qty > 0 and stock - waste_qty >= 0:
                        stock -= waste_qty
                        mov_rows.append(
                            {
                                "ingredient_sku": sku,
                                "movement_type": "waste",
                                "quantity_delta": round(-waste_qty, 3),
                                "stock_after": round(stock, 3),
                                "reference_type": "spoilage",
                                "notes": f"Susut/kedaluwarsa bahan perishable (masa simpan {shelf_life} hari)",
                                "occurred_at": f"{ds} 22:15:00+07:00",
                            }
                        )

            # Trigger replenishment when stock falls below ROP (except last 3 days for critical demo SKUs)
            keep_below_rop_demo = sku in ("ING-MLK-03", "ING-VNL-07") and is_last_3_days
            if not keep_below_rop_demo and stock <= rop and pending_order_arrival is None:
                order_days = 4 if (is_perishable and (shelf_life or 99) <= 7) else 7
                avg_daily = max(1.0, float(np.mean(demands[max(0, i - 13) : i + 1])))
                order_qty = max(rop * 1.2, avg_daily * order_days)
                if ing["unit"] == "pcs":
                    order_qty = float(int(math.ceil(order_qty / 5.0) * 5))
                elif ing["unit"] in ("ml", "gram"):
                    order_qty = float(int(math.ceil(order_qty / 500.0) * 500))
                arrival_idx = i + lead_days
                if arrival_idx < len(dates_arr):
                    pending_order_arrival = (arrival_idx, order_qty)

        # Final stock-opname adjustment on last day to match exact demo snapshot stock cleanly
        if abs(stock - target_end) > 1e-3:
            adj_delta = round(target_end - stock, 3)
            mov_rows.append(
                {
                    "ingredient_sku": sku,
                    "movement_type": "adjustment",
                    "quantity_delta": adj_delta,
                    "stock_after": round(target_end, 3),
                    "reference_type": "stock_opname",
                    "notes": "Penyesuaian stock opname mingguan gerai",
                    "occurred_at": f"{dates_arr[-1]} 22:30:00+07:00",
                }
            )

    return pd.DataFrame(mov_rows).sort_values(["occurred_at", "ingredient_sku"]).reset_index(drop=True)


# ---------------------------------------------------------------------------
# 6. NeuralForecast N-HiTS Panel Builders
# ---------------------------------------------------------------------------

FUTR_EXOG_COLS = [
    "dow_sin",
    "dow_cos",
    "month_sin",
    "month_cos",
    "is_weekend",
    "is_friday",
    "is_saturday",
    "is_sunday",
    "is_payday",
    "is_midmonth_dip",
    "is_national_holiday",
    "is_nataru",
    "is_ramadan",
    "is_lebaran",
    "is_campus_active",
    "is_exam_week",
    "is_semester_break",
    "is_graduation_ospek",
    "promo_flag",
    "local_event_flag",
]

HIST_EXOG_COLS = [
    "rain_mm",
    "is_heavy_rain",
    "avg_temp_c",
    "promo_discount_pct",
    "event_pax",
    "is_anomaly_dip",
]


def build_nhits_panels(
    daily_menu_df: pd.DataFrame,
    ing_daily_df: pd.DataFrame,
    cal_hist: pd.DataFrame,
    cal_futr: pd.DataFrame,
) -> Tuple[pd.DataFrame, pd.DataFrame, pd.DataFrame, pd.DataFrame, pd.DataFrame]:
    """Assemble Nixtla NeuralForecast long-format panels + future exogenous + static features."""
    exog_cols = ["ds"] + FUTR_EXOG_COLS + HIST_EXOG_COLS
    cal_join = cal_hist[exog_cols].copy()

    # 1) Revenue panel: REV_TOTAL + 4 category series
    rev_total = (
        daily_menu_df.groupby("ds", as_index=False)["revenue_idr"]
        .sum()
        .rename(columns={"revenue_idr": "y"})
    )
    rev_total["unique_id"] = "REV_TOTAL"

    rev_cat = (
        daily_menu_df.groupby(["ds", "category"], as_index=False)["revenue_idr"]
        .sum()
        .rename(columns={"revenue_idr": "y"})
    )
    rev_cat["unique_id"] = "REV_" + rev_cat["category"].str.upper()

    rev_panel = pd.concat(
        [rev_total[["unique_id", "ds", "y"]], rev_cat[["unique_id", "ds", "y"]]],
        ignore_index=True,
    )
    rev_panel["y"] = rev_panel["y"].astype(float)
    rev_panel = rev_panel.merge(cal_join, on="ds", how="left").sort_values(["unique_id", "ds"]).reset_index(drop=True)

    # 2) Ingredient demand panel: 16 ingredient SKU series
    ing_panel = ing_daily_df[["unique_id", "ds", "y"]].copy()
    ing_panel["y"] = ing_panel["y"].astype(float)
    ing_panel = ing_panel.merge(cal_join, on="ds", how="left").sort_values(["unique_id", "ds"]).reset_index(drop=True)

    # 3) Daily total items/orders series (for Partnership Fit Score & Reservation crowd forecasting)
    orders_total = (
        daily_menu_df.groupby("ds", as_index=False)["qty_sold"]
        .sum()
        .rename(columns={"qty_sold": "y"})
    )
    orders_total["unique_id"] = "DAILY_ITEMS_SOLD"
    orders_total["y"] = orders_total["y"].astype(float)
    orders_panel = orders_total[["unique_id", "ds", "y"]].merge(cal_join, on="ds", how="left")

    # 4) Combined all-targets panel (22 series x 730 days)
    all_panel = pd.concat([rev_panel, ing_panel, orders_panel], ignore_index=True)
    all_panel = all_panel.sort_values(["unique_id", "ds"]).reset_index(drop=True)

    # 5) Future exogenous DataFrame (14 future days x all 22 unique_ids)
    all_uids = sorted(all_panel["unique_id"].unique())
    futr_base = cal_futr[["ds"] + FUTR_EXOG_COLS].copy()
    futr_frames = []
    for uid in all_uids:
        f = futr_base.copy()
        f.insert(0, "unique_id", uid)
        futr_frames.append(f)
    futr_exog_df = pd.concat(futr_frames, ignore_index=True).sort_values(["unique_id", "ds"]).reset_index(drop=True)

    # 6) Static features DataFrame (for multi-series global N-HiTS with stat_exog_list)
    sup_lead = {s["code"]: s["lead_time_days"] for s in SUPPLIERS}
    stat_rows = []
    for uid in all_uids:
        if uid.startswith("ING-"):
            ing = next(x for x in INGREDIENTS if x["sku"] == uid)
            stat_rows.append(
                {
                    "unique_id": uid,
                    "target_group": "ingredient",
                    "is_revenue": 0,
                    "is_ingredient": 1,
                    "is_perishable": 1 if ing["category"] == "perishable" else 0,
                    "lead_time_days": sup_lead[ing["supplier_code"]],
                    "shelf_life_days": ing["shelf_life_days"] if ing["shelf_life_days"] is not None else 365,
                    "unit_cost_idr": ing["unit_cost_idr"],
                    "reorder_point": ing["reorder_point"],
                }
            )
        elif uid.startswith("REV_"):
            stat_rows.append(
                {
                    "unique_id": uid,
                    "target_group": "revenue",
                    "is_revenue": 1,
                    "is_ingredient": 0,
                    "is_perishable": 0,
                    "lead_time_days": 0,
                    "shelf_life_days": 0,
                    "unit_cost_idr": 0,
                    "reorder_point": 0.0,
                }
            )
        else:
            stat_rows.append(
                {
                    "unique_id": uid,
                    "target_group": "traffic",
                    "is_revenue": 0,
                    "is_ingredient": 0,
                    "is_perishable": 0,
                    "lead_time_days": 0,
                    "shelf_life_days": 0,
                    "unit_cost_idr": 0,
                    "reorder_point": 0.0,
                }
            )
    stat_df = pd.DataFrame(stat_rows)

    return rev_panel, ing_panel, all_panel, futr_exog_df, stat_df


# ---------------------------------------------------------------------------
# 7. Main CLI Entrypoint
# ---------------------------------------------------------------------------

def main() -> None:
    parser = argparse.ArgumentParser(description="Generate calibrated BRISE Coffee Shop Jember dataset for N-HiTS.")
    parser.add_argument("--days", type=int, default=730, help="Historical days to generate (default: 730 = 2 years).")
    parser.add_argument("--horizon", type=int, default=14, help="Future horizon days for futr_exog CSV (default: 14).")
    parser.add_argument(
        "--end-date",
        type=str,
        default=date.today().isoformat(),
        help="Last historical date YYYY-MM-DD (default: today).",
    )
    parser.add_argument(
        "--tx-days",
        type=int,
        default=90,
        help="Number of recent days to expand into granular POS sales_transactions & stock_movements (default: 90).",
    )
    parser.add_argument(
        "--full-tx",
        action="store_true",
        help="Expand ALL historical days into granular POS sales_transactions (overrides --tx-days).",
    )
    parser.add_argument("--seed", type=int, default=42, help="Random seed for deterministic generation (default: 42).")
    parser.add_argument(
        "--output-dir",
        type=str,
        default=str(Path(__file__).resolve().parent.parent / "data"),
        help="Root output directory for raw/ and processed/ datasets.",
    )
    args = parser.parse_args()

    rng = np.random.default_rng(args.seed)
    end_dt = date.fromisoformat(args.end_date)
    start_dt = end_dt - timedelta(days=args.days - 1)
    total_cal_days = args.days + args.horizon

    out_root = Path(args.output_dir)
    raw_dir = out_root / "raw"
    proc_dir = out_root / "processed"
    raw_dir.mkdir(parents=True, exist_ok=True)
    proc_dir.mkdir(parents=True, exist_ok=True)

    print(f"[1/6] Generating Jember calendar & weather ({start_dt} to {end_dt} + {args.horizon}d future)...")
    cal_all = build_calendar_and_weather(start_dt, total_cal_days, rng)
    cal_hist = cal_all.iloc[: args.days].copy().reset_index(drop=True)
    cal_futr = cal_all.iloc[args.days :].copy().reset_index(drop=True)

    print("[2/6] Exporting master data (suppliers, ingredients, menus, recipe BOM)...")
    suppliers_df = pd.DataFrame(SUPPLIERS)
    ingredients_df = pd.DataFrame(INGREDIENTS).rename(columns={"target_end_stock": "current_stock"})
    menu_df, bom_df = compute_menu_cogs_and_margin()

    suppliers_df.to_csv(raw_dir / "master_suppliers.csv", index=False)
    ingredients_df.to_csv(raw_dir / "master_ingredients.csv", index=False)
    menu_df.to_csv(raw_dir / "master_menu_items.csv", index=False)
    bom_df.to_csv(raw_dir / "master_recipe_bom.csv", index=False)
    cal_all.to_csv(raw_dir / "calendar_jember.csv", index=False)

    print("[3/6] Simulating 730 days of menu sales & hourly crowd profiles...")
    daily_menu_df, hourly_df = simulate_daily_sales(cal_hist, menu_df, rng)

    print("[4/6] Exploding BOM into exact daily ingredient consumption...")
    ing_daily_df = explode_bom_daily(daily_menu_df, bom_df)

    print("[5/6] Building NeuralForecast N-HiTS panels & future exogenous covariates...")
    rev_panel, ing_panel, all_panel, futr_exog_df, stat_df = build_nhits_panels(
        daily_menu_df, ing_daily_df, cal_hist, cal_futr
    )

    daily_menu_df.to_csv(proc_dir / "daily_menu_sales.csv", index=False)
    hourly_df.to_csv(proc_dir / "hourly_traffic_profile.csv", index=False)
    rev_panel.to_csv(proc_dir / "nhits_revenue_panel.csv", index=False)
    ing_panel.to_csv(proc_dir / "nhits_ingredients_panel.csv", index=False)
    all_panel.to_csv(proc_dir / "nhits_all_targets_panel.csv", index=False)
    futr_exog_df.to_csv(proc_dir / "nhits_futr_exog_14d.csv", index=False)
    stat_df.to_csv(proc_dir / "nhits_static_features.csv", index=False)

    tx_window = args.days if args.full_tx else min(args.tx_days, args.days)
    print(f"[6/6] Expanding latest {tx_window} days into granular POS transactions & stock movements...")
    tx_df = expand_granular_transactions(daily_menu_df, cal_hist, tx_window, rng)
    mov_df = generate_stock_movements(ing_daily_df, tx_window, rng)

    tx_filename = f"sales_transactions_{tx_window}d.csv"
    mov_filename = f"stock_movements_{tx_window}d.csv"
    tx_df.to_csv(raw_dir / tx_filename, index=False)
    mov_df.to_csv(raw_dir / mov_filename, index=False)

    # Build summary statistics JSON
    rev_tot = rev_panel[rev_panel["unique_id"] == "REV_TOTAL"]
    wkday_rev = float(rev_tot[rev_tot["is_weekend"] == 0]["y"].mean())
    wkend_rev = float(rev_tot[rev_tot["is_weekend"] == 1]["y"].mean())

    series_stats = {}
    for uid, grp in all_panel.groupby("unique_id"):
        y = grp["y"].to_numpy(dtype=float)
        mean_val = float(np.mean(y))
        std_val = float(np.std(y, ddof=1))
        series_stats[uid] = {
            "rows": int(len(y)),
            "mean": round(mean_val, 2),
            "std": round(std_val, 2),
            "cv": round(std_val / mean_val, 4) if mean_val > 0 else 0.0,
            "min": round(float(np.min(y)), 2),
            "p50": round(float(np.median(y)), 2),
            "max": round(float(np.max(y)), 2),
        }

    summary = {
        "generated_at": datetime.now().isoformat(timespec="seconds"),
        "seed": args.seed,
        "historical_start_date": start_dt.isoformat(),
        "historical_end_date": end_dt.isoformat(),
        "historical_days": args.days,
        "future_horizon_days": args.horizon,
        "future_start_date": cal_futr["ds"].iloc[0],
        "future_end_date": cal_futr["ds"].iloc[-1],
        "tx_expanded_days": tx_window,
        "row_counts": {
            "daily_menu_sales": int(len(daily_menu_df)),
            "nhits_revenue_panel": int(len(rev_panel)),
            "nhits_ingredients_panel": int(len(ing_panel)),
            "nhits_all_targets_panel": int(len(all_panel)),
            "nhits_futr_exog_14d": int(len(futr_exog_df)),
            "hourly_traffic_profile": int(len(hourly_df)),
            tx_filename: int(len(tx_df)),
            mov_filename: int(len(mov_df)),
        },
        "revenue_highlights_idr": {
            "overall_daily_mean": round(float(rev_tot["y"].mean()), 0),
            "weekday_mean": round(wkday_rev, 0),
            "weekend_mean": round(wkend_rev, 0),
            "weekend_to_weekday_ratio": round(wkend_rev / wkday_rev, 3),
            "total_2y_revenue": round(float(rev_tot["y"].sum()), 0),
        },
        "futr_exog_list": FUTR_EXOG_COLS,
        "hist_exog_list": HIST_EXOG_COLS,
        "anomaly_dates": cal_hist[cal_hist["is_anomaly_dip"] == 1]["ds"].tolist(),
        "series_stats": series_stats,
    }

    with open(proc_dir / "dataset_summary.json", "w", encoding="utf-8") as f:
        json.dump(summary, f, indent=2, ensure_ascii=False)

    print("\nDone! Dataset generated successfully.")
    print(f"  Output root : {out_root}")
    print(f"  Date range  : {start_dt} -> {end_dt} ({args.days} days) + {args.horizon}d future")
    print(f"  Weekday Rev : Rp {wkday_rev:,.0f}/day | Weekend Rev : Rp {wkend_rev:,.0f}/day (ratio {wkend_rev/wkday_rev:.2f}x)")
    print(f"  Granular TX : {len(tx_df):,} rows ({tx_window}d) | Stock Movements: {len(mov_df):,} rows")


if __name__ == "__main__":
    main()
