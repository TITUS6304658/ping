"""
ASEAN GDP per capita — 100-year forecast (2025–2124) with multiple models,
compared against the World Bank high-income threshold indexed to inflation.

Run:  python forecast.py
Outputs go to ./output (CSV tables + PNG charts).

All monetary values are NOMINAL US dollars (current USD), so the high-income
threshold is projected forward with an inflation (SDR-deflator-like) rate to
keep the comparison like-for-like.
"""
from __future__ import annotations

import os
import numpy as np
import pandas as pd
import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt

HERE = os.path.dirname(os.path.abspath(__file__))
DATA = os.path.join(HERE, "data")
OUT = os.path.join(HERE, "output")
os.makedirs(OUT, exist_ok=True)

BASE_YEAR = 2024
HORIZON = 100
YEARS = np.arange(BASE_YEAR, BASE_YEAR + HORIZON + 1)  # 2024..2124
T = YEARS - BASE_YEAR

# ---------------------------------------------------------------- assumptions
US_REAL_GROWTH = 0.015          # long-run frontier (US) real growth per capita
INFLATION_BASE = 0.020          # USD inflation used for real->nominal models
THRESHOLD_INFLATION = {         # scenarios for indexing the high-income line
    "low_1.5%": 0.015,
    "base_2.0%": 0.020,
    "high_3.0%": 0.030,
}
BETA = 0.02                     # classic Barro convergence speed (2%/yr)
STEADY_STATE_SHARE = {          # conditional-convergence target, share of US
    "BRN": 0.45, "SGP": 1.10, "MYS": 0.60, "THA": 0.50, "VNM": 0.50,
    "IDN": 0.40, "PHL": 0.40, "KHM": 0.35, "LAO": 0.35, "MMR": 0.30,
    "TLS": 0.30,
}
DECAY_HALF_LIFE = 25            # years for growth premium to halve (model M3)
GROWTH_CAP = 0.12               # cap on nominal trend growth used by M1/M2/M6
FRONTIER_CAP_MIN = 1.0          # no economy may exceed max(1.0, 1.3*current) x US
MC_SIMS = 5000
RNG = np.random.default_rng(42)

# Population growth today and in 2100 (rough UN WPP-2024 medium shape)
POP_GROWTH_NOW = {"BRN": .008, "KHM": .011, "IDN": .008, "LAO": .013,
                  "MYS": .011, "MMR": .007, "PHL": .015, "SGP": .008,
                  "THA": -.001, "VNM": .007, "TLS": .014}
POP_GROWTH_2100 = {"BRN": -.004, "KHM": -.002, "IDN": -.004, "LAO": -.002,
                   "MYS": -.004, "MMR": -.005, "PHL": -.001, "SGP": -.006,
                   "THA": -.010, "VNM": -.006, "TLS": .002}

MODEL_NAMES = {
    "M1_loglinear": "M1 Log-linear trend 2000-24",
    "M2_recent_cagr": "M2 Recent CAGR 2015-24",
    "M3_decaying": "M3 Decaying growth",
    "M4_convergence": "M4 Conditional β-convergence",
    "M5_logistic": "M5 Logistic catch-up (S-curve vs US)",
    "M6_rw_median": "M6 Stochastic random walk (median)",
    "M7_demographic": "M7 Demographic (per worker x working-age share)",
}


def load():
    gdp = pd.read_csv(os.path.join(DATA, "gdp_per_capita_usd.csv"))
    pop = pd.read_csv(os.path.join(DATA, "population_millions.csv"))
    thr = pd.read_csv(os.path.join(DATA, "high_income_threshold.csv"))
    wa = pd.read_csv(os.path.join(DATA, "working_age_share.csv"))
    return gdp, pop, thr, wa


def series(df, iso):
    row = df[df.iso3 == iso].iloc[0]
    yrs = np.array([int(c) for c in df.columns if c.isdigit()])
    vals = np.array([float(row[str(y)]) for y in yrs])
    return yrs, vals


