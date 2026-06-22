"""
GLUCAST API — FastAPI backend untuk prediksi glikemik
Jalankan: python -m uvicorn api:app --reload --port 8000
"""

import os, json
import numpy as np
import pandas as pd
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from typing import List, Optional
import xml.etree.ElementTree as ET

app = FastAPI(title="GLUCAST API", version="1.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)

DATA_DIR   = os.path.dirname(os.path.abspath(__file__))
MODEL_PATH = os.path.join(DATA_DIR, "glucast_model.keras")
LOOKBACK   = 48
FEATURES   = ["value_norm","roc_1","roc_3","rolling_mean_6",
               "rolling_std_6","hour_sin","hour_cos","is_night"]

# ── Load model + scaler saat startup ────────────────────────────────────────
model        = None
FEAT_SCALER  = None
TGT_SCALER   = None
GLUCOSE_MIN  = 40.0
GLUCOSE_MAX  = 400.0

@app.on_event("startup")
def load_model():
    global model, FEAT_SCALER, TGT_SCALER, GLUCOSE_MIN, GLUCOSE_MAX
    # Load FEAT_SCALER
    try:
        import joblib
        fs_path = os.path.join(DATA_DIR, "feat_scaler.pkl")
        ts_path = os.path.join(DATA_DIR, "tgt_scaler.pkl")
        if os.path.exists(fs_path):
            FEAT_SCALER = joblib.load(fs_path)
            print(f"[OK] FEAT_SCALER dimuat dari {fs_path}")
        else:
            print(f"[WARN] feat_scaler.pkl tidak ditemukan — normalisasi fallback")
        if os.path.exists(ts_path):
            TGT_SCALER  = joblib.load(ts_path)
            GLUCOSE_MIN = float(TGT_SCALER.data_min_[0])
            GLUCOSE_MAX = float(TGT_SCALER.data_max_[0])
            print(f"[OK] TGT_SCALER dimuat — range: {GLUCOSE_MIN:.1f}–{GLUCOSE_MAX:.1f} mg/dL")
        else:
            print(f"[WARN] tgt_scaler.pkl tidak ditemukan — range fallback 40–400")
    except Exception as e:
        print(f"[WARN] Gagal load scaler: {e}")

    # Load model LSTM
    try:
        import tensorflow as tf
        model = tf.keras.models.load_model(MODEL_PATH)
        print(f"[OK] Model dimuat dari {MODEL_PATH}")
    except Exception as e:
        print(f"[WARN] Model belum tersedia: {e}")


# ── Helper ───────────────────────────────────────────────────────────────────
def build_features(glucose_series: List[float]) -> np.ndarray:
    """Ubah list gula darah mentah → feature array siap masuk LSTM.
    Menggunakan FEAT_SCALER global yang dilatih pada data training.
    """
    df = pd.DataFrame({"value": glucose_series})

    # value_norm: normalisasi global (sama seperti training: range 40–400 mg/dL)
    # Training pakai per-patient scaler yg hasilnya ~(v-40)/360 karena semua pasien range 40-400
    df["value_norm"]     = (df["value"] - GLUCOSE_MIN) / (GLUCOSE_MAX - GLUCOSE_MIN + 1e-8)

    # Rate of change (raw mg/dL)
    df["roc_1"]          = df["value"].diff(1).fillna(0)
    df["roc_3"]          = df["value"].diff(3).fillna(0)

    # Rolling statistics (raw mg/dL)
    df["rolling_mean_6"] = df["value"].rolling(6, min_periods=1).mean()
    df["rolling_std_6"]  = df["value"].rolling(6, min_periods=1).std().fillna(0)

    # Time features (estimated from position)
    hour = pd.Series(range(len(df))) % 288 * 5 // 60 % 24
    df["hour_sin"]  = np.sin(2 * np.pi * hour / 24)
    df["hour_cos"]  = np.cos(2 * np.pi * hour / 24)
    df["is_night"]  = ((hour >= 22) | (hour <= 6)).astype(int)

    feat_arr = df[FEATURES].values[-LOOKBACK:]   # shape: (48, 8)

    # Terapkan FEAT_SCALER global (bukan scaler lokal dari 48 titik)
    if FEAT_SCALER is not None:
        feat_arr = FEAT_SCALER.transform(feat_arr)
    else:
        # Fallback jika scaler belum tersedia: normalisasi per-kolom lokal
        from sklearn.preprocessing import MinMaxScaler
        s = MinMaxScaler()
        feat_arr = s.fit_transform(feat_arr)

    return feat_arr


def denorm_mgdl(pred_norm: float) -> float:
    """Inverse-transform prediksi normalized → mg/dL."""
    if TGT_SCALER is not None:
        val = float(TGT_SCALER.inverse_transform([[pred_norm]])[0][0])
    else:
        val = pred_norm * (GLUCOSE_MAX - GLUCOSE_MIN) + GLUCOSE_MIN
    return round(float(np.clip(val, 40, 400)), 1)


def classify_risk(value: float) -> dict:
    if value < 54:
        return {"level": "KRITIS",        "color": "#c0392b", "message": "Gula darah sangat rendah! Segera minum glukosa dan hubungi dokter."}
    elif value < 70:
        return {"level": "HIPOGLIKEMIA",  "color": "#c46a00", "message": "Peringatan: gula darah rendah. Konsumsi karbohidrat segera."}
    elif value <= 180:
        return {"level": "NORMAL",        "color": "#1e8a5e", "message": "Gula darah dalam batas normal."}
    elif value <= 250:
        return {"level": "HIPERGLIKEMIA", "color": "#c46a00", "message": "Gula darah tinggi. Perhatikan asupan makanan dan aktivitas."}
    else:
        return {"level": "KRITIS TINGGI", "color": "#c0392b", "message": "Gula darah sangat tinggi! Hubungi dokter segera."}


# ── Endpoint ─────────────────────────────────────────────────────────────────

@app.get("/")
def root():
    return {
        "status":       "GLUCAST API aktif",
        "model_loaded": model is not None,
        "scaler_loaded": FEAT_SCALER is not None,
    }


class PredictRequest(BaseModel):
    glucose_history: List[float]
    patient_weight: Optional[float] = None

class PredictResponse(BaseModel):
    prediction_30min: float
    prediction_60min: Optional[float]
    risk: dict
    history: List[float]
    model_ready: bool

@app.post("/predict", response_model=PredictResponse)
def predict(req: PredictRequest):
    if len(req.glucose_history) < LOOKBACK:
        raise HTTPException(400, f"Minimal {LOOKBACK} data point (4 jam, interval 5 menit)")

    if model is None:
        last = req.glucose_history[-1]
        pred = last + np.random.uniform(-10, 10)
        return PredictResponse(
            prediction_30min=round(pred, 1),
            prediction_60min=round(pred + np.random.uniform(-5, 5), 1),
            risk=classify_risk(pred),
            history=req.glucose_history[-24:],
            model_ready=False
        )

    X         = build_features(req.glucose_history)
    X         = X.reshape(1, LOOKBACK, len(FEATURES)).astype(np.float32)
    pred_norm = float(model.predict(X, verbose=0)[0][0])
    pred_mgdl = denorm_mgdl(pred_norm)

    return PredictResponse(
        prediction_30min=pred_mgdl,
        prediction_60min=None,
        risk=classify_risk(pred_mgdl),
        history=req.glucose_history[-24:],
        model_ready=True
    )


@app.get("/patients")
def list_patients():
    files    = [f for f in os.listdir(DATA_DIR) if f.endswith(".xml")]
    patients = {}
    for f in sorted(files):
        pid   = f.split("-")[0]
        split = "training" if "training" in f else "testing"
        if pid not in patients:
            patients[pid] = []
        patients[pid].append(split)
    return {"patients": patients}


@app.get("/patient/{patient_id}/glucose")
def get_patient_glucose(patient_id: str, split: str = "testing", limit: int = 288):
    fname = f"{patient_id}-ws-{split}.xml"
    fpath = os.path.join(DATA_DIR, fname)
    if not os.path.exists(fpath):
        raise HTTPException(404, f"File {fname} tidak ditemukan")

    tree = ET.parse(fpath)
    root = tree.getroot()
    glucose_section = root.find("glucose_level")
    if glucose_section is None:
        raise HTTPException(404, "Tidak ada data glucose_level")

    events = []
    for ev in glucose_section:
        try:
            events.append({"ts": ev.get("ts"), "value": float(ev.get("value", 0))})
        except (ValueError, TypeError):
            continue

    events     = events[-limit:]
    values     = [e["value"] for e in events]
    timestamps = [e["ts"]    for e in events]

    stats = {
        "mean":       round(float(np.mean(values)), 1),
        "std":        round(float(np.std(values)), 1),
        "min":        round(float(np.min(values)), 1),
        "max":        round(float(np.max(values)), 1),
        "hypo_pct":   round(sum(1 for v in values if v < 70)  / len(values) * 100, 1),
        "hyper_pct":  round(sum(1 for v in values if v > 180) / len(values) * 100, 1),
        "normal_pct": round(sum(1 for v in values if 70 <= v <= 180) / len(values) * 100, 1),
    }

    return {
        "patient_id":   patient_id,
        "split":        split,
        "total":        len(events),
        "timestamps":   timestamps,
        "values":       values,
        "stats":        stats,
        "weight":       root.get("weight"),
        "insulin_type": root.get("insulin_type"),
    }


@app.get("/patient/{patient_id}/predict-realtime")
def predict_realtime(patient_id: str, split: str = "testing"):
    data   = get_patient_glucose(patient_id, split, limit=LOOKBACK)
    values = data["values"]
    if len(values) < LOOKBACK:
        raise HTTPException(400, "Data tidak cukup untuk prediksi")

    req  = PredictRequest(glucose_history=values)
    pred = predict(req)
    return {
        "patient_id":       patient_id,
        "current_glucose":  values[-1],
        "prediction_30min": pred.prediction_30min,
        "risk":             pred.risk,
        "history_2h":       values,
        "model_ready":      pred.model_ready,
    }
