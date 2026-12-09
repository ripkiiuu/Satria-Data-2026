"""
GLUCAST API — FastAPI backend untuk prediksi glikemik
Jalankan: python -m uvicorn api:app --reload --port 8000

Catatan integritas:
- Model LSTM final menerima 48 langkah × 6 fitur (48 x 5 menit = 4 jam).
- Prediksi adalah satu nilai 30 menit ke depan (single-step).
- SHAP dihitung dengan Kernel SHAP (model-agnostic) terhadap baseline
  k-means klaster jendela dataset, dalam ruang output ternormalisasi yang
  dikonversi linier ke mg/dL. Tidak ada nilai SHAP yang dibuat-buat.
"""

import os, re, json, glob, hashlib, threading, random
import xml.etree.ElementTree as ET
from datetime import datetime, timezone

import numpy as np
import pandas as pd
from fastapi import FastAPI, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from pydantic import BaseModel
from typing import List, Optional

app = FastAPI(title="GLUCAST API", version="2.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["http://localhost:8080", "http://127.0.0.1:8080"],
    allow_methods=["GET", "POST"],
    allow_headers=["*"],
)

DATA_DIR    = os.path.dirname(os.path.abspath(__file__))
MODEL_DIR   = os.path.join(DATA_DIR, "models")
MODEL_PATH  = os.path.join(MODEL_DIR, "glucast_lstm_final.keras")
SCALER_PATH = os.path.join(MODEL_DIR, "glucast_final_scaler.pkl")
RESULTS_DIR = os.path.join(DATA_DIR, "results")
# Data impor admin disimpan terpisah (di Railway: volume /data/imports) agar
# tidak hilang saat redeploy. Default: folder yang sama dengan dataset.
IMPORT_DIR  = os.environ.get("GLUCAST_IMPORT_DIR") or DATA_DIR
os.makedirs(IMPORT_DIR, exist_ok=True)


def _find_patient_file(patient_id: str, split: str = "testing") -> str:
    """Lokasi file pasien: dataset riset dulu, lalu data impor."""
    name = f"{patient_id}-ws-{split}.xml"
    for folder in (DATA_DIR, IMPORT_DIR):
        path = os.path.join(folder, name)
        if os.path.exists(path):
            return path
    return os.path.join(DATA_DIR, name)


def _all_patient_files(split: str = "testing") -> list:
    paths = {}
    for folder in (DATA_DIR, IMPORT_DIR):
        for path in glob.glob(os.path.join(folder, f"*-ws-{split}.xml")):
            paths.setdefault(os.path.basename(path), path)
    return [paths[name] for name in sorted(paths)]
GLOBAL_SHAP_CACHE = os.path.join(RESULTS_DIR, "global_shap.json")

LOOKBACK  = 48   # WINDOW_SIZE dari training: 48 step x 5 menit = 4 jam
HORIZON   = 30   # menit ke depan
# Fitur aktual artefak glucast_lstm_final.keras (input 48 x 6).
FEATURES  = ["glucose", "carbs", "bolus_dose", "basal_rate", "heart_rate", "steps"]
FEATURE_LABELS = {
    "glucose": "Glukosa",
    "carbs": "Karbohidrat",
    "bolus_dose": "Bolus insulin",
    "basal_rate": "Basal insulin",
    "heart_rate": "Detak jantung",
    "steps": "Aktivitas langkah",
}
FEATURE_UNITS = {
    "glucose": "mg/dL",
    "carbs": "g",
    "bolus_dose": "U",
    "basal_rate": "U/jam",
    "heart_rate": "bpm",
    "steps": "langkah",
}
VALID_MIN, VALID_MAX = 20.0, 600.0

# Ambang klasifikasi mengikuti implementasi API sebelumnya (tidak diubah).
THRESHOLDS = {
    "kritis_rendah": 54,
    "hipoglikemia": 70,
    "normal_atas": 180,
    "hiperglikemia_atas": 250,
}

# ── Load model + scaler saat startup ────────────────────────────────────────
model        = None
FEAT_SCALER  = None
TGT_SCALER   = None
GLUCOSE_MIN  = 40.0
GLUCOSE_MAX  = 400.0
MODEL_VERSION = "unavailable"
MODEL_META = {}
MODEL_ERROR = None

_background = None
_background_lock = threading.Lock()
_shap_lock = threading.Lock()


def _file_fingerprint(path: str) -> str:
    if not os.path.exists(path):
        return "missing"
    sha = hashlib.sha1()
    with open(path, "rb") as fh:
        for chunk in iter(lambda: fh.read(65536), b""):
            sha.update(chunk)
    return sha.hexdigest()[:10]


def _iso_now() -> str:
    return datetime.now(timezone.utc).isoformat(timespec="seconds")


