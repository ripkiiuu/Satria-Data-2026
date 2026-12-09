#!/bin/sh
# Entrypoint container GLUCAST (Railway / Hugging Face / Docker biasa).
# - Apache mendengarkan $PORT (Railway mengisinya otomatis; default 7860).
# - Riwayat prediksi & data impor disimpan di volume bila variabelnya diisi:
#     GLUCAST_STORAGE_DIR=/data/storage   GLUCAST_IMPORT_DIR=/data/imports
set -e

PORT="${PORT:-7860}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

STORAGE="${GLUCAST_STORAGE_DIR:-/var/www/storage}"
mkdir -p "$STORAGE"
if [ ! -f "$STORAGE/predictions.json" ] && [ -f /app/seed/predictions.json ]; then
    cp /app/seed/predictions.json "$STORAGE/predictions.json"
fi
chown -R www-data:www-data "$STORAGE"

if [ -n "$GLUCAST_IMPORT_DIR" ]; then
    mkdir -p "$GLUCAST_IMPORT_DIR"
fi

echo "GLUCAST: port ${PORT}, storage ${STORAGE}, impor ${GLUCAST_IMPORT_DIR:-/app}"
exec /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
