#!/usr/bin/env bash
# Собирает одно видео: bash video/make.sh <admin|client|cases> <рабочая папка>
# Готовые файлы: public/help-media/<имя>.mp4, .jpg (обложка) и .vtt (титры текстом).
#
# Приложение поднимается на http://okoshko.test с отдельной базой booking_video_<имя>.
# Нужен порт 80: тогда ссылка в кадре выглядит как настоящая. У каждого видео свой адрес 127.0.0.x,
# поэтому их можно собирать одновременно. Голос описан в speak.py.
set -euo pipefail
cd "$(dirname "$0")/.."
name=$1 work=$(realpath -m "$2/$1") target=public/help-media
case $name in
    admin) ip=127.0.0.1 ;;
    client) ip=127.0.0.2 ;;
    cases) ip=127.0.0.3 ;;
    *) echo "Неизвестное видео: $name" >&2; exit 1 ;;
esac
mkdir -p "$work" $target

[ -n "${SKIP_VOICE:-}" ] || python3 video/speak.py "$name" "$work"

# Видео об исключениях «ломает» внешнюю систему, поэтому между ней и очередью стоит посредник (cases.cjs).
sink=http://$ip
[ "$name" != cases ] || sink=http://127.0.0.1:8099

export DB_DATABASE=booking_video_$name APP_URL=http://okoshko.test PHP_CLI_SERVER_WORKERS=6 WEBHOOK_SINK_ENABLED=true WEBHOOK_SINK_URL=$sink OTP_DRIVER=test
php artisan migrate:fresh --force >/dev/null
php artisan queue:work --sleep=0.3 >/dev/null 2>&1 & queue=$!
(cd public && exec php -S $ip:80 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) >/dev/null 2>&1 & web=$!
trap 'kill $queue $web 2>/dev/null || true' EXIT
sleep 1

node "video/$name.cjs" http://okoshko.test $ip "$work" 8099
[ -z "${ONLY_RECORD:-}" ] || exit 0
python3 video/assemble.py "$work" "$target/$name.mp4"
ffmpeg -v error -y -ss 2 -i "$target/$name.mp4" -frames:v 1 -vf scale=1280:-1 -q:v 4 "$target/$name.jpg"