@app.on_event("startup")
def load_model():
    global model, FEAT_SCALER, TGT_SCALER, GLUCOSE_MIN, GLUCOSE_MAX, MODEL_VERSION, MODEL_META, MODEL_ERROR
    MODEL_ERROR = None
    FEAT_SCALER = None
    TGT_SCALER = None
    model = None
    MODEL_VERSION = "unavailable"
    MODEL_META = {}
    try:
        import joblib
        if os.path.exists(SCALER_PATH):
            candidate_scaler = joblib.load(SCALER_PATH)
            if getattr(candidate_scaler, "n_features_in_", len(FEATURES)) != len(FEATURES):
                raise ValueError(
                    f"Scaler memiliki {candidate_scaler.n_features_in_} fitur, "
                    f"sedangkan API membutuhkan {len(FEATURES)}."
                )
            glucose_min = float(candidate_scaler.data_min_[0])
            glucose_max = float(candidate_scaler.data_max_[0])
            if not np.isfinite(glucose_min) or not np.isfinite(glucose_max) or glucose_min >= glucose_max:
                raise ValueError("Rentang glukosa pada scaler tidak valid.")
            FEAT_SCALER = candidate_scaler
            TGT_SCALER = candidate_scaler
            GLUCOSE_MIN = glucose_min
            GLUCOSE_MAX = glucose_max
            print(f"[OK] Scaler dimuat — range: {GLUCOSE_MIN:.1f}–{GLUCOSE_MAX:.1f} mg/dL")
        else:
            print("[WARN] glucast_final_scaler.pkl tidak ditemukan.")
    except Exception as e:
        FEAT_SCALER = None
        TGT_SCALER = None
        print(f"[WARN] Gagal load scaler: {e}")

    try:
        import tensorflow as tf
        candidate_model = tf.keras.models.load_model(MODEL_PATH)
        candidate_meta = {
            "file": os.path.basename(MODEL_PATH),
            "size_bytes": os.path.getsize(MODEL_PATH),
            "input_shape": list(candidate_model.input_shape[1:]),
            "output_shape": list(candidate_model.output_shape[1:]),
            "tensorflow": tf.__version__,
            "features": FEATURES,
        }
        if tuple(candidate_model.input_shape[1:]) != (LOOKBACK, len(FEATURES)):
            raise ValueError(
                f"Shape model {candidate_model.input_shape[1:]} tidak cocok dengan "
                f"({LOOKBACK}, {len(FEATURES)})."
            )
        if tuple(candidate_model.output_shape[1:]) != (1,):
            raise ValueError(
                f"Output model {candidate_model.output_shape[1:]} tidak cocok dengan (1,)."
            )
        model = candidate_model
        MODEL_VERSION = f"lstm-6f-{_file_fingerprint(MODEL_PATH)}"
        MODEL_META = candidate_meta
        print(f"[OK] Model LSTM 6 fitur dimuat dari {MODEL_PATH}")
        print(f"[OK] Model version: {MODEL_VERSION}")
    except Exception as e:
        model = None
        MODEL_VERSION = "unavailable"
        MODEL_META = {}
        text = str(e)
        if "Application Control" in text or "DLL load failed" in text:
            MODEL_ERROR = ("TensorFlow diblokir oleh sistem operasi (Windows Smart App Control). "
                           "Jalankan API di WSL/Linux atau versi deploy.")
        elif "No module named" in text:
            MODEL_ERROR = "Paket TensorFlow belum terpasang. Jalankan: pip install -r requirements-hf.txt"
        else:
            MODEL_ERROR = f"Model gagal dimuat: {text[:200]}"
        print(f"[WARN] Model belum tersedia: {e}")


# ── Helper validasi & preprocessing ─────────────────────────────────────────
def clean_history(raw: List[float]) -> List[float]:
    if not raw:
        raise HTTPException(400, "Riwayat glukosa kosong.")
    values: List[float] = []
    invalid: List[str] = []
    for item in raw:
        try:
            val = float(item)
        except (TypeError, ValueError):
            invalid.append(str(item))
            continue
        if not np.isfinite(val) or val < VALID_MIN or val > VALID_MAX:
            invalid.append(str(item))
            continue
        values.append(val)
    if invalid:
        raise HTTPException(
            400,
            f"{len(invalid)} nilai tidak valid (harus angka {VALID_MIN:.0f}–{VALID_MAX:.0f} mg/dL): "
            + ", ".join(invalid[:5]) + ("..." if len(invalid) > 5 else ""),
        )
    if len(values) < LOOKBACK:
        raise HTTPException(
            400,
            f"Butuh minimal {LOOKBACK} langkah glukosa (4 jam, interval 5 menit). "
            f"Diterima {len(values)} langkah.",
        )
    return values


def window_warnings(values: List[float]) -> List[str]:
    warnings: List[str] = []
    window = values[-LOOKBACK:]
    if min(window) < GLUCOSE_MIN or max(window) > GLUCOSE_MAX:
        warnings.append(
            f"Sebagian nilai berada di luar rentang kalibrasi scaler "
            f"({GLUCOSE_MIN:.0f}–{GLUCOSE_MAX:.0f} mg/dL); prediksi kurang dapat diandalkan."
        )
    if float(np.std(window)) < 1.0:
        warnings.append("Riwayat hampir datar (variasi < 1 mg/dL) — model sulit menangkap tren.")
    diffs = np.abs(np.diff(window))
    if len(diffs) and float(diffs.max()) > 40:
        warnings.append("Terdapat lonjakan > 40 mg/dL antar pembacaan; periksa kemungkinan artefak sensor.")
    return warnings


def build_features(feature_series: dict) -> np.ndarray:
    """Normalisasi 48 timestep enam fitur menjadi input LSTM shape (48, 6)."""
    try:
        values = np.column_stack(
            [np.asarray(feature_series[name][-LOOKBACK:], dtype=np.float32) for name in FEATURES]
        )
    except (KeyError, TypeError, ValueError) as exc:
        raise HTTPException(400, f"Data fitur tidak lengkap: {exc}") from exc
    if values.shape != (LOOKBACK, len(FEATURES)):
        raise HTTPException(400, f"Butuh {LOOKBACK} baris untuk {len(FEATURES)} fitur.")
    if not np.isfinite(values).all():
        raise HTTPException(400, "Semua nilai fitur harus berupa angka hingga.")

    if FEAT_SCALER is not None:
        values = FEAT_SCALER.transform(values)
    else:
        raise HTTPException(503, "Scaler enam fitur belum tersedia.")

    return values