def us_path(us_last):
    nominal = (1 + US_REAL_GROWTH) * (1 + INFLATION_BASE) - 1
    return us_last * (1 + nominal) ** T


# ---------------------------------------------------------------- the models
def m1_loglinear(yrs, vals):
    b, a = np.polyfit(yrs, np.log(vals), 1)
    g = min(np.expm1(b), GROWTH_CAP)
    return vals[-1] * (1 + g) ** T, g


def m2_recent_cagr(yrs, vals):
    i0 = list(yrs).index(2015)
    g = (vals[-1] / vals[i0]) ** (1 / (yrs[-1] - yrs[i0])) - 1
    g = min(g, GROWTH_CAP)
    return vals[-1] * (1 + g) ** T, g


def m3_decaying(yrs, vals):
    _, g0 = m2_recent_cagr(yrs, vals)
    _, g_full = m1_loglinear(yrs, vals)
    g0 = 0.5 * (g0 + g_full)
    g_lr = (1 + US_REAL_GROWTH) * (1 + INFLATION_BASE) - 1
    lam = np.log(2) / DECAY_HALF_LIFE
    g_t = g_lr + (g0 - g_lr) * np.exp(-lam * T[1:])
    path = vals[-1] * np.concatenate([[1], np.cumprod(1 + g_t)])
    return path


def m4_convergence(iso, y0, us):
    share = STEADY_STATE_SHARE[iso]
    y = np.empty_like(us)
    y[0] = y0
    for k in range(1, len(us)):
        gap = np.log(share * us[k - 1] / y[k - 1])
        g_real = US_REAL_GROWTH + BETA * gap
        g_real = np.clip(g_real, -0.03, 0.08)
        y[k] = y[k - 1] * (1 + g_real) * (1 + INFLATION_BASE)
    return y


def m5_logistic(yrs, vals, us_yrs, us_vals, us):
    ratio = vals / us_vals
    ceiling = max(1.0, 1.3 * ratio.max())
    z = np.log(ratio / (ceiling - ratio))
    w = np.linspace(1, 2, len(yrs))  # weight recent data more
    b, a = np.polyfit(yrs, z, 1, w=w)
    # anchor at the last observation, keep the fitted slope
    z0 = np.log(ratio[-1] / (ceiling - ratio[-1]))
    z_path = z0 + b * T
    r_path = ceiling / (1 + np.exp(-z_path))
    return r_path * us


def m6_random_walk(yrs, vals):
    logs = np.log(vals)
    dt = np.diff(yrs)
    rates = np.diff(logs) / dt
    _, g1 = m1_loglinear(yrs, vals)
    _, g2 = m2_recent_cagr(yrs, vals)
    drift = np.log1p(0.5 * (g1 + g2))
    # annual volatility: variance of interval rates scaled by interval length
    sigma = float(np.sqrt(np.average((rates - rates.mean()) ** 2 * dt, weights=dt)))
    sigma = float(np.clip(sigma, 0.05, 0.15))
    shocks = RNG.normal(drift - 0.5 * sigma ** 2, sigma, size=(MC_SIMS, HORIZON))
    paths = vals[-1] * np.exp(np.concatenate(
        [np.zeros((MC_SIMS, 1)), np.cumsum(shocks, axis=1)], axis=1))
    return paths, sigma


def working_age_path(wa, iso):
    """Working-age (15-64) share, interpolated between anchor years, flat after 2100."""
    row = wa[wa.iso3 == iso].iloc[0]
    yrs = np.array([2024, 2050, 2075, 2100])
    vals = np.array([row[str(y)] for y in yrs], dtype=float)
    return np.interp(YEARS, yrs, vals)


