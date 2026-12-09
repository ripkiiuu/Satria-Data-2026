"""Evaluate the six-feature GLUCAST LSTM on the testing split."""

import glob
import hashlib
import json
import os

import joblib
import numpy as np
import pandas as pd
import tensorflow as tf

from glucast_data import FEATURES, HORIZON_STEPS, LOOKBACK, read_patient

DATA_DIR = os.path.dirname(os.path.abspath(__file__))
MODEL_PATH = os.path.join(DATA_DIR, "models", "glucast_lstm_final.keras")
SCALER_PATH = os.path.join(DATA_DIR, "models", "glucast_final_scaler.pkl")
RESULTS_DIR = os.path.join(DATA_DIR, "results")
MODEL_NAME = "LSTM 6 fitur"


def fingerprint(path: str) -> str:
    sha = hashlib.sha1()
    with open(path, "rb") as fh:
        for chunk in iter(lambda: fh.read(65536), b""):
            sha.update(chunk)
    return sha.hexdigest()[:10]


def metrics(actual: np.ndarray, predicted: np.ndarray) -> dict:
    errors = predicted - actual
    rmse = float(np.sqrt(np.mean(errors ** 2)))
    mae = float(np.mean(np.abs(errors)))
    nonzero = actual != 0
    mape = float(np.mean(np.abs(errors[nonzero] / actual[nonzero])) * 100)
    return {
        "RMSE": round(rmse, 2),
        "MAE": round(mae, 2),
        "MAPE": round(mape, 2),
        "n": int(len(actual)),
    }


def main() -> None:
    scaler = joblib.load(SCALER_PATH)
    if getattr(scaler, "n_features_in_", 0) != len(FEATURES):
        raise RuntimeError(f"Scaler has {getattr(scaler, 'n_features_in_', None)} features, expected {len(FEATURES)}")
    model = tf.keras.models.load_model(MODEL_PATH)
    if tuple(model.input_shape[1:]) != (LOOKBACK, len(FEATURES)):
        raise RuntimeError(f"Model shape {model.input_shape[1:]} does not match ({LOOKBACK}, {len(FEATURES)})")

    glucose_min = float(scaler.data_min_[0])
    glucose_max = float(scaler.data_max_[0])

    rows = []
    per_patient = {}
    all_actual = []
    all_predicted = []

    for path in sorted(glob.glob(os.path.join(DATA_DIR, "*-ws-testing.xml"))):
        patient = os.path.basename(path).split("-")[0]
        frame = read_patient(path)
        if len(frame) < LOOKBACK + HORIZON_STEPS:
            print(f"[SKIP] {patient}: only {len(frame)} rows")
            continue
        scaled = scaler.transform(frame).astype(np.float32)
        xs = []
        ys = []
        for index in range(LOOKBACK, len(scaled) - HORIZON_STEPS + 1):
            xs.append(scaled[index - LOOKBACK:index])
            ys.append(scaled[index + HORIZON_STEPS - 1, 0])
        X = np.asarray(xs, dtype=np.float32)
        y_norm = np.asarray(ys, dtype=np.float32)
        pred_norm = model.predict(X, verbose=0).reshape(-1)
        actual = y_norm * (glucose_max - glucose_min) + glucose_min
        predicted = pred_norm * (glucose_max - glucose_min) + glucose_min

        m = metrics(actual, predicted)
        rows.append({"Pasien": patient, "Model": MODEL_NAME, **m})
        per_patient[patient] = m
        all_actual.extend(actual.tolist())
        all_predicted.extend(predicted.tolist())
        print(f"[OK] {patient}: RMSE {m['RMSE']:.2f}  MAE {m['MAE']:.2f}  MAPE {m['MAPE']:.2f}%  n={m['n']}")

    if not rows:
        raise RuntimeError("No testing sequences were generated.")

    overall = metrics(np.asarray(all_actual), np.asarray(all_predicted))
    os.makedirs(RESULTS_DIR, exist_ok=True)
    frame = pd.DataFrame(rows)
    frame.to_csv(os.path.join(RESULTS_DIR, "evaluasi_multifeature.csv"), index=False)

    summary = {
        "model": MODEL_NAME,
        "model_version": f"lstm-6f-{fingerprint(MODEL_PATH)}",
        "generated_at": pd.Timestamp.now(tz="UTC").isoformat(timespec="seconds"),
        "features": FEATURES,
        "lookback_steps": LOOKBACK,
        "horizon_minutes": HORIZON_STEPS * 5,
        "overall": overall,
        "per_patient": per_patient,
    }
    with open(os.path.join(RESULTS_DIR, "evaluasi_multifeature_summary.json"), "w", encoding="utf-8") as fh:
        json.dump(summary, fh, ensure_ascii=False, indent=2)

    print(f"[DONE] overall RMSE {overall['RMSE']:.2f}  MAE {overall['MAE']:.2f}  MAPE {overall['MAPE']:.2f}%  n={overall['n']}")


if __name__ == "__main__":
    main()
