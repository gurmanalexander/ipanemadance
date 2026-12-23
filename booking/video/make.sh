#!/usr/bin/env bash
# Собирает видео целиком: bash video/make.sh <рабочая папка> [модель piper .onnx]
# Поднимает приложение на http://okoshko.test с отдельной базой booking_video (порт 80 нужен для красивой ссылки в кадре).
set -euo pipefail
cd "$(dirname "$0")/.."
work=$(realpath -m "$1")
mkdir -p "$work" docs/video

${PYTHON:-python3} video/speak.py "$work" ${2:+"$2"}

export DB_DATABASE=booking_video APP_URL=http://okoshko.test PHP_CLI_SERVER_WORKERS=6 WEBHOOK_SINK_ENABLED=true WEBHOOK_SINK_URL=http://127.0.0.1
php artisan migrate:fresh --force >/dev/null
php artisan queue:work --sleep=0.3 >/dev/null 2>&1 & queue=$!
(cd public && exec php -S 127.0.0.1:80 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >/dev/null 2>&1 & web=$!
trap 'kill $queue $web 2>/dev/null || true' EXIT
sleep 1

node video/record.cjs http://okoshko.test "$work"
python3 video/assemble.py "$work" docs/video/okoshko-guide.mp4