def m7_demographic(yrs, vals, wa, iso):
    """GDP/capita = GDP per working-age person x working-age share.

    Output per working-age person grows at the historical per-capita rate
    minus the past demographic dividend (2000-24), decaying toward the
    long-run rate like M3. The future working-age share then scales the path,
    so ageing subtracts growth and a rising share adds it.
    """
    row = wa[wa.iso3 == iso].iloc[0]
    dividend = np.log(row["2024"] / row["2000"]) / 24
    _, g1 = m1_loglinear(yrs, vals)
    _, g2 = m2_recent_cagr(yrs, vals)
    g0 = np.expm1(np.log1p(0.5 * (g1 + g2)) - dividend)
    g_lr = (1 + US_REAL_GROWTH) * (1 + INFLATION_BASE) - 1
    lam = np.log(2) / DECAY_HALF_LIFE
    g_t = g_lr + (g0 - g_lr) * np.exp(-lam * T[1:])
    per_worker = vals[-1] / row["2024"] * np.concatenate([[1], np.cumprod(1 + g_t)])
    share = working_age_path(wa, iso)
    return per_worker * share, share, dividend


def threshold_paths(thr):
    last = float(thr.threshold_gni_pc_usd.iloc[-1])
    out = {name: last * (1 + r) ** T for name, r in THRESHOLD_INFLATION.items()}
    out["real_constant_2024"] = np.full(len(T), last)
    return out


def population_paths(pop):
    paths = {}
    for _, row in pop.iterrows():
        iso = row.iso3
        g_now, g_end = POP_GROWTH_NOW[iso], POP_GROWTH_2100[iso]
        g = np.where(YEARS <= 2100,
                     g_now + (g_end - g_now) * (YEARS - BASE_YEAR) / (2100 - BASE_YEAR),
                     g_end)
        p = float(row[str(BASE_YEAR)]) * np.concatenate([[1], np.cumprod(1 + g[1:])])
        paths[iso] = p
    return paths


def first_cross(path, line):
    idx = np.where(path >= line)[0]
    return int(YEARS[idx[0]]) if len(idx) else None


