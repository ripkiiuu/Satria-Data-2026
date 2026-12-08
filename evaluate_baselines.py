"""Bandingkan LSTM GLUCAST dengan metode prediksi konvensional.

Semua metode dinilai pada jendela testing yang identik dengan
evaluate_multifeature.py (read_patient + loop indeks yang sama), horizon 30 menit.

Metode konvensional:
  1. Persistence     : glukosa 30 menit lagi = glukosa sekarang
                       (setara cek glukometer lalu menganggap nilainya tetap).
  2. Tren linear     : garis lurus dari 30 menit terakhir diperpanjang 30 menit
                       (cara manual membaca arah naik/turun).
  3. Regresi linear  : model autoregresif linear (AR) 48 lag glukosa,
                       dilatih pada data training — metode statistik klasik.

LSTM dihitung bila TensorFlow tersedia. Jika tidak, metrik LSTM dibaca dari
results/evaluasi_multifeature_summary.json dan metrik klinisnya ditandai kosong.

Keluaran: results/evaluasi_pembanding.json dan results/evaluasi_pembanding.csv
"""

import glob
import json
import os

import joblib
import numpy as np
import pandas as pd
from sklearn.linear_model import Ridge

from glucast_data import FEATURES, HORIZON_STEPS, LOOKBACK, read_patient

DATA_DIR = os.path.dirname(os.path.abspath(__file__))
RESULTS_DIR = os.path.join(DATA_DIR, "results")
MODEL_PATH = os.path.join(DATA_DIR, "models", "glucast_lstm_final.keras")
SCALER_PATH = os.path.join(DATA_DIR, "models", "glucast_final_scaler.pkl")
LSTM_SUMMARY = os.path.join(RESULTS_DIR, "evaluasi_multifeature_summary.json")
HYPO = 70.0
TREND_STEPS = 6  # 30 menit terakhir


# ── Metrik ────────────────────────────────────────────────────────────────

def clarke_zones(ref: np.ndarray, pred: np.ndarray) -> dict:
    """Clarke Error Grid (Clarke dkk., 1987). Persentase titik per zona A–E."""
    zones = []
    for r, p in zip(ref, pred):
        if (r <= 70 and p <= 70) or (0.8 * r <= p <= 1.2 * r):
            zones.append("A")
        elif (r >= 180 and p <= 70) or (r <= 70 and p >= 180):
            zones.append("E")
        elif (70 <= r <= 290 and p >= r + 110) or (130 <= r <= 180 and p <= (7 / 5) * r - 182):
            zones.append("C")
        elif (r >= 240 and 70 <= p <= 180) or (r <= 175 / 3 and 70 <= p <= 180) \
                or (175 / 3 <= r <= 70 and p >= (6 / 5) * r):
            zones.append("D")
        else:
            zones.append("B")
    zones = np.asarray(zones)
    out = {z: round(float(np.mean(zones == z)) * 100, 2) for z in "ABCDE"}
    out["A+B"] = round(out["A"] + out["B"], 2)
    return out


def early_hypo(current: np.ndarray, actual: np.ndarray, pred: np.ndarray) -> dict:
    """Peringatan dini: kejadian saat glukosa sekarang >= 70 tetapi 30 menit lagi < 70.

    sensitivitas = porsi kejadian tersebut yang diprediksi < 70
    presisi      = dari semua alarm baru (sekarang >= 70, prediksi < 70), porsi yang benar
    """
    normal_now = current >= HYPO
    event = normal_now & (actual < HYPO)
    alarm = normal_now & (pred < HYPO)
    tp = int(np.sum(event & alarm))
    n_event = int(np.sum(event))
    n_alarm = int(np.sum(alarm))
    return {
        "kejadian": n_event,
        "terdeteksi": tp,
        "sensitivitas": round(tp / n_event * 100, 2) if n_event else None,
        "alarm": n_alarm,
        "presisi": round(tp / n_alarm * 100, 2) if n_alarm else None,
    }


