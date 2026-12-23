"""Озвучивает реплики: python speak.py <admin|client|cases> <рабочая папка>

Голос выбирают переменные окружения:
  ELEVENLABS_VOICE_ID   голос из ElevenLabs, например клонированный голос автора
  ELEVENLABS_API_KEY    ключ. Берётся только из окружения, в файлы его не записывать
  ELEVENLABS_MODEL      модель, по умолчанию eleven_multilingual_v2
Без ELEVENLABS_VOICE_ID говорит бесплатный RHVoice, голос Elena (apt install rhvoice rhvoice-russian).

Реплики складываются в кеш: при повторном запуске платными остаются только изменённые фразы.
"""
import hashlib, json, os, pathlib, subprocess, sys, urllib.error, urllib.request

name, work = sys.argv[1], pathlib.Path(sys.argv[2])
voice = os.environ.get('ELEVENLABS_VOICE_ID')
model = os.environ.get('ELEVENLABS_MODEL', 'eleven_multilingual_v2')
settings = {'stability': 0.5, 'similarity_boost': 0.8, 'style': 0.0, 'use_speaker_boost': True}
items = json.loads((pathlib.Path(__file__).parent / 'narration' / f'{name}.json').read_text())
out, cache = work / 'audio', work.parent / 'voice-cache'
for folder in (out, cache):
    folder.mkdir(parents=True, exist_ok=True)


def elevenlabs(index, target):
    # Соседние фразы помогают модели держать одну интонацию на протяжении всего видео.
    neighbour = lambda i: spoken(items[i]) if 0 <= i < len(items) else None
    body = {'text': spoken(items[index]), 'model_id': model, 'voice_settings': settings,
            'previous_text': neighbour(index - 1), 'next_text': neighbour(index + 1)}
    request = urllib.request.Request(
        f'https://api.elevenlabs.io/v1/text-to-speech/{voice}?output_format=mp3_44100_128',
        data=json.dumps(body).encode(),
        headers={'Content-Type': 'application/json', 'xi-api-key': os.environ.get('ELEVENLABS_API_KEY', '')})
    try:
        with urllib.request.urlopen(request, timeout=120) as response:
            target.write_bytes(response.read())
    except urllib.error.HTTPError as error:
        sys.exit(f'ElevenLabs ответил {error.code}: {error.read().decode()[:400]}')


def rhvoice(index, target):
    subprocess.run(['RHVoice-test', '-p', 'elena', '-o', target], input=spoken(items[index]).encode(), check=True)


def spoken(item):
    return item.get('speech', item['text']).replace('«', '').replace('»', '')


paid = 0
for index, item in enumerate(items):
    key = hashlib.sha256(json.dumps([voice, model, settings, spoken(item)] if voice else ['rhvoice', spoken(item)]).encode()).hexdigest()[:24]
    raw = cache / f"{key}.{'mp3' if voice else 'wav'}"
    if not raw.exists():
        (elevenlabs if voice else rhvoice)(index, raw)
        paid += len(spoken(item)) if voice else 0
    # Обрезаем тишину по краям и выравниваем громкость.
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', raw, '-af',
                    'silenceremove=start_periods=1:start_threshold=-50dB,areverse,silenceremove=start_periods=1:start_threshold=-50dB,areverse,loudnorm=I=-17:TP=-2:LRA=7',
                    '-ar', '48000', '-ac', '1', out / f"{item['id']}.wav"], check=True)
print(f'{name}: реплик {len(items)}, оплачено символов {paid}')
