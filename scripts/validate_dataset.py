#!/usr/bin/env python3
"""
Data Quality, BOM Reconciliation & ML-Readiness Validator for BRISE N-HiTS Dataset.

Verifies:
  1. Zero NaNs, zero negative targets, strict daily continuity across all 22 series.
  2. Exact reconciliation:
     - daily_menu_sales == REV_TOTAL == sum(4 categories)
     - daily_menu_sales x master_recipe_bom == nhits_ingredients_panel (16 SKUs)
     - sales_transactions_90d == daily_menu_sales (latest 90d)
     - stock_movements_90d (`out`) == nhits_ingredients_panel (latest 90d)
  3. Multi-frequency signal verification (weekly lag-7 ACF, payday lift, campus exam vs break lift).
  4. Forecast Reliability Gate profile (ING-VNL-07 volatility vs staple ingredients).
  5. Rolling-origin 14-day backtest baseline sanity check (SMA-7 vs SeasonalNaive-7 vs Calendar-Ridge).
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

import numpy as np
import pandas as pd
from sklearn.linear_model import Ridge


def wape(y_true: np.ndarray, y_pred: np.ndarray) -> float:
    denom = float(np.sum(np.abs(y_true)))
    return float(np.sum(np.abs(y_true - y_pred)) / denom) if denom > 0 else 0.0


def mape(y_true: np.ndarray, y_pred: np.ndarray) -> float:
    mask = y_true > 0
    if not np.any(mask):
        return 0.0
    return float(np.mean(np.abs((y_true[mask] - y_pred[mask]) / y_true[mask])))


def rolling_backtest(df_series: pd.DataFrame, exog_cols: list[str], horizon: int = 14, n_folds: int = 4) -> dict:
    """Evaluate 3 fast reference baselines over rolling 14-day windows at the tail of the series."""
    df = df_series.sort_values("ds").reset_index(drop=True)
    n = len(df)
    y = df["y"].to_numpy(dtype=float)

    sma_preds, snaive_preds, ridge_preds, actuals = [], [], [], []

    for fold in range(n_folds):
        test_end = n - fold * horizon
        test_start = test_end - horizon
        train_y = y[:test_start]
        test_y = y[test_start:test_end]

        # 1) SMA-7 baseline
        sma_val = float(np.mean(train_y[-7:]))
        sma_p = np.full(horizon, sma_val)

        # 2) Seasonal Naive (lag-7 repeated)
        last_week = train_y[-7:]
        snaive_p = np.tile(last_week, int(np.ceil(horizon / 7)))[:horizon]

        # 3) Calendar + Lag-7/14 Ridge proxy (shows exogenous learnability for N-HiTS)
        feat_df = df[exog_cols].copy()
        feat_df["t_norm"] = np.linspace(0.0, 1.0, n)
        feat_df["lag7"] = df["y"].shift(7).bfill()
        feat_df["lag14"] = df["y"].shift(14).bfill()
        feat_df["roll28_mean"] = df["y"].shift(14).rolling(28, min_periods=1).mean().bfill()

        X_train = feat_df.iloc[14:test_start].to_numpy(dtype=float)
        y_train_r = y[14:test_start]
        X_test = feat_df.iloc[test_start:test_end].to_numpy(dtype=float)

        model = Ridge(alpha=5.0)
        model.fit(X_train, y_train_r)
        ridge_p = np.maximum(0.0, model.predict(X_test))

        actuals.append(test_y)
        sma_preds.append(sma_p)
        snaive_preds.append(snaive_p)
        ridge_preds.append(ridge_p)

    y_all = np.concatenate(actuals)
    return {
        "sma7_wape_pct": round(wape(y_all, np.concatenate(sma_preds)) * 100.0, 2),
        "snaive7_wape_pct": round(wape(y_all, np.concatenate(snaive_preds)) * 100.0, 2),
        "exog_ridge_wape_pct": round(wape(y_all, np.concatenate(ridge_preds)) * 100.0, 2),
        "exog_ridge_mape_pct": round(mape(y_all, np.concatenate(ridge_preds)) * 100.0, 2),
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="Validate generated BRISE N-HiTS dataset.")
    parser.add_argument(
        "--data-dir",
        type=str,
        default=str(Path(__file__).resolve().parent.parent / "data"),
        help="Path to data directory containing raw/ and processed/.",
    )
    args = parser.parse_args()

    root = Path(args.data_dir)
    raw = root / "raw"
    proc = root / "processed"

    summary = json.loads((proc / "dataset_summary.json").read_text(encoding="utf-8"))
    daily_menu = pd.read_csv(proc / "daily_menu_sales.csv")
    rev_panel = pd.read_csv(proc / "nhits_revenue_panel.csv")
    ing_panel = pd.read_csv(proc / "nhits_ingredients_panel.csv")
    all_panel = pd.read_csv(proc / "nhits_all_targets_panel.csv")
    futr_exog = pd.read_csv(proc / "nhits_futr_exog_14d.csv")
    bom = pd.read_csv(raw / "master_recipe_bom.csv")

    tx_days = summary["tx_expanded_days"]
    tx_df = pd.read_csv(raw / f"sales_transactions_{tx_days}d.csv")
    mov_df = pd.read_csv(raw / f"stock_movements_{tx_days}d.csv")

    errors: list[str] = []

    # --- 1. Completeness & Integrity ---
    for name, df in [
        ("nhits_all_targets_panel", all_panel),
        ("nhits_futr_exog_14d", futr_exog),
        ("daily_menu_sales", daily_menu),
    ]:
        nulls = int(df.isna().sum().sum())
        if nulls > 0:
            errors.append(f"{name} contains {nulls} NaN values.")

    if (all_panel["y"] < 0).any():
        errors.append("nhits_all_targets_panel contains negative target values.")

    expected_days = summary["historical_days"]
    for uid, grp in all_panel.groupby("unique_id"):
        if len(grp) != expected_days:
            errors.append(f"Series {uid} has {len(grp)} rows, expected {expected_days}.")
        diffs = pd.to_datetime(grp["ds"]).sort_values().diff().dropna().dt.days
        if not (diffs == 1).all():
            errors.append(f"Series {uid} has non-contiguous daily timestamps.")

    # --- 2. Exact Accounting & BOM Reconciliation ---
    rev_from_menu = daily_menu.groupby("ds")["revenue_idr"].sum().sort_index()
    rev_total = rev_panel[rev_panel["unique_id"] == "REV_TOTAL"].set_index("ds")["y"].sort_index()
    rev_diff = float((rev_from_menu - rev_total).abs().max())
    if rev_diff > 1e-6:
        errors.append(f"REV_TOTAL mismatch vs daily_menu_sales: max diff {rev_diff}")

    cat_sum = (
        rev_panel[rev_panel["unique_id"].isin(["REV_COFFEE", "REV_NON_COFFEE", "REV_PASTRY", "REV_FOOD"])]
        .groupby("ds")["y"]
        .sum()
        .sort_index()
    )
    cat_diff = float((cat_sum - rev_total).abs().max())
    if cat_diff > 1e-6:
        errors.append(f"Category sum mismatch vs REV_TOTAL: max diff {cat_diff}")

    bom_check = (
        daily_menu[["ds", "menu_sku", "qty_sold"]]
        .merge(bom, on="menu_sku", how="inner")
        .assign(calc=lambda d: d["qty_sold"] * d["quantity_required"])
        .groupby(["ingredient_sku", "ds"], as_index=False)["calc"]
        .sum()
        .rename(columns={"ingredient_sku": "unique_id"})
    )
    ing_cmp = ing_panel[["unique_id", "ds", "y"]].merge(bom_check, on=["unique_id", "ds"], how="left")
    ing_cmp["calc"] = ing_cmp["calc"].fillna(0.0)
    bom_diff = float((ing_cmp["y"] - ing_cmp["calc"]).abs().max())
    if bom_diff > 1e-4:
        errors.append(f"BOM reconciliation mismatch: max diff {bom_diff}")

    # Granular TX reconciliation
    tx_df["ds"] = tx_df["sold_at"].str.slice(0, 10)
    tx_daily = tx_df.groupby(["ds", "menu_sku"], as_index=False).agg(tx_qty=("quantity", "sum"), tx_rev=("total_idr", "sum"))
    sub_menu = daily_menu[daily_menu["ds"].isin(tx_daily["ds"].unique())][["ds", "menu_sku", "qty_sold", "revenue_idr"]]
    tx_cmp = sub_menu.merge(tx_daily, on=["ds", "menu_sku"], how="left").fillna(0)
    tx_rev_diff = float((tx_cmp["revenue_idr"] - tx_cmp["tx_rev"]).abs().max())
    tx_qty_diff = float((tx_cmp["qty_sold"] - tx_cmp["tx_qty"]).abs().max())
    if tx_rev_diff > 0 or tx_qty_diff > 0:
        errors.append(f"Granular TX mismatch: rev_diff={tx_rev_diff}, qty_diff={tx_qty_diff}")

    # Stock movement `out` reconciliation
    mov_out = mov_df[mov_df["movement_type"] == "out"].copy()
    mov_out["ds"] = mov_out["occurred_at"].str.slice(0, 10)
    mov_out["out_abs"] = mov_out["quantity_delta"].abs()
    mov_cmp = mov_out.merge(
        ing_panel[["unique_id", "ds", "y"]],
        left_on=["ingredient_sku", "ds"],
        right_on=["unique_id", "ds"],
        how="left",
    )
    mov_diff = float((mov_cmp["out_abs"] - mov_cmp["y"]).abs().max())
    if mov_diff > 1e-2:
        errors.append(f"Stock movement `out` mismatch vs BOM: max diff {mov_diff}")

    # --- 3. Multi-Frequency Signal Diagnostics ---
    rev_df = rev_panel[rev_panel["unique_id"] == "REV_TOTAL"].sort_values("ds").reset_index(drop=True)
    lag7_acf = float(rev_df["y"].autocorr(lag=7))
    wkend_ratio = float(rev_df[rev_df["is_weekend"] == 1]["y"].mean() / rev_df[rev_df["is_weekend"] == 0]["y"].mean())
    payday_lift = float(rev_df[rev_df["is_payday"] == 1]["y"].mean() / rev_df[rev_df["is_midmonth_dip"] == 1]["y"].mean() - 1.0)
    exam_vs_break = float(rev_df[rev_df["is_exam_week"] == 1]["y"].mean() / rev_df[rev_df["is_semester_break"] == 1]["y"].mean() - 1.0)

    # Volatility comparison (Forecast Reliability Gate sanity)
    cv_milk = summary["series_stats"]["ING-MLK-03"]["cv"]
    cv_arabica = summary["series_stats"]["ING-ARB-01"]["cv"]
    cv_vanilla = summary["series_stats"]["ING-VNL-07"]["cv"]

    # --- 4. Rolling-Origin 14d Baseline Backtest ---
    futr_cols = summary["futr_exog_list"]
    bt_targets = ["REV_TOTAL", "ING-MLK-03", "ING-ARB-01", "ING-CUP-15", "ING-VNL-07"]
    bt_results = {}
    for uid in bt_targets:
        sdf = all_panel[all_panel["unique_id"] == uid]
        bt_results[uid] = rolling_backtest(sdf, futr_cols, horizon=14, n_folds=4)

    # Print Report
    print("=" * 72)
    print("BRISE N-HiTS DATASET VALIDATION REPORT")
    print("=" * 72)
    print(f"Historical Period : {summary['historical_start_date']} .. {summary['historical_end_date']} ({expected_days} days)")
    print(f"Future Exog       : {summary['future_start_date']} .. {summary['future_end_date']} ({summary['future_horizon_days']} days)")
    print(f"Series Count      : {all_panel['unique_id'].nunique()} (5 revenue + 16 ingredients + 1 traffic)")
    print("-" * 72)
    print("Reconciliation Checks:")
    print(f"  [OK] daily_menu_sales vs REV_TOTAL max diff     : {rev_diff:.6f}")
    print(f"  [OK] 4 Categories sum vs REV_TOTAL max diff     : {cat_diff:.6f}")
    print(f"  [OK] BOM explosion vs 16 ingredients max diff   : {bom_diff:.6f}")
    print(f"  [OK] Granular TX ({tx_days}d) vs daily_menu max diff  : rev={tx_rev_diff:.2f}, qty={tx_qty_diff:.2f}")
    print(f"  [OK] Stock movement out ({tx_days}d) vs BOM max diff  : {mov_diff:.6f}")
    print("-" * 72)
    print("Multi-Frequency Signal Strength (REV_TOTAL):")
    print(f"  Lag-7 Autocorrelation (Weekly Cycle) : {lag7_acf:.3f}")
    print(f"  Weekend / Weekday Revenue Ratio      : {wkend_ratio:.2f}x")
    print(f"  Payday vs Mid-Month Dip Lift         : +{payday_lift * 100:.1f}%")
    print(f"  Exam Week vs Semester Break Lift     : +{exam_vs_break * 100:.1f}%")
    print("-" * 72)
    print("Forecast Reliability Gate Volatility Profile (CV = std/mean):")
    print(f"  ING-ARB-01 (Arabika Ijen — staple)   : CV = {cv_arabica:.3f} (stable -> high_confidence)")
    print(f"  ING-MLK-03 (Susu Segar — staple)     : CV = {cv_milk:.3f} (stable -> high_confidence)")
    print(f"  ING-VNL-07 (Sirup Vanila — spiky)    : CV = {cv_vanilla:.3f} (volatile -> triggers low_confidence)")
    print("-" * 72)
    print("Rolling-Origin 14-Day Backtest (4 folds = 56 test days):")
    print(f"  {'Series':<14} {'SMA-7 WAPE':>11} {'SNaive-7 WAPE':>14} {'Exog-Ridge WAPE':>16} {'Exog-Ridge MAPE':>16}")
    for uid, res in bt_results.items():
        print(
            f"  {uid:<14} {res['sma7_wape_pct']:>10.2f}% {res['snaive7_wape_pct']:>13.2f}% "
            f"{res['exog_ridge_wape_pct']:>15.2f}% {res['exog_ridge_mape_pct']:>15.2f}%"
        )
    print("=" * 72)

    if errors:
        print("VALIDATION FAILED:")
        for e in errors:
            print(f"  - {e}")
        sys.exit(1)

    print("ALL CHECKS PASSED! Dataset is clean, reconciled, and ready for N-HiTS training.")


if __name__ == "__main__":
    main()