def evaluate(current, actual, pred) -> dict:
    err = pred - actual
    nz = actual != 0
    return {
        "RMSE": round(float(np.sqrt(np.mean(err ** 2))), 2),
        "MAE": round(float(np.mean(np.abs(err))), 2),
        "MAPE": round(float(np.mean(np.abs(err[nz] / actual[nz])) * 100), 2),
        "n": int(len(actual)),
        "clarke": clarke_zones(actual, pred),
        "hipo_dini": early_hypo(current, actual, pred),
    }


# ── Data ──────────────────────────────────────────────────────────────────

def windows(frame: pd.DataFrame):
    """Jendela (48 × 6) dan target mg/dL, sama persis dengan evaluasi LSTM."""
    raw = frame.to_numpy(dtype=np.float32)
    xs, ys = [], []
    for index in range(LOOKBACK, len(raw) - HORIZON_STEPS + 1):
        xs.append(raw[index - LOOKBACK:index])
        ys.append(raw[index + HORIZON_STEPS - 1, 0])
    return np.asarray(xs, dtype=np.float32), np.asarray(ys, dtype=np.float32)


def trend_forecast(glucose_windows: np.ndarray) -> np.ndarray:
    t = np.arange(TREND_STEPS, dtype=np.float32)
    recent = glucose_windows[:, -TREND_STEPS:]
    slope = np.polyfit(t, recent.T, 1)[0]
    pred = recent[:, -1] + slope * HORIZON_STEPS
    return np.clip(pred, 40, 400)


def load_lstm():
    try:
        import tensorflow as tf  # noqa: WPS433
    except Exception as exc:  # TensorFlow tidak tersedia / diblokir OS
        print(f"[INFO] TensorFlow tidak tersedia ({type(exc).__name__}); LSTM memakai ringkasan tersimpan.")
        return None, None
    scaler = joblib.load(SCALER_PATH)
    model = tf.keras.models.load_model(MODEL_PATH)
    return model, scaler


# ── Main ──────────────────────────────────────────────────────────────────

METHODS = {
    "persistence": {
        "nama": "Persistence (naif)",
        "jenis": "konvensional",
        "deskripsi": "Nilai 30 menit lagi dianggap sama dengan pembacaan terakhir, seperti cek glukometer sekali lalu diasumsikan stabil.",
    },
    "tren_linear": {
        "nama": "Tren linear 30 menit",
        "jenis": "konvensional",
        "deskripsi": "Arah naik/turun 30 menit terakhir diperpanjang lurus 30 menit ke depan.",
    },
    "regresi_linear": {
        "nama": "Regresi linear (AR-48)",
        "jenis": "konvensional",
        "deskripsi": "Model statistik autoregresif linear dari 48 pembacaan glukosa terakhir, dilatih pada data training.",
    },
    "lstm": {
        "nama": "GLUCAST LSTM 6 fitur",
        "jenis": "glucast",
        "deskripsi": "Deep learning LSTM dengan 48 langkah × 6 fitur (glukosa, karbohidrat, bolus, basal, detak jantung, langkah).",
    },
}