def denorm_mgdl(pred_norm: float) -> float:
    """Inverse-transform prediksi normalized → mg/dL."""
    if TGT_SCALER is not None:
        target = np.zeros((1, len(FEATURES)), dtype=np.float32)
        target[0, 0] = pred_norm
        val = float(TGT_SCALER.inverse_transform(target)[0][0])
    else:
        val = pred_norm * (GLUCOSE_MAX - GLUCOSE_MIN) + GLUCOSE_MIN
    return round(float(np.clip(val, 20, 600)), 1)


def _output_scale() -> float:
    """Faktor konversi atribusi dari ruang ternormalisasi ke mg/dL."""
    return float(GLUCOSE_MAX - GLUCOSE_MIN)


def classify_risk(value: float) -> dict:
    if value < 54:
        return {"level": "KRITIS", "color": "#C0392B",
                "message": "Gula darah sangat rendah! Segera minum glukosa dan hubungi dokter."}
    elif value < 70:
        return {"level": "HIPOGLIKEMIA", "color": "#B86B08",
                "message": "Peringatan: gula darah rendah. Konsumsi karbohidrat segera."}
    elif value <= 180:
        return {"level": "NORMAL", "color": "#16845B",
                "message": "Gula darah dalam batas normal."}
    elif value <= 250:
        return {"level": "HIPERGLIKEMIA", "color": "#B86B08",
                "message": "Gula darah tinggi. Perhatikan asupan makanan dan aktivitas."}
    else:
        return {"level": "KRITIS TINGGI", "color": "#C0392B",
                "message": "Gula darah sangat tinggi! Hubungi dokter segera."}


def risk_ranges() -> dict:
    return {
        "rendah_kritis": f"< {THRESHOLDS['kritis_rendah']} mg/dL",
        "rendah": f"{THRESHOLDS['kritis_rendah']}–{THRESHOLDS['hipoglikemia'] - 1} mg/dL",
        "normal": f"{THRESHOLDS['hipoglikemia']}–{THRESHOLDS['normal_atas']} mg/dL",
        "tinggi": f"{THRESHOLDS['normal_atas'] + 1}–{THRESHOLDS['hiperglikemia_atas']} mg/dL",
        "tinggi_kritis": f"> {THRESHOLDS['hiperglikemia_atas']} mg/dL",
    }


def _require_model():
    if model is None:
        raise HTTPException(
            503,
            "Model LSTM belum dimuat. Periksa log server AI — prediksi tidak dibuat "
            "untuk menghindari nilai yang tidak valid.",
        )


def _predict_core(feature_series: dict) -> dict:
    _require_model()
    X = build_features(feature_series).reshape(1, LOOKBACK, len(FEATURES)).astype(np.float32)
    pred_norm = float(model.predict(X, verbose=0)[0][0])
    pred_mgdl = denorm_mgdl(pred_norm)
    return {
        "prediction_30min": pred_mgdl,
        "prediction_normalized": round(pred_norm, 6),
        "risk": classify_risk(pred_mgdl),
        "input_window": [round(float(v), 1) for v in feature_series["glucose"][-LOOKBACK:]],
        "input_features": {
            name: [round(float(v), 4) for v in feature_series[name][-LOOKBACK:]]
            for name in FEATURES
        },
    }


def _resolve_feature_series(
    values: List[float],
    feature_history: Optional[dict] = None,
    patient_id: Optional[str] = None,
    glucose_override: Optional[float] = None,
) -> tuple[dict, List[float]]:
    """Ambil 48 langkah enam fitur dari dataset atau payload eksplisit.

    Data pasien pada dataset selalu menjadi sumber utama agar prediksi untuk
    seorang pasien tidak dapat tercampur dengan fitur pasien lain.
    """
    if patient_id:
        patient_path = _find_patient_file(patient_id, "testing")
        if os.path.exists(patient_path):
            parsed = _parse_patient_file(patient_path, limit=LOOKBACK)
            series = {
                name: [float(v) for v in parsed["features"][name][-LOOKBACK:]]
                for name in FEATURES
            }
            if glucose_override is not None:
                series["glucose"][-1] = glucose_override
            used_values = [float(v) for v in parsed["values"][-LOOKBACK:]]
            if glucose_override is not None:
                used_values[-1] = glucose_override
            return series, used_values
        if not feature_history:
            raise HTTPException(404, f"Data pasien {patient_id} tidak ditemukan.")

    if feature_history:
        series: dict[str, List[float]] = {"glucose": list(values[-LOOKBACK:])}
        if glucose_override is not None:
            series["glucose"][-1] = glucose_override
        missing = []
        for name in FEATURES:
            if name == "glucose":
                continue
            raw = feature_history.get(name)
            if raw is None:
                missing.append(name)
                continue
            try:
                arr = [float(v) for v in raw]
            except (TypeError, ValueError):
                raise HTTPException(400, f"Nilai '{name}' pada feature_history bukan angka.")
            if len(arr) < LOOKBACK:
                raise HTTPException(
                    400,
                    f"feature_history '{name}' membutuhkan minimal {LOOKBACK} nilai; diterima {len(arr)}.",
                )
            if not np.isfinite(arr).all():
                raise HTTPException(400, f"Nilai '{name}' pada feature_history harus berupa angka hingga.")
            series[name] = arr[-LOOKBACK:]
        if missing:
            raise HTTPException(
                400,
                "Prediksi model enam fitur membutuhkan feature_history lengkap. "
                "Fitur yang belum dikirim: " + ", ".join(missing) + ".",
            )
        used_values = list(values[-LOOKBACK:])
        if glucose_override is not None:
            used_values[-1] = glucose_override
        return series, used_values

    raise HTTPException(
        400,
        "Prediksi model enam fitur membutuhkan patient_id dataset atau feature_history "
        "berisi glucose, carbs, bolus_dose, basal_rate, heart_rate, dan steps.",
    )