def main():
    gdp, pop, thr, wa = load()
    demo_rows = []
    demo_effect = {}        # iso -> % effect of age structure (before frontier cap)
    us_yrs, us_vals = series(gdp, "USA")
    us = us_path(us_vals[-1])
    thr_paths = threshold_paths(thr)
    pop_paths = population_paths(pop)

    asean = gdp[gdp.iso3 != "USA"]
    forecasts = {}          # iso -> {model -> path}
    bands = {}              # iso -> (p10, p90)
    prob_cross = {}         # iso -> P(high income by year) under base threshold
    params = []

    for _, row in asean.iterrows():
        iso, name = row.iso3, row.country
        yrs, vals = series(gdp, iso)
        f = {}
        f["M1_loglinear"], g1 = m1_loglinear(yrs, vals)
        f["M2_recent_cagr"], g2 = m2_recent_cagr(yrs, vals)
        f["M3_decaying"] = m3_decaying(yrs, vals)
        f["M4_convergence"] = m4_convergence(iso, vals[-1], us)
        f["M5_logistic"] = m5_logistic(yrs, vals, us_yrs, us_vals, us)
        paths, sigma = m6_random_walk(yrs, vals)
        f["M6_rw_median"] = np.median(paths, axis=0)
        f["M7_demographic"], wa_share, dividend = m7_demographic(yrs, vals, wa, iso)
        demo_effect[iso] = (f["M7_demographic"] / f["M3_decaying"] - 1) * 100
        for y in [2024, 2050, 2075, 2100, 2124]:
            k = y - BASE_YEAR
            demo_rows.append({"country": name, "iso3": iso, "year": y,
                              "working_age_share": round(float(wa_share[k]), 3),
                              "M3_no_demography": round(float(f["M3_decaying"][k])),
                              "M7_demographic": round(float(f["M7_demographic"][k])),
                              "demographic_effect_pct": round(
                                  float(f["M7_demographic"][k] / f["M3_decaying"][k] - 1) * 100, 1),
                              "past_dividend_2000_24_pct_per_yr": round(dividend * 100, 2)})
        # frontier cap: trend extrapolations cannot run away from the US frontier
        cap = max(FRONTIER_CAP_MIN, 1.3 * vals[-1] / us_vals[-1]) * us
        for m in MODEL_NAMES:
            f[m] = np.minimum(f[m], cap)
        paths = np.minimum(paths, cap)
        f["M6_rw_median"] = np.median(paths, axis=0)
        f["Ensemble"] = np.exp(np.mean([np.log(f[m]) for m in MODEL_NAMES], axis=0))
        forecasts[iso] = f
        bands[iso] = (np.percentile(paths, 10, axis=0), np.percentile(paths, 90, axis=0))
        line = thr_paths["base_2.0%"]
        prob_cross[iso] = (np.maximum.accumulate(paths >= line, axis=1)).mean(axis=0)
        params.append({"country": name, "iso3": iso,
                       "M1_cagr_2000_24": round(g1, 4), "M2_cagr_2015_24": round(g2, 4),
                       "M6_sigma": round(sigma, 4),
                       "M4_steady_state_share_of_US": STEADY_STATE_SHARE[iso]})

    # ASEAN aggregate (population-weighted)
    agg = {}
    total_pop = sum(pop_paths.values())
    for m in list(MODEL_NAMES) + ["Ensemble"]:
        agg[m] = sum(forecasts[i][m] * pop_paths[i] for i in forecasts) / total_pop
    forecasts["ASEAN"] = agg

    # historical aggregate
    hist_years = [int(c) for c in gdp.columns if c.isdigit()]
    hist_agg = []
    for y in hist_years:
        num = sum(float(asean[asean.iso3 == i][str(y)].iloc[0]) *
                  float(pop[pop.iso3 == i][str(y)].iloc[0]) for i in asean.iso3)
        den = sum(float(pop[pop.iso3 == i][str(y)].iloc[0]) for i in asean.iso3)
        hist_agg.append(num / den)
    hist_agg = np.array(hist_agg)

    names = dict(zip(asean.iso3, asean.country))
    names["ASEAN"] = "ASEAN (pop-weighted)"

    # ------------------------------------------------------------ CSV outputs
    rows = []
    for iso, f in forecasts.items():
        for m, p in f.items():
            for y, v in zip(YEARS, p):
                rows.append((names[iso], iso, m, int(y), round(float(v), 1)))
    long = pd.DataFrame(rows, columns=["country", "iso3", "model", "year", "gdp_pc_usd"])
    long.to_csv(os.path.join(OUT, "forecast_all_models_long.csv"), index=False)

    milestones = [2024, 2030, 2040, 2050, 2075, 2100, 2124]
    snap = long[long.year.isin(milestones)].pivot_table(
        index=["country", "model"], columns="year", values="gdp_pc_usd")
    snap.round(0).to_csv(os.path.join(OUT, "forecast_milestones.csv"))
    real = snap.copy()
    for y in real.columns:
        real[y] = snap[y] / (1 + INFLATION_BASE) ** (y - BASE_YEAR)
    real.round(-1).to_csv(os.path.join(OUT, "forecast_milestones_real_2024usd.csv"))

    thr_df = pd.DataFrame({"year": YEARS, **{k: np.round(v, 0) for k, v in thr_paths.items()}})
    thr_df.to_csv(os.path.join(OUT, "high_income_threshold_projection.csv"), index=False)

    pop_df = pd.DataFrame({"year": YEARS, **{names[i]: np.round(v, 2) for i, v in pop_paths.items()},
                           "ASEAN_total": np.round(total_pop, 2)})
    pop_df.to_csv(os.path.join(OUT, "population_projection_millions.csv"), index=False)

    cross_rows = []
    for iso, f in forecasts.items():
        for m, p in f.items():
            r = {"country": names[iso], "model": m}
            for tname, tline in thr_paths.items():
                if tname == "real_constant_2024":
                    continue
                r[f"cross_{tname}"] = first_cross(p, tline) or ">2124"
            cross_rows.append(r)
    cross = pd.DataFrame(cross_rows)
    cross.to_csv(os.path.join(OUT, "high_income_crossing_year.csv"), index=False)

    prob_rows = []
    for iso, pc in prob_cross.items():
        r = {"country": names[iso]}
        for y in [2030, 2040, 2050, 2075, 2100, 2124]:
            r[f"P_by_{y}"] = round(float(pc[y - BASE_YEAR]), 3)
        prob_rows.append(r)
    pd.DataFrame(prob_rows).to_csv(os.path.join(OUT, "high_income_probability_M6.csv"), index=False)
    pd.DataFrame(demo_rows).to_csv(os.path.join(OUT, "demographic_effect_by_country.csv"), index=False)
    pd.DataFrame(params).to_csv(os.path.join(OUT, "model_parameters.csv"), index=False)

    # ------------------------------------------------------------ charts
    colors = {"M1_loglinear": "#1f77b4", "M2_recent_cagr": "#ff7f0e",
              "M3_decaying": "#2ca02c", "M4_convergence": "#d62728",
              "M5_logistic": "#9467bd", "M6_rw_median": "#8c564b",
              "M7_demographic": "#e377c2",
              "Ensemble": "#111111"}

    def plot_country(ax, iso, hist_y, hist_v, legend=False):
        f = forecasts[iso]
        if iso in bands:
            ax.fill_between(YEARS, bands[iso][0], bands[iso][1], color="#8c564b",
                            alpha=0.12, label="M6 10–90% band")
        for m, p in f.items():
            ax.plot(YEARS, p, color=colors[m], lw=2.4 if m == "Ensemble" else 1.2,
                    ls="-" if m == "Ensemble" else "--",
                    label=MODEL_NAMES.get(m, "Ensemble (geo-mean)"))
        ax.plot(hist_y, hist_v, "ko-", ms=3, lw=1.5, label="Historical")
        ax.fill_between(YEARS, thr_paths["low_1.5%"], thr_paths["high_3.0%"],
                        color="gold", alpha=0.25, label="High-income line (1.5–3% infl.)")
        ax.plot(YEARS, thr_paths["base_2.0%"], color="goldenrod", lw=2,
                label="High-income line (2% infl.)")
        ax.plot(YEARS, thr_paths["real_constant_2024"], color="goldenrod", lw=1,
                ls=":", label="Threshold 2024 (no inflation)")
        ax.set_yscale("log")
        ax.set_title(names[iso], fontsize=11)
        ax.grid(alpha=.3, which="both")
        ax.set_xlim(2000, YEARS[-1])
        if legend:
            ax.legend(fontsize=7, loc="upper left")

    # ASEAN aggregate
    fig, ax = plt.subplots(figsize=(12, 7))
    plot_country(ax, "ASEAN", hist_years, hist_agg, legend=True)
    ax.set_ylabel("GDP per capita, nominal USD (log scale)")
    ax.set_title("ASEAN GDP per capita forecast 2025–2124: 7 models vs inflation-indexed high-income threshold")
    fig.tight_layout()
    fig.savefig(os.path.join(OUT, "asean_aggregate_forecast.png"), dpi=130)
    plt.close(fig)

    # country grid
    isos = list(asean.iso3)
    fig, axes = plt.subplots(4, 3, figsize=(16, 18))
    for ax, iso in zip(axes.flat, isos):
        y, v = series(gdp, iso)
        plot_country(ax, iso, y, v)
    ax_last = axes.flat[len(isos)]
    h, l = axes.flat[0].get_legend_handles_labels()
    ax_last.legend(h, l, loc="center", fontsize=9)
    ax_last.axis("off")
    fig.suptitle("ASEAN member states — GDP per capita forecasts (nominal USD, log scale)", fontsize=14)
    fig.tight_layout(rect=[0, 0, 1, 0.98])
    fig.savefig(os.path.join(OUT, "country_forecasts_grid.png"), dpi=110)
    plt.close(fig)

    # Ensemble as multiple of high-income line
    fig, ax = plt.subplots(figsize=(12, 7))
    for iso in isos + ["ASEAN"]:
        ratio = forecasts[iso]["Ensemble"] / thr_paths["base_2.0%"]
        ax.plot(YEARS, ratio, lw=2.5 if iso == "ASEAN" else 1.3,
                color="black" if iso == "ASEAN" else None, label=names[iso])
    ax.axhline(1, color="goldenrod", lw=2, label="High-income threshold")
    ax.set_yscale("log")
    ax.set_ylabel("Ensemble GDP pc ÷ high-income threshold (2% infl.)")
    ax.set_title("Distance to high-income status (Ensemble forecast)")
    ax.grid(alpha=.3, which="both")
    ax.legend(fontsize=8, ncol=2)
    fig.tight_layout()
    fig.savefig(os.path.join(OUT, "ratio_to_high_income.png"), dpi=130)
    plt.close(fig)

    # crossing-year heatmap (base inflation)
    ordered = isos + ["ASEAN"]
    models = list(MODEL_NAMES) + ["Ensemble"]
    mat = np.full((len(ordered), len(models)), np.nan)
    for i, iso in enumerate(ordered):
        for j, m in enumerate(models):
            c = first_cross(forecasts[iso][m], thr_paths["base_2.0%"])
            mat[i, j] = c if c else np.nan
    fig, ax = plt.subplots(figsize=(12, 7))
    im = ax.imshow(np.where(np.isnan(mat), 2130, mat), cmap="RdYlGn_r", vmin=2024, vmax=2130,
                   aspect="auto")
    for i in range(len(ordered)):
        for j in range(len(models)):
            v = mat[i, j]
            ax.text(j, i, ">2124" if np.isnan(v) else ("already" if v == 2024 else int(v)),
                    ha="center", va="center", fontsize=8)
    ax.set_xticks(range(len(models)), [m.split("_")[0] if m != "Ensemble" else "Ens." for m in models])
    ax.set_yticks(range(len(ordered)), [names[i] for i in ordered])
    ax.set_title("Year GDP pc first exceeds high-income threshold (threshold indexed at 2%/yr)")
    fig.colorbar(im, ax=ax, label="year")
    fig.tight_layout()
    fig.savefig(os.path.join(OUT, "crossing_year_heatmap.png"), dpi=130)
    plt.close(fig)

    # demographic chart: working-age share and M7 effect per country
    fig, (ax1, ax2) = plt.subplots(1, 2, figsize=(16, 7))
    cmap = plt.get_cmap("tab20")
    for n, iso in enumerate(isos):
        c, ls = cmap(n * 2 % 20), "-" if n < 10 else "--"
        ax1.plot(YEARS, working_age_path(wa, iso) * 100, color=c, ls=ls, label=names[iso])
        ax2.plot(YEARS, demo_effect[iso], color=c, ls=ls, label=names[iso])
    ax1.set_title("Working-age (15-64) share of population, %")
    ax2.set_title("Demographic effect: M7 vs M3 (same productivity path), %")
    ax2.axhline(0, color="k", lw=.8)
    for ax in (ax1, ax2):
        ax.grid(alpha=.3)
        ax.set_xlim(YEARS[0], YEARS[-1])
    ax2.legend(fontsize=8, ncol=2)
    fig.tight_layout()
    fig.savefig(os.path.join(OUT, "demographic_effect.png"), dpi=120)
    plt.close(fig)

    print(snap.round(0).to_string())
    print()
    print(cross.to_string(index=False))
    print()
    print(pd.DataFrame(prob_rows).to_string(index=False))
    print()
    print(pd.DataFrame(params).to_string(index=False))


if __name__ == "__main__":
    main()
