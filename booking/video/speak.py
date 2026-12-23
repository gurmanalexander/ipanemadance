"""Озвучивает реплики из narration.json: python speak.py <рабочая папка> [модель piper .onnx]

Готовое видео озвучил RHVoice, голос Elena (apt install rhvoice rhvoice-russian).
По проверке распознаванием речи он разборчивее русских голосов piper, хотя звучит менее живо.
"""
import json, pathlib, subprocess, sys, wave

work = pathlib.Path(sys.argv[1])
model = sys.argv[2] if len(sys.argv) > 2 else None
out = work / 'audio'
out.mkdir(parents=True, exist_ok=True)
items = json.loads((pathlib.Path(__file__).parent / 'narration.json').read_text())

if model:
    from piper_tts import PiperVoice, SynthesisConfig
    voice = PiperVoice.load(model)
    config = SynthesisConfig(length_scale=1.0)

for item in items:
    raw = out / f"{item['id']}.raw.wav"
    text = item.get('speech', item['text']).replace('«', '').replace('»', '')
    if model:
        with wave.open(str(raw), 'wb') as file:
            voice.synthesize_wav(text, file, syn_config=config)
    else:
        subprocess.run(['RHVoice-test', '-p', 'elena', '-o', raw], input=text.encode(), check=True)
    # Обрезаем тишину по краям и выравниваем громкость.
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-i', raw, '-af',
                    'silenceremove=start_periods=1:start_threshold=-50dB,areverse,silenceremove=start_periods=1:start_threshold=-50dB,areverse,loudnorm=I=-17:TP=-2:LRA=7',
                    '-ar', '48000', '-ac', '1', out / f"{item['id']}.wav"], check=True)
    raw.unlink()
print('Реплик:', len(items))