# ── Endpoint dasar ──────────────────────────────────────────────────────────
@app.get("/")
def root():
    return {
        "status": "GLUCAST API aktif",
        "model_loaded": model is not None,
        "model_error": MODEL_ERROR,
        "scaler_loaded": FEAT_SCALER is not None,
        "model_version": MODEL_VERSION,
        "lookback": LOOKBACK,
        "horizon_minutes": HORIZON,
    }


@app.get("/model/info")
def model_info():
    return {
        "model_loaded": model is not None,
        "model_version": MODEL_VERSION,
        "meta": MODEL_META,
        "lookback_steps": LOOKBACK,
        "interval_minutes": 5,
        "window_minutes": LOOKBACK * 5,
        "horizon_minutes": HORIZON,
        "features": FEATURES,
        "scaler_range": {"min": GLUCOSE_MIN, "max": GLUCOSE_MAX},
        "thresholds": THRESHOLDS,
        "risk_ranges": risk_ranges(),
        "shap": {
            "method": "Kernel SHAP (model-agnostic)",
            "status": "available" if _background_ready() else "available_on_demand",
            "background": "k-means 40 jendela dari data testing OhioT1DM",
            "output_scale": "mg/dL (konversi linier dari output ternormalisasi)",
        },
    }


class PredictRequest(BaseModel):
    glucose_history: List[float]
    feature_history: Optional[dict] = None
    patient_id: Optional[str] = None
    patient_weight: Optional[float] = None
    glucose_override: Optional[float] = None


class PredictResponse(BaseModel):
    prediction_30min: float
    prediction_60min: Optional[float]
    risk: dict
    history: List[float]
    model_ready: bool
    horizon_minutes: int = HORIZON
    model_version: str = MODEL_VERSION
    generated_at: str = ""
    input_count: int = 0
    warnings: List[str] = []


@app.post("/predict", response_model=PredictResponse)
def predict(req: PredictRequest):
    values = clean_history(req.glucose_history)
    glucose_override = None
    if req.glucose_override is not None:
        glucose_override = clean_history([req.glucose_override])[0]
    feature_series, used_values = _resolve_feature_series(
        values, req.feature_history, req.patient_id, glucose_override
    )
    core = _predict_core(feature_series)
    return PredictResponse(
        prediction_30min=core["prediction_30min"],
        prediction_60min=None,
        risk=core["risk"],
        history=used_values[-LOOKBACK:],
        input_count=LOOKBACK,
        model_ready=True,
        horizon_minutes=HORIZON,
        model_version=MODEL_VERSION,
        generated_at=_iso_now(),
        warnings=window_warnings(used_values),
    )


@app.get("/patients")
def list_patients():
    files    = [os.path.basename(p) for split in ("testing", "training") for p in _all_patient_files(split)]
    patients = {}
    for f in sorted(files):
        pid   = f.split("-")[0]
        split = "training" if "training" in f else "testing"
        if pid not in patients:
            patients[pid] = []
        patients[pid].append(split)
    return {"patients": patients}


_TS_FORMAT = "%d-%m-%Y %H:%M:%S"
_frame_cache: dict = {}
_frame_cache_lock = threading.Lock()


def _section_series(section, value_attr: str) -> pd.DataFrame:
    """Event XML → DataFrame (timestamp dibulatkan 5 menit, nilai float), divektorkan."""
    if section is None or len(section) == 0:
        return pd.DataFrame(columns=["ts", "value"])
    stamps = [ev.get("ts") or ev.get("ts_begin") for ev in section]
    values = [ev.get(value_attr, 0) for ev in section]
    data = pd.DataFrame({
        "ts": pd.to_datetime(pd.Series(stamps), format=_TS_FORMAT, errors="coerce").dt.round("5min"),
        "value": pd.to_numeric(pd.Series(values), errors="coerce"),
    })
    return data.dropna()


def _load_patient_frame(path: str):
    """Frame 5 menit lengkap satu file pasien. Di-cache per (mtime, ukuran) file,
    sehingga pembacaan berikutnya instan dan impor ulang otomatis terbaca."""
    stat = os.stat(path)
    key = (stat.st_mtime_ns, stat.st_size)
    with _frame_cache_lock:
        cached = _frame_cache.get(path)
        if cached and cached[0] == key:
            return cached[1], cached[2]

    root = ET.parse(path).getroot()
    glucose_section = root.find("glucose_level")
    if glucose_section is None:
        raise HTTPException(404, "Tidak ada data glucose_level")
    glucose = _section_series(glucose_section, "value")
    if glucose.empty:
        raise HTTPException(404, "Data glukosa kosong")

    glucose = glucose.drop_duplicates("ts", keep="first").sort_values("ts")
    grid = pd.date_range(glucose["ts"].min(), glucose["ts"].max(), freq="5min")
    frame = glucose.set_index("ts").reindex(grid)
    frame.index.name = "timestamp"
    frame["glucose"] = frame["value"].interpolate(limit_direction="both")
    frame = frame.drop(columns=["value"])

    def add_events(section_name: str, value_attr: str, output_name: str, fill: float = 0.0, aggregate: str = "sum"):
        rows = _section_series(root.find(section_name), value_attr)
        if not rows.empty:
            series = getattr(rows.groupby("ts")["value"], aggregate)()
            frame[output_name] = series.reindex(frame.index)
        else:
            frame[output_name] = fill

    add_events("meal", "carbs", "carbs")
    add_events("bolus", "dose", "bolus_dose")
    add_events("basal", "value", "basal_rate", aggregate="mean")
    add_events("basis_heart_rate", "value", "heart_rate", fill=70.0, aggregate="mean")
    add_events("basis_steps", "value", "steps")
    frame["basal_rate"] = frame["basal_rate"].ffill().fillna(0)
    frame["heart_rate"] = frame["heart_rate"].ffill().fillna(70.0)
    frame[["carbs", "bolus_dose", "steps"]] = frame[["carbs", "bolus_dose", "steps"]].fillna(0)

    meta = {"weight": root.get("weight"), "insulin_type": root.get("insulin_type")}
    with _frame_cache_lock:
        _frame_cache[path] = (key, frame, meta)
    return frame, meta


