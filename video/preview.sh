#!/usr/bin/env bash
# Превью для README: bash video/preview.sh. GitHub не проигрывает mp4 из репозитория прямо на странице, поэтому GIF.
# Отрезки взяты из готовых видео: расписание, ссылка, запись клиента, запись у администратора.
set -euo pipefail
cd "$(dirname "$0")/.."
admin=public/help-media/admin.mp4 client=public/help-media/client.mp4
ffmpeg -v error -y -ss 28.6 -t 16.6 -i $admin -ss 52 -t 7.6 -i $admin -ss 11.3 -t 15.8 -i $client -ss 59.7 -t 6.2 -i $admin -filter_complex \
    "[0:v][1:v][2:v][3:v]concat=n=4:v=1,setpts=PTS/1.6,fps=10,scale=880:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=96[p];[b][p]paletteuse=dither=none:diff_mode=rectangle" \
    docs/images/preview.gif
