#!/usr/bin/env bash
#
# Deploy / update Portal ATK-RTK di server Linux dari GitHub.
#
# Jalankan dari folder aplikasi di server, sebagai user pemilik folder (bukan root):
#   ./deploy.sh
#
# Variabel opsional:
#   BRANCH=main          branch yang di-deploy
#   SKIP_ASSETS=1        lewati npm ci + npm run build (bila Node tidak ada di server)
#
# Script ini tidak menyentuh .env dan tidak menghapus perubahan lokal di server:
# bila ada file yang diubah langsung di server, git pull akan berhenti dengan error.

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BRANCH="${BRANCH:-main}"

cd "$APP_DIR"

if [ ! -f .env ]; then
    echo "File .env belum ada. Salin dari .env.example dan isi dulu (lihat DEPLOY.md)." >&2
    exit 1
fi

echo "==> Mode maintenance"
php artisan down --retry=60 || true
trap 'echo "==> Aplikasi dinyalakan kembali"; php artisan up' EXIT

echo "==> Ambil kode terbaru ($BRANCH)"
git fetch origin "$BRANCH"
git checkout "$BRANCH"
git pull --ff-only origin "$BRANCH"

echo "==> Dependensi PHP"
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

if [ "${SKIP_ASSETS:-0}" != "1" ]; then
    echo "==> Build aset (Vite)"
    npm ci --no-audit --no-fund
    npm run build
fi

echo "==> Migrasi database"
php artisan migrate --force

echo "==> Cache konfigurasi, route, dan view"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "==> Selesai: $(git log --oneline -1)"