def _parse_patient_file(path: str, limit: int = 288) -> dict:
    full, meta = _load_patient_frame(path)
    frame = full.tail(limit)
    values = frame["glucose"].astype(float).tolist()
    timestamps = [ts.strftime("%d-%m-%Y %H:%M:%S") for ts in frame.index]
    if not values:
        raise HTTPException(404, "Data glukosa kosong")

    stats = {
        "mean":       round(float(np.mean(values)), 1),
        "std":        round(float(np.std(values)), 1),
        "min":        round(float(np.min(values)), 1),
        "max":        round(float(np.max(values)), 1),
        "hypo_pct":   round(sum(1 for v in values if v < 70)  / len(values) * 100, 1),
        "hyper_pct":  round(sum(1 for v in values if v > 180) / len(values) * 100, 1),
        "normal_pct": round(sum(1 for v in values if 70 <= v <= 180) / len(values) * 100, 1),
        "count":      len(values),
    }
    return {
        "timestamps": timestamps,
        "values": values,
        "features": {
            name: frame[name].astype(float).tolist() for name in FEATURES
        },
        "stats": stats,
        "weight": meta["weight"],
        "insulin_type": meta["insulin_type"],
    }


@app.get("/patient/{patient_id}/glucose")
def get_patient_glucose(patient_id: str, split: str = "testing", limit: int = 288):
    if split not in {"testing", "training"}:
        raise HTTPException(400, "Split harus 'testing' atau 'training'.")
    if limit < 1 or limit > 20000:
        raise HTTPException(400, "Limit harus berada di antara 1 dan 20000.")
    fname = f"{patient_id}-ws-{split}.xml"
    fpath = _find_patient_file(patient_id, split)
    if not os.path.exists(fpath):
        raise HTTPException(404, f"File {fname} tidak ditemukan")

    parsed = _parse_patient_file(fpath, limit=limit)
    return {
        "patient_id":   patient_id,
        "split":        split,
        "total":        len(parsed["values"]),
        "timestamps":   parsed["timestamps"],
        "values":       parsed["values"],
        "features":      parsed["features"],
        "stats":         parsed["stats"],
        "weight":       parsed["weight"],
        "insulin_type": parsed["insulin_type"],
    }


@app.get("/overview")
def overview(limit: int = 48):
    """Ringkasan semua pasien untuk dashboard administrator (satu round-trip)."""
    files = _all_patient_files("testing")
    if not files:
        files = _all_patient_files("training")

    patients = []
    for path in files:
        pid = os.path.basename(path).split("-")[0]
        try:
            parsed = _parse_patient_file(path, limit=max(limit, LOOKBACK))
        except Exception as exc:
            patients.append({"id": pid, "error": str(exc)})
            continue
        values = parsed["values"]
        timestamps = parsed["timestamps"]
        patients.append({
            "id": pid,
            "split": "testing" if "testing" in path else "training",
            "insulin_type": parsed["insulin_type"],
            "weight": parsed["weight"],
            "latest": {"value": round(values[-1], 1), "ts": timestamps[-1]},
            "stats": parsed["stats"],
            "recent": {
                "values": [round(v, 1) for v in values[-24:]],
                "timestamps": timestamps[-24:],
            },
            "recent_window_minutes": 120,
        })

    return {
        "generated_at": _iso_now(),
        "count": len(patients),
        "patients": patients,
    }


# ── Import data pasien (admin) ──────────────────────────────────────────────
# Data tabel (CSV) diparsing & divalidasi di PHP, lalu dikirim sebagai JSON.
# API menyimpannya dalam format XML OhioT1DM agar seluruh jalur prediksi,
# grafik, dan SHAP dapat memakainya tanpa perubahan.

IMPORT_ID_PATTERN = r"^[A-Za-z0-9_]{2,20}$"
IMPORT_MAX_ROWS = 20000


class ImportRow(BaseModel):
    ts: str
    glucose: float
    carbs: Optional[float] = None
    bolus_dose: Optional[float] = None
    basal_rate: Optional[float] = None
    heart_rate: Optional[float] = None
    steps: Optional[float] = None


class ImportRequest(BaseModel):
    patient_id: str
    rows: List[ImportRow]
    weight: Optional[float] = None
    insulin_type: Optional[str] = None
    overwrite: bool = False


