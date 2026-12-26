#!/bin/sh
set -e
cd /app/backend

# Folder ini bisa kosong jika volume dipasang di storage/app.
mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs

php artisan migrate --force

# Data awal hanya diisi sekali, saat belum ada akun sama sekali.
users=$(php artisan tinker --execute='echo \Illuminate\Support\Facades\DB::table("users")->count();')
if [ "$users" = "0" ]; then
    if [ -z "$INITIAL_ADMIN_PASSWORD" ]; then
        echo "INITIAL_ADMIN_PASSWORD belum diisi. Isi di tab Variables, lalu deploy ulang." >&2
        exit 1
    fi
    php artisan db:seed --force
fi

# Penjadwal tagihan iuran otomatis.
php artisan schedule:work &

exec frankenphp run --config /etc/caddy/Caddyfile
