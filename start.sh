#!/usr/bin/env bash
# ============================================================
#  KTM-Gate — Menjalankan server PHP bawaan (tanpa Apache/nginx).
#
#  Lokal  :  bash start.sh            → http://localhost:8080
#  Railway:  PORT otomatis disuntikkan → server mendengarkan 0.0.0.0:$PORT
#
#  Router router.php ikut menjaga keamanan file sensitif
#  (server bawaan PHP tidak membaca .htaccess).
# ============================================================
set -e
cd "$(dirname "$0")"

PORT="${PORT:-8080}"

# Railway + Volume: arahkan ./uploads ke folder volume (mis. /data/uploads)
# agar foto tetap bisa diakses lewat URL /uploads/... dan permanen.
if [ -n "${KTMGATE_UPLOAD_DIR:-}" ] && [ "$KTMGATE_UPLOAD_DIR" != "$(pwd)/uploads" ]; then
  mkdir -p "$KTMGATE_UPLOAD_DIR/dokumentasi" "$KTMGATE_UPLOAD_DIR/kendaraan"
  [ -f uploads/.htaccess ] && cp -n uploads/.htaccess "$KTMGATE_UPLOAD_DIR/.htaccess" || true
  rm -rf uploads
  ln -s "$KTMGATE_UPLOAD_DIR" uploads
fi
# folder SQLite (volume) harus ada
if [ -n "${KTMGATE_DB_SQLITE_PATH:-}" ]; then
  mkdir -p "$(dirname "$KTMGATE_DB_SQLITE_PATH")"
fi
# jumlah proses worker (Linux) — permintaan berbarengan (ESP32 poll,
# dashboard polling, kamera) tidak saling menunggu.
WORKERS="${PHP_CLI_SERVER_WORKERS:-8}"

echo "KTM-Gate berjalan di http://0.0.0.0:${PORT} (worker: ${WORKERS})"
export PHP_CLI_SERVER_WORKERS="$WORKERS"
exec php -S "0.0.0.0:${PORT}" router.php