def main() -> None:
    # Regresi linear dilatih pada seluruh data training (glukosa saja, mg/dL).
    train_x, train_y = [], []
    for path in sorted(glob.glob(os.path.join(DATA_DIR, "*-ws-training.xml"))):
        X, y = windows(read_patient(path))
        if len(X):
            train_x.append(X[:, :, 0])
            train_y.append(y)
    ar = Ridge(alpha=1.0).fit(np.concatenate(train_x), np.concatenate(train_y))

    model, scaler = load_lstm()

    collected = {key: {"current": [], "actual": [], "pred": []} for key in METHODS}
    per_patient = {}

    for path in sorted(glob.glob(os.path.join(DATA_DIR, "*-ws-testing.xml"))):
        patient = os.path.basename(path).split("-")[0]
        frame = read_patient(path)
        if len(frame) < LOOKBACK + HORIZON_STEPS:
            continue
        X, actual = windows(frame)
        glucose = X[:, :, 0]
        current = glucose[:, -1]

        preds = {
            "persistence": current.copy(),
            "tren_linear": trend_forecast(glucose),
            "regresi_linear": ar.predict(glucose).astype(np.float32),
        }
        if model is not None:
            gmin, gmax = float(scaler.data_min_[0]), float(scaler.data_max_[0])
            scaled = scaler.transform(frame).astype(np.float32)
            Xs = np.asarray([scaled[i - LOOKBACK:i] for i in range(LOOKBACK, len(scaled) - HORIZON_STEPS + 1)])
            preds["lstm"] = model.predict(Xs, verbose=0).reshape(-1) * (gmax - gmin) + gmin

        per_patient[patient] = {}
        for key, pred in preds.items():
            per_patient[patient][key] = evaluate(current, actual, pred)
            collected[key]["current"].append(current)
            collected[key]["actual"].append(actual)
            collected[key]["pred"].append(pred)
        print(f"[OK] {patient}: n={len(actual)}  " + "  ".join(
            f"{k}={v['RMSE']:.2f}" for k, v in per_patient[patient].items()))

    overall = {}
    for key, parts in collected.items():
        if parts["actual"]:
            overall[key] = evaluate(*(np.concatenate(parts[name]) for name in ("current", "actual", "pred")))

    lstm_source = "dihitung ulang"
    if "lstm" not in overall:
        with open(LSTM_SUMMARY, encoding="utf-8") as fh:
            saved = json.load(fh)
        overall["lstm"] = {**saved["overall"], "clarke": None, "hipo_dini": None}
        for pid, metrics in saved.get("per_patient", {}).items():
            per_patient.setdefault(pid, {})["lstm"] = {**metrics, "clarke": None, "hipo_dini": None}
        lstm_source = "ringkasan evaluasi tersimpan (metrik klinis menunggu TensorFlow)"
        n_base = overall["persistence"]["n"]
        if overall["lstm"]["n"] != n_base:
            print(f"[WARN] n LSTM {overall['lstm']['n']} != n pembanding {n_base}")

    base = overall["persistence"]["RMSE"]
    for key, m in overall.items():
        m["peningkatan_vs_persistence_pct"] = round((base - m["RMSE"]) / base * 100, 2)

    summary = {
        "generated_at": pd.Timestamp.now(tz="UTC").isoformat(timespec="seconds"),
        "horizon_minutes": HORIZON_STEPS * 5,
        "lookback_steps": LOOKBACK,
        "features": FEATURES,
        "split": "testing (6 pasien OhioT1DM)",
        "lstm_source": lstm_source,
        "methods": METHODS,
        "overall": overall,
        "per_patient": per_patient,
    }
    os.makedirs(RESULTS_DIR, exist_ok=True)
    with open(os.path.join(RESULTS_DIR, "evaluasi_pembanding.json"), "w", encoding="utf-8") as fh:
        json.dump(summary, fh, ensure_ascii=False, indent=2)

    rows = []
    for pid, methods in sorted(per_patient.items()):
        for key, m in methods.items():
            rows.append({"Pasien": pid, "Metode": METHODS[key]["nama"], "RMSE": m["RMSE"],
                         "MAE": m["MAE"], "MAPE": m["MAPE"], "n": m["n"]})
    for key, m in overall.items():
        rows.append({"Pasien": "Semua", "Metode": METHODS[key]["nama"], "RMSE": m["RMSE"],
                     "MAE": m["MAE"], "MAPE": m["MAPE"], "n": m["n"]})
    pd.DataFrame(rows).to_csv(os.path.join(RESULTS_DIR, "evaluasi_pembanding.csv"), index=False)

    print("\n[RINGKASAN]")
    for key, m in overall.items():
        clarke = m.get("clarke") or {}
        hypo = m.get("hipo_dini") or {}
        print(f"  {METHODS[key]['nama']:<26} RMSE {m['RMSE']:6.2f}  MAE {m['MAE']:6.2f}  "
              f"Clarke A+B {clarke.get('A+B', '—')}  hipo-dini sens {hypo.get('sensitivitas', '—')}  "
              f"vs persistence {m['peningkatan_vs_persistence_pct']:+.1f}%")


if __name__ == "__main__":
    main()