def _is_imported(path: str) -> bool:
    try:
        with open(path, "rb") as fh:
            for _, elem in ET.iterparse(fh, events=("start",)):
                return elem.get("source") == "import"
    except (ET.ParseError, OSError):
        return False
    return False


def _patient_path(patient_id: str) -> str:
    """Lokasi file pasien yang sudah ada, atau lokasi baru di folder impor."""
    existing = _find_patient_file(patient_id, "testing")
    if os.path.exists(existing):
        return existing
    return os.path.join(IMPORT_DIR, f"{patient_id}-ws-testing.xml")


def _fmt_num(value: float) -> str:
    return f"{float(value):.4f}".rstrip("0").rstrip(".") or "0"


@app.post("/import")
def import_patient(req: ImportRequest):
    pid = req.patient_id.strip()
    if not re.match(IMPORT_ID_PATTERN, pid):
        raise HTTPException(400, "ID pasien hanya boleh huruf, angka, atau garis bawah (2–20 karakter).")
    if not req.rows:
        raise HTTPException(400, "Tidak ada baris data.")
    if len(req.rows) > IMPORT_MAX_ROWS:
        raise HTTPException(400, f"Maksimal {IMPORT_MAX_ROWS} baris per impor.")

    path = _patient_path(pid)
    if os.path.exists(path):
        if not _is_imported(path):
            raise HTTPException(409, f"ID {pid} adalah pasien dataset riset dan tidak boleh ditimpa.")
        if not req.overwrite:
            raise HTTPException(409, f"Pasien {pid} sudah ada. Centang 'timpa data lama' untuk mengganti.")

    parsed = []
    for i, row in enumerate(req.rows, start=1):
        try:
            ts = datetime.strptime(row.ts, "%d-%m-%Y %H:%M:%S")
        except ValueError:
            raise HTTPException(400, f"Baris {i}: format waktu tidak valid ({row.ts}).")
        if not (VALID_MIN <= row.glucose <= VALID_MAX):
            raise HTTPException(400, f"Baris {i}: glukosa {row.glucose} di luar {VALID_MIN:.0f}–{VALID_MAX:.0f} mg/dL.")
        parsed.append((ts, row))
    parsed.sort(key=lambda item: item[0])

    span_minutes = (parsed[-1][0] - parsed[0][0]).total_seconds() / 60
    if span_minutes < (LOOKBACK - 1) * 5:
        raise HTTPException(400, f"Rentang data minimal 4 jam agar bisa diprediksi (sekarang {span_minutes:.0f} menit).")

    root = ET.Element("patient", {
        "id": pid,
        "weight": _fmt_num(req.weight) if req.weight else "",
        "insulin_type": (req.insulin_type or "").strip()[:40],
        "source": "import",
        "imported_at": _iso_now(),
    })
    sections = {name: ET.SubElement(root, name) for name in
                ("glucose_level", "meal", "bolus", "basal", "basis_heart_rate", "basis_steps")}
    present = {name: 0 for name in ("carbs", "bolus_dose", "basal_rate", "heart_rate", "steps")}
    for ts, row in parsed:
        stamp = ts.strftime("%d-%m-%Y %H:%M:%S")
        ET.SubElement(sections["glucose_level"], "event", {"ts": stamp, "value": _fmt_num(row.glucose)})
        if row.carbs:
            ET.SubElement(sections["meal"], "event", {"ts": stamp, "type": "import", "carbs": _fmt_num(row.carbs)})
        if row.bolus_dose:
            ET.SubElement(sections["bolus"], "event", {"ts_begin": stamp, "ts_end": stamp, "type": "normal",
                                                       "dose": _fmt_num(row.bolus_dose)})
        if row.basal_rate is not None:
            ET.SubElement(sections["basal"], "event", {"ts": stamp, "value": _fmt_num(row.basal_rate)})
        if row.heart_rate is not None:
            ET.SubElement(sections["basis_heart_rate"], "event", {"ts": stamp, "value": _fmt_num(row.heart_rate)})
        if row.steps is not None:
            ET.SubElement(sections["basis_steps"], "event", {"ts": stamp, "value": _fmt_num(row.steps)})
        for name in present:
            if getattr(row, name) is not None:
                present[name] += 1

    ET.indent(root, space="  ")
    tmp_path = path + ".tmp"
    ET.ElementTree(root).write(tmp_path, encoding="UTF-8", xml_declaration=True)
    os.replace(tmp_path, path)

    summary = _parse_patient_file(path, limit=20000)
    return {
        "patient_id": pid,
        "rows": len(parsed),
        "start": parsed[0][0].strftime("%d-%m-%Y %H:%M:%S"),
        "end": parsed[-1][0].strftime("%d-%m-%Y %H:%M:%S"),
        "grid_points": summary["stats"]["count"],
        "stats": summary["stats"],
        "feature_rows": present,
        "missing_features": [name for name, count in present.items() if count == 0],
        "predictable": summary["stats"]["count"] >= LOOKBACK,
    }


@app.get("/imports")
def list_imports():
    items = []
    for path in _all_patient_files("testing"):
        if not _is_imported(path):
            continue
        root = ET.parse(path).getroot()
        glucose = root.find("glucose_level")
        events = list(glucose) if glucose is not None else []
        items.append({
            "patient_id": root.get("id"),
            "imported_at": root.get("imported_at"),
            "rows": len(events),
            "start": events[0].get("ts") if events else None,
            "end": events[-1].get("ts") if events else None,
        })
    return {"imports": items}


class DeleteImportRequest(BaseModel):
    patient_id: str


