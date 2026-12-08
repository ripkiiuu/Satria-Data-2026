---
title: GLUCAST
emoji: 🩺
colorFrom: blue
colorTo: cyan
sdk: docker
app_port: 7860
pinned: false
---

# GLUCAST

Dashboard demonstrasi pemantauan dan prediksi glukosa berbasis dataset OhioT1DM.
Model LSTM memakai 48 langkah × 6 fitur (glukosa, karbohidrat, bolus, basal,
detak jantung, langkah) dan memperkirakan satu nilai glukosa 30 menit ke depan.
Penjelasan SHAP dihitung dari model yang sama, bukan nilai contoh.
Hasil model bersifat informatif dan bukan pengganti penilaian tenaga medis.

## Deploy sebagai Hugging Face Space

1. Buat Space baru dengan SDK **Docker**.
2. Unggah/push isi repository ini ke Space. Pastikan berkas `models/`, enam pasang XML pasien, `api.py`, `web/`, `Dockerfile`, dan `requirements-hf.txt` ikut terunggah.
3. Tunggu image selesai dibangun, lalu buka URL Space. Aplikasi menyajikan PHP pada port 7860 dan FastAPI secara internal pada port 8000.

Space gratis dapat tidur saat tidak digunakan dan butuh waktu untuk bangun. Build pertama juga mengunduh TensorFlow, sehingga prosesnya cukup besar. Pastikan Anda berhak mempublikasikan dataset dan model sebelum memakai Space publik.

## Akun demo

| Peran | Nama pengguna | Kata sandi |
| --- | --- | --- |
| Administrator | `admin` | `glucast-admin` |
| Pasien 559 | `pasien559` | `glucast-pasien` |
| Pasien 563 | `pasien563` | `glucast-pasien` |

Buka `http://localhost:8080/login.php`. Peran dan cakupan pasien ditentukan
di sisi server melalui sesi PHP.

## Model aktif

- Artefak aktif: `models/glucast_lstm_final.keras` + `models/glucast_final_scaler.pkl`.
- Input: 48 langkah × 6 fitur, interval 5 menit (4 jam).
- Keluaran: satu nilai glukosa, horizon 30 menit.
- Cache importance global: `results/global_shap.json`.
- Model yang digunakan aplikasi hanya model LSTM enam fitur. Record prediksi
  yang tampil di antarmuka harus memiliki 48 input untuk masing-masing enam
  fitur dan 288 kontribusi SHAP.

## Menjalankan lokal

Ikuti `CARA_MENJALANKAN.txt` untuk menjalankan FastAPI dan PHP secara terpisah.
