#!/bin/sh
# Entrypoint container Vercel: jalankan FastAPI, tunggu siap, lalu Apache.
set -e
PORT="${PORT:-80}"
sed -i "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]*>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /app
python -m uvicorn api:app --host 127.0.0.1 --port 8000 &

python - <<'PY'
import time, urllib.request
for _ in range(240):
    try:
        urllib.request.urlopen("http://127.0.0.1:8000/", timeout=2)
        print("GLUCAST API siap", flush=True)
        break
    except Exception:
        time.sleep(0.5)
PY

exec /usr/sbin/apachectl -D FOREGROUND
