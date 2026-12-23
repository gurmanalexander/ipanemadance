#!/usr/bin/env bash
# Превью для README: bash video/preview.sh. GitHub не проигрывает mp4 из репозитория прямо на странице, поэтому GIF.
# Отрезки взяты из готовых видео: расписание, ссылка, запись клиента, запись у администратора.
set -euo pipefail
cd "$(dirname "$0")/.."
admin=public/help-media/admin.mp4 client=public/help-media/client.mp4
ffmpeg -v error -y -ss 31.9 -t 20.0 -i $admin -ss 58.7 -t 8.5 -i $admin -ss 13.5 -t 15.6 -i $client -ss 67.2 -t 7.6 -i $admin -filter_complex \
    "[0:v][1:v][2:v][3:v]concat=n=4:v=1,setpts=PTS/1.6,fps=10,scale=880:-1:flags=lanczos,split[a][b];[a]palettegen=max_colors=96[p];[b][p]paletteuse=dither=none:diff_mode=rectangle" \
    docs/images/preview.gif