@app.post("/import/delete")
def delete_import(req: DeleteImportRequest):
    pid = req.patient_id.strip()
    if not re.match(IMPORT_ID_PATTERN, pid):
        raise HTTPException(400, "ID pasien tidak valid.")
    path = _patient_path(pid)
    if not os.path.exists(path):
        raise HTTPException(404, f"Pasien {pid} tidak ditemukan.")
    if not _is_imported(path):
        raise HTTPException(409, "Hanya data hasil impor yang boleh dihapus.")
    os.remove(path)
    return {"deleted": pid}


@app.get("/patient/{patient_id}/predict-realtime")
def predict_realtime(patient_id: str, split: str = "testing"):
    if split not in {"testing", "training"}:
        raise HTTPException(400, "Split harus 'testing' atau 'training'.")
    fpath = _find_patient_file(patient_id, split)
    if not os.path.exists(fpath):
        raise HTTPException(404, f"File {patient_id}-ws-{split}.xml tidak ditemukan")
    parsed = _parse_patient_file(fpath, limit=LOOKBACK)
    values = parsed["values"]
    if len(values) < LOOKBACK:
        raise HTTPException(400, "Data tidak cukup untuk prediksi")

    core = _predict_core(parsed["features"])
    return {
        "patient_id":      patient_id,
        "split":           split,
        "current_glucose": round(values[-1], 1),
        "current_ts":      parsed["timestamps"][-1],
        "prediction_30min": core["prediction_30min"],
        "horizon_minutes": HORIZON,
        "risk":            core["risk"],
        "history_4h":      values,
        "history_ts":      parsed["timestamps"],
        "model_ready":     True,
        "model_version":   MODEL_VERSION,
        "generated_at":    _iso_now(),
        "warnings":        window_warnings(values),
        "features":        FEATURES,
    }


# ── SHAP: latar belakang & penjelasan ───────────────────────────────────────
def _dataset_windows(stride: int = 17, max_windows: int = 400) -> np.ndarray:
    """Jendela ternormalisasi (n, 48, 6) dari data testing OhioT1DM."""
    windows = []
    for path in sorted(glob.glob(os.path.join(DATA_DIR, "*-ws-testing.xml"))):
        if _is_imported(path):
            continue  # baseline SHAP hanya dari dataset riset, bukan data impor
        try:
            parsed = _parse_patient_file(path, limit=20000)
        except Exception:
            continue
        values = np.column_stack(
            [np.asarray(parsed["features"][name], dtype=np.float32) for name in FEATURES]
        )
        if len(values) < LOOKBACK:
            continue
        if FEAT_SCALER is not None:
            scaled = FEAT_SCALER.transform(values)
        else:
            scaled = (values - 40.0) / 360.0
        for i in range(0, len(scaled) - LOOKBACK + 1, stride):
            windows.append(scaled[i:i + LOOKBACK].reshape(-1))
            if len(windows) >= max_windows:
                break
        if len(windows) >= max_windows:
            break
    if not windows:
        return np.empty((0, LOOKBACK * len(FEATURES)))
    return np.array(windows, dtype=np.float64)


def _background_ready() -> bool:
    return _background is not None


def _get_background() -> np.ndarray:
    global _background
    if _background is not None:
        return _background
    with _background_lock:
        if _background is not None:
            return _background
        windows = _dataset_windows()
        if len(windows) == 0:
            raise HTTPException(503, "Data testing tidak tersedia untuk baseline SHAP.")
        from sklearn.cluster import KMeans
        k = min(40, len(windows))
        kmeans = KMeans(n_clusters=k, random_state=42, n_init=10).fit(windows)
        _background = kmeans.cluster_centers_.astype(np.float64)
        print(f"[OK] Background SHAP siap — {k} pusat klaster dari {len(windows)} jendela")
        return _background


def _predict_fn(flat: np.ndarray) -> np.ndarray:
    """Fungsi model untuk Kernel SHAP. Input (n, 48 x 6) ternormalisasi."""
    arr = np.asarray(flat, dtype=np.float32).reshape(-1, LOOKBACK, len(FEATURES))
    out = model.predict(arr, verbose=0)
    return np.asarray(out, dtype=np.float64).reshape(-1, 1)


class ExplainRequest(BaseModel):
    glucose_history: List[float]
    feature_history: Optional[dict] = None
    patient_id: Optional[str] = None
    nsamples: Optional[int] = 400
    glucose_override: Optional[float] = None


