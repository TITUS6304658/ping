"""
ASEAN GDP per capita — 100-year forecast (2027–2126), several models compared,
against the World Bank high-income threshold indexed to inflation.

Run:  python forecast.py      (outputs -> ./output)

Design (v2, real terms)
-----------------------
* Every model projects REAL GDP per capita growth (constant 2026 USD).
  Extrapolating nominal-USD growth (v1) mixed in the 2000s commodity/FX boom
  and produced nonsense rankings, so it is no longer used.
* Growth slows as a country gets richer (convergence to the frontier), which is
  the main stylised fact of long-run growth.
* Nominal USD = real x (1 + USD inflation)^t.
* The high-income threshold is indexed at 1.5 / 2 / 3 % a year. With model
  inflation of 2 %, the "2 %" threshold is constant in base-year (2026) dollars.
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

BASE_YEAR = 2026                # start point = IMF WEO Oct 2026 estimate
HORIZON = 100
YEARS = np.arange(BASE_YEAR, BASE_YEAR + HORIZON + 1)
T = YEARS - BASE_YEAR
END = int(YEARS[-1])

# ---------------------------------------------------------------- assumptions
US_REAL_GROWTH = 0.013          # frontier real GDP per capita growth (US 2000-24 avg)
USD_INFLATION = 0.020           # converts real -> nominal
THRESHOLD_INFLATION = {"low_1.5%": 0.015, "base_2.0%": 0.020, "high_3.0%": 0.030}
FADE_HALF_LIFE = 25             # M1: years for growth premium over frontier to halve
MOMENTUM_HALF_LIFE = 50         # M2: slower fade of recent growth
TRAP_HALF_LIFE = 8              # M4: fast fade (middle-income trap)
BETA_UNCONDITIONAL = 0.01       # M3: catch-up speed (~1 %/yr, empirical post-1960)
MAX_GROWTH = 0.07               # no country sustains more than 7 % real per capita
SEVERE_AGEING_MULT = 1.5        # M5: working-age share falls 1.5x as fast (UN low-fertility-like)
FRONTIER_CAP = 1.0              # ceiling = max(1.0, 1.3 x current ratio) x US
MC_SIMS = 5000
RNG = np.random.default_rng(42)

POP_GROWTH_NOW = {"BRN": .008, "KHM": .011, "IDN": .008, "LAO": .013, "MYS": .011,
                  "MMR": .007, "PHL": .015, "SGP": .008, "THA": -.001, "VNM": .007,
                  "TLS": .014}
POP_GROWTH_2100 = {"BRN": -.004, "KHM": -.002, "IDN": -.004, "LAO": -.002, "MYS": -.004,
                   "MMR": -.005, "PHL": -.001, "SGP": -.006, "THA": -.010, "VNM": -.006,
                   "TLS": .002}

MODEL_NAMES = {
    "M1_trend_fade": "M1 Own trend, fading to frontier",
    "M2_momentum": "M2 Recent momentum (slow fade)",
    "M3_catch_up": "M3 Catch-up / convergence to US",
    "M4_trap": "M4 Middle-income trap (fast fade)",
    "M5_severe_ageing": "M5 Severe ageing (low-fertility, 1.5x share decline)",
    "M6_stochastic": "M6 Stochastic (median of 5,000 paths)",
}


def load():
    r = lambda f: pd.read_csv(os.path.join(DATA, f))
    return (r("gdp_per_capita_usd.csv"), r("population_millions.csv"),
            r("high_income_threshold.csv"), r("working_age_share.csv"),
            r("real_growth_volatility.csv"), r("gni_to_gdp_ratio.csv"))


def series(df, iso):
    row = df[df.iso3 == iso].iloc[0]
    yrs = np.array([int(c) for c in df.columns if c.isdigit()])
    return yrs, np.array([float(row[str(y)]) for y in yrs])


def path_from_growth(y0, g):
    """g: array of growth for years 1..HORIZON."""
    return y0 * np.concatenate([[1], np.cumprod(1 + g)])


def fade(g0, half_life):
    lam = np.log(2) / half_life
    return US_REAL_GROWTH + (g0 - US_REAL_GROWTH) * np.exp(-lam * T[1:])


# ---------------------------------------------------------------- models (real)
def m1_trend_fade(y0, g0):
    return path_from_growth(y0, fade(g0, FADE_HALF_LIFE))


def m2_momentum(y0, g_recent):
    return path_from_growth(y0, fade(g_recent, MOMENTUM_HALF_LIFE))


def m3_catch_up(y0, us):
    y = np.empty(len(T))
    y[0] = y0
    for k in range(1, len(T)):
        g = US_REAL_GROWTH + BETA_UNCONDITIONAL * np.log(us[k - 1] / y[k - 1])
        y[k] = y[k - 1] * (1 + np.clip(g, -0.02, MAX_GROWTH))
    return y


def m4_trap(y0, g0):
    return path_from_growth(y0, fade(min(g0, 0.04), TRAP_HALF_LIFE))


def working_age_path(wa, iso):
    row = wa[wa.iso3 == iso].iloc[0]
    yrs = np.array([2024, 2050, 2075, 2100])
    return np.interp(YEARS, yrs, [float(row[str(y)]) for y in yrs])


def working_age_base(wa, iso):
    return float(working_age_path(wa, iso)[0])


def demography(wa, iso):
    """Ageing layer applied to EVERY model.

    GDP/capita = output per working-age person x working-age (15-64) share.
    Past growth (2000-24) included a demographic dividend; it is removed from
    the starting growth rate, and the projected share then scales each path.
    Returns (dividend per year, share-ratio path, share path).
    """
    row = wa[wa.iso3 == iso].iloc[0]
    dividend = np.log(row["2024"] / row["2000"]) / 24
    share = working_age_path(wa, iso)
    return dividend, share / share[0], share


def m6_stochastic(y0, g0, sigma):
    drift = np.log1p(fade(g0, FADE_HALF_LIFE))
    shocks = RNG.normal(drift - 0.5 * sigma ** 2, sigma, size=(MC_SIMS, HORIZON))
    return y0 * np.exp(np.concatenate([np.zeros((MC_SIMS, 1)), np.cumsum(shocks, 1)], 1))


# ---------------------------------------------------------------- helpers
def population_paths(pop):
    out = {}
    for _, row in pop.iterrows():
        a, b = POP_GROWTH_NOW[row.iso3], POP_GROWTH_2100[row.iso3]
        g = np.where(YEARS <= 2100, a + (b - a) * T / (2100 - BASE_YEAR), b)
        p0 = float(row["2024"]) * (1 + a) ** (BASE_YEAR - 2024)
        out[row.iso3] = p0 * np.concatenate([[1], np.cumprod(1 + g[1:])])
    return out


def threshold_real(thr):
    """Threshold in constant 2026 USD under each indexation scenario."""
    # latest published threshold, indexed to the base year at 2 %
    last = float(thr.threshold_gni_pc_usd.iloc[-1]) * (1 + USD_INFLATION) ** (BASE_YEAR - int(thr.data_year.iloc[-1]))
    return {k: last * ((1 + r) / (1 + USD_INFLATION)) ** T for k, r in THRESHOLD_INFLATION.items()}


def first_cross(path, line):
    idx = np.where(path >= line)[0]
    return int(YEARS[idx[0]]) if len(idx) else None


def implied_cagr(path, start, end):
    return (path[end - BASE_YEAR] / path[start - BASE_YEAR]) ** (1 / (end - start)) - 1


def main():
    gdp, pop, thr, wa, rg, gni = load()
    gni_ratio = dict(zip(gni.iso3, gni.gni_to_gdp))
    _, us_vals = series(gdp, "USA")
    us = us_vals[-1] * (1 + US_REAL_GROWTH) ** T
    thr_r = threshold_real(thr)
    pop_paths = population_paths(pop)
    asean = gdp[gdp.iso3 != "USA"]
    names = dict(zip(asean.iso3, asean.country))
    names["ASEAN"] = "ASEAN (pop-weighted)"

    forecasts, bands, prob, demo_rows, demo_effect = {}, {}, {}, [], {}
    for _, row in asean.iterrows():
        iso = row.iso3
        _, vals = series(gdp, iso)
        y0 = vals[-1]
        g = rg[rg.iso3 == iso].iloc[0]
        g_long, g_recent, sigma = g.real_gdp_pc_growth_2000_24, g.real_gdp_pc_growth_2015_24, g.annual_volatility
        g0 = 0.5 * (g_long + g_recent)
        dividend, sr, share = demography(wa, iso)
        g0_p, gr_p = g0 - dividend, g_recent - dividend   # productivity (per worker) growth
        sr_severe = 1 + SEVERE_AGEING_MULT * (sr - 1)

        no_demo = m1_trend_fade(y0, g0)                     # for comparison only
        f = {"M1_trend_fade": m1_trend_fade(y0, g0_p) * sr,
             "M2_momentum": m2_momentum(y0, gr_p) * sr,
             "M3_catch_up": m3_catch_up(y0, us) * sr,
             "M4_trap": m4_trap(y0, g0_p) * sr,
             "M5_severe_ageing": m1_trend_fade(y0, g0_p) * sr_severe}
        paths = m6_stochastic(y0, g0_p, sigma) * sr

        cap = max(FRONTIER_CAP, 1.3 * y0 / us[0]) * us
        demo_effect[iso] = (f["M1_trend_fade"] / no_demo - 1) * 100   # before frontier cap
        for m in f:
            f[m] = np.minimum(f[m], cap)
        no_demo = np.minimum(no_demo, cap)
        paths = np.minimum(paths, cap)
        f["M6_stochastic"] = np.median(paths, axis=0)
        f["Ensemble"] = np.exp(np.mean([np.log(f[m]) for m in MODEL_NAMES], axis=0))
        forecasts[iso] = f
        bands[iso] = np.percentile(paths, [10, 90], axis=0)
        prob[iso] = np.maximum.accumulate(paths * gni_ratio[iso] >= thr_r["base_2.0%"], axis=1).mean(0)
        for y in [2050, 2075, 2100, END]:
            k = y - BASE_YEAR
            demo_rows.append({"country": names[iso], "year": y,
                              "working_age_share": round(float(share[k]), 3),
                              "M1_without_ageing": round(float(no_demo[k])),
                              "M1_with_ageing": round(float(f["M1_trend_fade"][k])),
                              "M5_severe_ageing": round(float(f["M5_severe_ageing"][k])),
                              "ageing_effect_pct": round(float(demo_effect[iso][k]), 1),
                              "past_dividend_pct_per_yr": round(dividend * 100, 2)})

    total = sum(pop_paths.values())
    forecasts["ASEAN"] = {m: sum(forecasts[i][m] * pop_paths[i] for i in pop_paths) / total
                          for m in list(MODEL_NAMES) + ["Ensemble"]}

    # ------------------------------------------------------------ tables
    rows = [(names[i], i, m, int(y), round(float(v), 1))
            for i, f in forecasts.items() for m, p in f.items() for y, v in zip(YEARS, p)]
    long = pd.DataFrame(rows, columns=["country", "iso3", "model", "year", "gdp_pc_real_2026usd"])
    long["gdp_pc_nominal_usd"] = (long.gdp_pc_real_2026usd *
                                 (1 + USD_INFLATION) ** (long.year - BASE_YEAR)).round(0)
    long.to_csv(os.path.join(OUT, "forecast_all_models_long.csv"), index=False)

    ms = [BASE_YEAR, 2030, 2040, 2050, 2075, 2100, END]
    sub = long[long.year.isin(ms)]
    sub.pivot_table(index=["country", "model"], columns="year",
                    values="gdp_pc_real_2026usd").round(-1).to_csv(
        os.path.join(OUT, "forecast_milestones_real_2026usd.csv"))
    sub.pivot_table(index=["country", "model"], columns="year",
                    values="gdp_pc_nominal_usd").round(-1).to_csv(
        os.path.join(OUT, "forecast_milestones_nominal.csv"))

    pd.DataFrame({"year": YEARS, **{k + "_real2026usd": v.round(0) for k, v in thr_r.items()},
                  **{k + "_nominal": (thr_r[k] * (1 + USD_INFLATION) ** T).round(0) for k in thr_r}}
                 ).to_csv(os.path.join(OUT, "high_income_threshold_projection.csv"), index=False)

    # GNI-equivalent comparison (World Bank thresholds are GNI per capita)
    agg_ratio = sum(gni_ratio[i] * pop_paths[i][0] * forecasts[i]["Ensemble"][0] for i in pop_paths) / \
        sum(pop_paths[i][0] * forecasts[i]["Ensemble"][0] for i in pop_paths)
    gni_ratio["ASEAN"] = agg_ratio
    cross = pd.DataFrame([{"country": names[i], "model": m,
                           **{f"cross_{k}": first_cross(p * gni_ratio[i], v) or f">{END}" for k, v in thr_r.items()}}
                          for i, f in forecasts.items() for m, p in f.items()])
    cross.to_csv(os.path.join(OUT, "high_income_crossing_year.csv"), index=False)

    pd.DataFrame([{"country": names[i], **{f"P_by_{y}": round(float(p[y - BASE_YEAR]), 3)
                                          for y in [2030, 2040, 2050, 2075, 2100, END]}}
                  for i, p in prob.items()]).to_csv(
        os.path.join(OUT, "high_income_probability_M6.csv"), index=False)
    pd.DataFrame(demo_rows).to_csv(os.path.join(OUT, "demographic_effect_by_country.csv"), index=False)
    pd.DataFrame({"year": YEARS, **{names[i]: v.round(2) for i, v in pop_paths.items()},
                  "ASEAN_total": total.round(2)}).to_csv(
        os.path.join(OUT, "population_projection_millions.csv"), index=False)

    # "old before rich": income when the population becomes aged (65+ >= 14 %) / super-aged (21 %)
    age = pd.read_csv(os.path.join(DATA, "ageing_milestones.csv"))
    hist_real = {"THA": 6910 * (1 + USD_INFLATION) ** 4, "SGP": 72800 * (1 + USD_INFLATION) ** 5}
    old_rows = []
    for _, a in age.iterrows():
        r = {"country": names[a.iso3]}
        for col, lab in [("aged_14pct_year", "aged"), ("super_aged_21pct_year", "super_aged")]:
            y = int(a[col])
            if y < BASE_YEAR:
                v = hist_real.get(a.iso3)
            elif y <= END:
                v = float(forecasts[a.iso3]["Ensemble"][y - BASE_YEAR])
            else:
                v = None
            r[f"{lab}_year"] = y
            r[f"gdp_pc_at_{lab}_real2026usd"] = round(v, -1) if v else None
            r[f"high_income_at_{lab}"] = bool(v and v * gni_ratio[a.iso3] >= thr_r["base_2.0%"][max(0, y - BASE_YEAR)])
        old_rows.append(r)
    pd.DataFrame(old_rows).to_csv(os.path.join(OUT, "old_before_rich.csv"), index=False)

    # sanity check: implied real growth by period (Ensemble)
    sanity = pd.DataFrame([{"country": names[i],
                            f"{BASE_YEAR}-50": round(implied_cagr(f["Ensemble"], BASE_YEAR, 2050) * 100, 2),
                            "2050-75": round(implied_cagr(f["Ensemble"], 2050, 2075) * 100, 2),
                            f"2075-{END}": round(implied_cagr(f["Ensemble"], 2075, END) * 100, 2),
                            f"ratio_to_US_{BASE_YEAR}": round(f["Ensemble"][0] / us[0], 3),
                            f"ratio_to_US_{END}": round(f["Ensemble"][-1] / us[-1], 3)}
                           for i, f in forecasts.items()])
    sanity.to_csv(os.path.join(OUT, "sanity_check_growth.csv"), index=False)

    # ------------------------------------------------------------ charts
    colors = dict(zip(list(MODEL_NAMES) + ["Ensemble"],
                      ["#1f77b4", "#ff7f0e", "#2ca02c", "#d62728", "#e377c2", "#8c564b", "#111111"]))

    def plot(ax, iso, legend=False):
        f = forecasts[iso]
        if iso in bands:
            ax.fill_between(YEARS, *bands[iso], color="#8c564b", alpha=.12, label="M6 10–90% band")
        for m, p in f.items():
            ax.plot(YEARS, p, color=colors[m], lw=2.4 if m == "Ensemble" else 1.2,
                    ls="-" if m == "Ensemble" else "--", label=MODEL_NAMES.get(m, "Ensemble"))
        if iso != "ASEAN":
            hy, hv = series(gdp, iso)
            hv = hv * (1 + USD_INFLATION) ** (BASE_YEAR - hy)  # rough conversion to 2026 USD
            ax.plot(hy, hv, "ko-", ms=3, lw=1.3, label="Historical (approx. 2026 USD)")
        ax.fill_between(YEARS, thr_r["low_1.5%"], thr_r["high_3.0%"], color="gold", alpha=.25,
                        label="High-income line, 1.5–3% indexation")
        ax.plot(YEARS, thr_r["base_2.0%"], color="goldenrod", lw=2, label="High-income line, 2%")
        ax.set_yscale("log")
        ax.set_xlim(2000, YEARS[-1])
        ax.grid(alpha=.3, which="both")
        ax.set_title(names[iso], fontsize=11)
        if legend:
            ax.legend(fontsize=7, loc="upper left")

    fig, ax = plt.subplots(figsize=(12, 7))
    plot(ax, "ASEAN", legend=True)
    ax.set_ylabel("GDP per capita, constant 2026 USD (log)")
    ax.set_title(f"ASEAN GDP per capita {BASE_YEAR+1}–{END} (real, {BASE_YEAR} USD): 6 models vs high-income threshold")
    fig.tight_layout(); fig.savefig(os.path.join(OUT, "asean_aggregate_forecast.png"), dpi=130); plt.close(fig)

    isos = list(asean.iso3)
    fig, axes = plt.subplots(4, 3, figsize=(16, 18))
    for ax, iso in zip(axes.flat, isos):
        plot(ax, iso)
    h, l = axes.flat[0].get_legend_handles_labels()
    axes.flat[len(isos)].legend(h, l, loc="center", fontsize=9)
    axes.flat[len(isos)].axis("off")
    fig.suptitle("GDP per capita by country, constant 2026 USD (log scale)", fontsize=14)
    fig.tight_layout(rect=[0, 0, 1, .98]); fig.savefig(os.path.join(OUT, "country_forecasts_grid.png"), dpi=110); plt.close(fig)

    fig, ax = plt.subplots(figsize=(12, 7))
    cmap = plt.get_cmap("tab10")
    for n, iso in enumerate(isos + ["ASEAN"]):
        ax.plot(YEARS, forecasts[iso]["Ensemble"], lw=2.6 if iso == "ASEAN" else 1.4,
                color="k" if iso == "ASEAN" else cmap(n % 10),
                ls="--" if n >= 10 and iso != "ASEAN" else "-", label=names[iso])
    ax.plot(YEARS, thr_r["base_2.0%"], color="goldenrod", lw=3, label="High-income threshold")
    ax.set_yscale("log"); ax.grid(alpha=.3, which="both")
    ax.set_ylabel("GDP per capita, constant 2026 USD (log)")
    ax.set_title("Ensemble forecast by country (real 2026 USD)")
    ax.legend(fontsize=8, ncol=2); fig.tight_layout()
    fig.savefig(os.path.join(OUT, "ensemble_by_country.png"), dpi=130); plt.close(fig)

    order, models = isos + ["ASEAN"], list(MODEL_NAMES) + ["Ensemble"]
    mat = np.array([[first_cross(forecasts[i][m] * gni_ratio[i], thr_r["base_2.0%"]) or np.nan for m in models]
                    for i in order], float)
    fig, ax = plt.subplots(figsize=(12, 7))
    im = ax.imshow(np.nan_to_num(mat, nan=END + 6), cmap="RdYlGn_r", vmin=BASE_YEAR, vmax=END + 6, aspect="auto")
    for i in range(len(order)):
        for j in range(len(models)):
            v = mat[i, j]
            ax.text(j, i, f">{END}" if np.isnan(v) else ("already" if v == BASE_YEAR else int(v)),
                    ha="center", va="center", fontsize=8)
    ax.set_xticks(range(len(models)), [m.split("_")[0] if m != "Ensemble" else "Ens." for m in models])
    ax.set_yticks(range(len(order)), [names[i] for i in order])
    ax.set_title("Year GNI pc (GDP pc x GNI/GDP) first exceeds high-income threshold (indexed 2%/yr)")
    fig.colorbar(im, ax=ax, label="year"); fig.tight_layout()
    fig.savefig(os.path.join(OUT, "crossing_year_heatmap.png"), dpi=130); plt.close(fig)

    fig, (a1, a2) = plt.subplots(1, 2, figsize=(16, 7))
    for n, iso in enumerate(isos):
        c, ls = cmap(n % 10), "--" if n >= 10 else "-"
        a1.plot(YEARS, working_age_path(wa, iso) * 100, color=c, ls=ls, label=names[iso])
        a2.plot(YEARS, demo_effect[iso],
                color=c, ls=ls, label=names[iso])
    a1.set_title("Working-age (15-64) share, %"); a2.set_title("Ageing effect on GDP per capita (M1 with vs without), %")
    a2.axhline(0, color="k", lw=.8)
    for a in (a1, a2):
        a.grid(alpha=.3); a.set_xlim(YEARS[0], YEARS[-1])
    a2.legend(fontsize=8, ncol=2); fig.tight_layout()
    fig.savefig(os.path.join(OUT, "demographic_effect.png"), dpi=120); plt.close(fig)

    ens = sub[sub.model == "Ensemble"].pivot_table(index="country", columns="year",
                                                   values="gdp_pc_real_2026usd")
    print(ens.round(-1).astype(int).sort_values(END, ascending=False).to_string())
    print(cross.pivot(index="country", columns="model", values="cross_base_2.0%").to_string())
    print(sanity.to_string(index=False))


if __name__ == "__main__":
    main()
