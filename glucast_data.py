"""Preprocessing data OhioT1DM bersama (tanpa TensorFlow).

Dipakai oleh skrip training, evaluasi LSTM, dan evaluasi pembanding
supaya semua metode dinilai pada jendela data yang identik.
"""

import xml.etree.ElementTree as ET

import numpy as np
import pandas as pd


FEATURES = ["glucose", "carbs", "bolus_dose", "basal_rate", "heart_rate", "steps"]
LOOKBACK = 48
HORIZON_STEPS = 6


def _events(root, section_name, value_attr, aggregate="sum"):
    section = root.find(section_name)
    rows = []
    if section is not None:
        for event in section:
            try:
                timestamp = event.get("ts") or event.get("ts_begin")
                timestamp = pd.to_datetime(
                    timestamp, format="%d-%m-%Y %H:%M:%S"
                ).round("5min")
                rows.append((timestamp, float(event.get(value_attr, 0))))
            except (TypeError, ValueError):
                continue
    if not rows:
        return pd.Series(dtype=float)
    values = pd.DataFrame(rows, columns=["timestamp", "value"])
    return getattr(values.groupby("timestamp")["value"], aggregate)()


def read_patient(path):
    root = ET.parse(path).getroot()
    glucose_section = root.find("glucose_level")
    rows = []
    if glucose_section is None:
        return pd.DataFrame(columns=FEATURES)
    for event in glucose_section:
        try:
            timestamp = pd.to_datetime(
                event.get("ts"), format="%d-%m-%Y %H:%M:%S"
            ).round("5min")
            rows.append((timestamp, float(event.get("value", 0))))
        except (TypeError, ValueError):
            continue
    if not rows:
        return pd.DataFrame(columns=FEATURES)

    glucose = pd.DataFrame(rows, columns=["timestamp", "glucose"])
    glucose = glucose.drop_duplicates("timestamp").sort_values("timestamp")
    grid = pd.date_range(glucose["timestamp"].min(), glucose["timestamp"].max(), freq="5min")
    frame = glucose.set_index("timestamp").reindex(grid)
    frame["glucose"] = frame["glucose"].interpolate(limit_direction="both")
    frame.index.name = "timestamp"

    frame["carbs"] = _events(root, "meal", "carbs").reindex(frame.index)
    frame["bolus_dose"] = _events(root, "bolus", "dose").reindex(frame.index)
    frame["basal_rate"] = _events(root, "basal", "value", "mean").reindex(frame.index)
    frame["heart_rate"] = _events(
        root, "basis_heart_rate", "value", "mean"
    ).reindex(frame.index)
    frame["steps"] = _events(root, "basis_steps", "value").reindex(frame.index)
    frame["basal_rate"] = frame["basal_rate"].ffill().fillna(0)
    frame["heart_rate"] = frame["heart_rate"].ffill().fillna(70)
    frame[["carbs", "bolus_dose", "steps"]] = frame[
        ["carbs", "bolus_dose", "steps"]
    ].fillna(0)
    return frame[FEATURES].astype(np.float32)
