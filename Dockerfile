FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    APACHE_RUN_DIR=/var/run/apache2 \
    APACHE_PID_FILE=/var/run/apache2/apache2.pid \
    APACHE_LOCK_DIR=/var/lock/apache2 \
    APACHE_LOG_DIR=/var/log/apache2 \
    APACHE_RUN_USER=www-data \
    APACHE_RUN_GROUP=www-data

RUN apt-get update && apt-get install -y --no-install-recommends \
    apache2 \
    libapache2-mod-php \
    php-curl \
    supervisor \
    && rm -rf /var/lib/apt/lists/* \
    && sed -i 's/^Listen 80$/Listen 7860/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:7860>/' /etc/apache2/sites-available/000-default.conf

WORKDIR /app
COPY requirements-hf.txt /app/requirements-hf.txt
RUN python -m pip install --no-cache-dir -r requirements-hf.txt

COPY api.py /app/api.py
COPY *-ws-*.xml /app/
COPY models/ /app/models/
COPY glucast_data.py evaluate_baselines.py /app/
COPY results/ /app/results/
# Lengkapi perbandingan metode konvensional vs LSTM (butuh TensorFlow).
# Tidak menggagalkan build bila gagal; hasil tersimpan tetap dipakai.
RUN python evaluate_baselines.py || echo "[WARN] evaluate_baselines gagal, memakai hasil tersimpan"
# Hapus halaman default Apache ("It works!") agar index.php yang tampil.
RUN rm -f /var/www/html/index.html \
    && printf '<IfModule mod_dir.c>\n    DirectoryIndex index.php index.html\n</IfModule>\n' > /etc/apache2/mods-available/dir.conf
COPY web/ /var/www/html/
# Batas upload untuk fitur impor CSV (5 MB di aplikasi).
RUN for d in /etc/php/*/apache2/conf.d; do \
      printf 'upload_max_filesize = 6M\npost_max_size = 8M\n' > "$d/99-glucast.ini"; \
    done
COPY deploy/supervisord.conf /etc/supervisor/conf.d/glucast.conf

# Riwayat prediksi berada di luar document root (/var/www/html), tetapi
# harus dapat ditulis oleh proses Apache/PHP. Halaman model juga membaca
# results/ dari root web (/var/www/results).
RUN mkdir -p /var/www/storage \
    && chown -R www-data:www-data /var/www/storage \
    && ln -s /app/results /var/www/results

# Riwayat prediksi contoh disalin ke penyimpanan saat pertama kali start.
COPY storage/predictions.json /app/seed/predictions.json
COPY deploy/start.sh /usr/local/bin/glucast-start
RUN sed -i 's/\r$//' /usr/local/bin/glucast-start && chmod +x /usr/local/bin/glucast-start

# Railway mengisi $PORT; tanpa itu (mis. Hugging Face) tetap 7860.
EXPOSE 7860
CMD ["/usr/local/bin/glucast-start"]