@app.post("/explain")
def explain(req: ExplainRequest):
    """Prediksi + Kernel SHAP lokal untuk satu jendela input."""
    _require_model()
    try:
        import shap
    except Exception as exc:  # pragma: no cover
        raise HTTPException(503, f"Paket SHAP tidak tersedia: {exc}")

    values = clean_history(req.glucose_history)
    glucose_override = None
    if req.glucose_override is not None:
        glucose_override = clean_history([req.glucose_override])[0]
    feature_series, values = _resolve_feature_series(
        values, req.feature_history, req.patient_id, glucose_override
    )
    core = _predict_core(feature_series)
    X_norm = build_features(feature_series).reshape(-1).astype(np.float64)
    background = _get_background()

    nsamples = int(max(120, min(req.nsamples or 400, 1024)))
    try:
        with _shap_lock:
            np.random.seed(42)
            explainer = shap.KernelExplainer(_predict_fn, background, link="identity")
            raw = explainer.shap_values(X_norm.reshape(1, -1), nsamples=nsamples, l1_reg=0.0, silent=True)
            if isinstance(raw, list):
                raw = raw[0]
            sv_norm = np.asarray(raw, dtype=np.float64).reshape(-1)[:LOOKBACK * len(FEATURES)]
            baseline_norm = float(np.asarray(explainer.expected_value).ravel()[0])
    except Exception as exc:
        raise HTTPException(500, f"Gagal menghitung SHAP: {exc}")

    scale = _output_scale()
    sv_mgdl = sv_norm * scale
    baseline_mgdl = baseline_norm * scale + GLUCOSE_MIN
    prediction_norm = core["prediction_normalized"]
    recon_norm = baseline_norm + float(sv_norm.sum())
    residual_mgdl = abs((recon_norm - prediction_norm) * scale)

    contributions = []
    for i in range(LOOKBACK):
        lag = (LOOKBACK - 1 - i) * 5
        for feature_index, feature_name in enumerate(FEATURES):
            flat_index = i * len(FEATURES) + feature_index
            raw_value = float(feature_series[feature_name][-LOOKBACK + i])
            unit = FEATURE_UNITS[feature_name]
            contributions.append({
                "index": flat_index,
                "feature": feature_name,
                "lag_minutes": lag,
                "label": FEATURE_LABELS[feature_name] + " "
                         + ("terbaru" if lag == 0 else f"{lag} menit lalu"),
                "value": round(raw_value, 4),
                "unit": unit,
                "value_display": f"{raw_value:.1f} {unit}",
                "value_mgdl": round(raw_value, 1) if feature_name == "glucose" else None,
                "shap_mgdl": round(float(sv_mgdl[flat_index]), 1),
            })
    contributions.sort(key=lambda c: abs(c["shap_mgdl"]), reverse=True)

    return {
        "prediction_30min": core["prediction_30min"],
        "prediction_normalized": core["prediction_normalized"],
        "baseline_mgdl": round(baseline_mgdl, 1),
        "baseline_normalized": round(baseline_norm, 6),
        "contributions": contributions,
        "input_window": core["input_window"],
        "input_features": core["input_features"],
        "risk": core["risk"],
        "horizon_minutes": HORIZON,
        "model_version": MODEL_VERSION,
        "generated_at": _iso_now(),
        "method": {
            "name": "Kernel SHAP (model-agnostic)",
            "nsamples": nsamples,
            "background_samples": int(len(background)),
            "background_source": "k-means klaster jendela data testing OhioT1DM",
            "output_space": "mg/dL (konversi linier dari output ternormalisasi)",
            "additivity_residual_mgdl": round(residual_mgdl, 3),
        },
        "warnings": window_warnings(values),
        "patient_id": req.patient_id,
    }


@app.get("/explain/global")
def global_importance(force: bool = False, sample_size: int = 16, nsamples: int = 280):
    """Mean |SHAP| per lag pada sampel jendela dataset (bukan penjelasan lokal)."""
    _require_model()
    cache = {}
    if os.path.exists(GLOBAL_SHAP_CACHE) and not force:
        try:
            with open(GLOBAL_SHAP_CACHE, "r", encoding="utf-8") as fh:
                cache = json.load(fh)
            expected_features = LOOKBACK * len(FEATURES)
            if (
                cache.get("model_version") == MODEL_VERSION
                and len(cache.get("features", [])) == expected_features
            ):
                return cache
        except Exception:
            cache = {}

    try:
        import shap
    except Exception as exc:
        raise HTTPException(503, f"Paket SHAP tidak tersedia: {exc}")

    windows = _dataset_windows(stride=97, max_windows=600)
    if len(windows) < 2:
        raise HTTPException(503, "Data testing tidak cukup untuk analisis global.")
    rng = np.random.RandomState(42)
    idx = rng.choice(len(windows), size=min(sample_size, len(windows)), replace=False)
    X = windows[idx]
    background = _get_background()

    with _shap_lock:
        np.random.seed(42)
        explainer = shap.KernelExplainer(_predict_fn, background, link="identity")
        raw = explainer.shap_values(X, nsamples=nsamples, l1_reg=0.0, silent=True)
        if isinstance(raw, list):
            raw = raw[0]
        sv = np.asarray(raw, dtype=np.float64).reshape(X.shape[0], LOOKBACK, len(FEATURES))

    scale = _output_scale()
    mean_abs = np.abs(sv).mean(axis=0) * scale
    features = []
    for i in range(LOOKBACK):
        lag = (LOOKBACK - 1 - i) * 5
        for feature_index, feature_name in enumerate(FEATURES):
            features.append({
                "feature": feature_name,
                "lag_minutes": lag,
                "label": FEATURE_LABELS[feature_name] + " "
                         + ("terbaru" if lag == 0 else f"{lag} menit lalu"),
                "mean_abs_shap_mgdl": round(float(mean_abs[i, feature_index]), 1),
            })
    features.sort(key=lambda f: f["mean_abs_shap_mgdl"], reverse=True)

    payload = {
        "model_version": MODEL_VERSION,
        "generated_at": _iso_now(),
        "sample_size": int(len(X)),
        "nsamples": nsamples,
        "method": "Kernel SHAP (model-agnostic), mean |SHAP|",
        "features": features,
        "note": (
            "Importance global dihitung dari sampel jendela data testing, "
            "bukan penjelasan untuk satu prediksi pasien."
        ),
    }
    try:
        os.makedirs(RESULTS_DIR, exist_ok=True)
        with open(GLOBAL_SHAP_CACHE, "w", encoding="utf-8") as fh:
            json.dump(payload, fh, ensure_ascii=False, indent=2)
    except Exception as exc:
        print(f"[WARN] Gagal menyimpan cache global SHAP: {exc}")
    return payload