"""Train the deployable GLUCAST LSTM with all six OhioT1DM features."""

import glob
import os

import joblib
import numpy as np
import pandas as pd
import tensorflow as tf
from sklearn.preprocessing import MinMaxScaler
from tensorflow.keras import Sequential
from tensorflow.keras.callbacks import EarlyStopping
from tensorflow.keras.layers import Dense, Dropout, Input, LSTM
from tensorflow.keras.optimizers import Adam

from glucast_data import FEATURES, HORIZON_STEPS, LOOKBACK, read_patient  # noqa: F401


DATA_DIR = os.path.dirname(os.path.abspath(__file__))
MODEL_DIR = os.path.join(DATA_DIR, "models")


def make_sequences(frames, scaler):
    scaled_frames = [scaler.transform(frame) for frame in frames]
    inputs, targets = [], []
    for scaled in scaled_frames:
        for index in range(LOOKBACK, len(scaled) - HORIZON_STEPS + 1):
            inputs.append(scaled[index - LOOKBACK:index])
            targets.append(scaled[index + HORIZON_STEPS - 1, 0])
    return np.asarray(inputs, dtype=np.float32), np.asarray(targets, dtype=np.float32)


def main():
    train_frames = []
    for path in sorted(glob.glob(os.path.join(DATA_DIR, "*-ws-training.xml"))):
        frame = read_patient(path)
        if len(frame) >= LOOKBACK + HORIZON_STEPS:
            train_frames.append(frame)
    if not train_frames:
        raise RuntimeError("Tidak ada data training pasien yang valid.")

    scaler = MinMaxScaler()
    scaler.fit(np.concatenate(train_frames, axis=0))
    X_train, y_train = make_sequences(train_frames, scaler)

    model = Sequential([
        Input(shape=(LOOKBACK, len(FEATURES))),
        LSTM(64, return_sequences=True),
        Dropout(0.2),
        LSTM(32),
        Dropout(0.2),
        Dense(1),
    ])
    model.compile(optimizer=Adam(learning_rate=0.001), loss="mse")
    model.fit(
        X_train,
        y_train,
        epochs=30,
        batch_size=32,
        validation_split=0.1,
        callbacks=[EarlyStopping(monitor="val_loss", patience=5, restore_best_weights=True)],
        verbose=1,
    )
    os.makedirs(MODEL_DIR, exist_ok=True)
    model.save(os.path.join(MODEL_DIR, "glucast_lstm_final.keras"))
    joblib.dump(scaler, os.path.join(MODEL_DIR, "glucast_final_scaler.pkl"))
    print(f"saved six-feature model; samples={len(X_train)} features={FEATURES}")


if __name__ == "__main__":
    main()
