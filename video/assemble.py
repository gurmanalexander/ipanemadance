"""Монтирует кадры, титры и голос: python assemble.py <рабочая папка> <результат.mp4>"""
import json, pathlib, subprocess, sys
from concurrent.futures import ProcessPoolExecutor
from PIL import Image

work, target = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
timeline = json.loads((work / 'timeline.json').read_text())
segments, total = timeline['segments'], timeline['total']
composed = work / 'composed'
composed.mkdir(exist_ok=True)
for old in composed.iterdir():
    old.unlink()

# События: смена кадра или титра. Чаще 30 раз в секунду кадры не нужны.
def segment_at(time):
    return max((i for i, s in enumerate(segments) if s['start'] <= time + 1), default=0)

events, frames = [], timeline['frames']
phones = list(dict.fromkeys(frame['phone'] for frame in frames if frame['phone']))
for index, frame in enumerate(frames):
    end = frames[index + 1]['at'] if index + 1 < len(frames) else total
    if end - frame['at'] < 33 and index + 1 < len(frames) and frames[index + 1]['scene'] == frame['scene']:
        continue
    events.append((frame['at'], frame['file'], frame['phone']))
points = sorted({0, *(e[0] for e in events), *(s['start'] for s in segments)})
shots = []
for i, start in enumerate(points):
    current = max((e for e in events if e[0] <= start), default=events[0])
    shots.append((start, (points[i + 1] if i + 1 < len(points) else total) - start, current[1], current[2], segment_at(start)))

def compose(job):
    name, (_, _, file, phone, segment) = job
    canvas = Image.new('RGB', (1920, 1080), '#f6f7f9')
    if phone:
        canvas.paste(Image.open(work / 'overlay' / f'phone-{phones.index(phone)}.png'), (0, 0))
    shot = Image.open(work / 'frames' / file).convert('RGB')
    assert shot.height == 960, f'Кадр {shot.size} вместо 960 точек в высоту'
    canvas.paste(shot, ((1920 - shot.width) // 2, 0))
    canvas.paste(Image.open(work / 'overlay' / f'caption-{segment:02d}.png'), (0, 960))
    canvas.save(composed / name, quality=95)

if __name__ == '__main__':
    subprocess.run(['node', pathlib.Path(__file__).parent / 'overlay.cjs', work], check=True)
    jobs = [(f'{i:06d}.jpg', shot) for i, shot in enumerate(shots)]
    with ProcessPoolExecutor() as pool:
        list(pool.map(compose, jobs, chunksize=16))

    (work / 'video.txt').write_text(''.join(f"file 'composed/{name}'\nduration {shot[1] / 1000:.4f}\n" for name, shot in jobs) + f"file 'composed/{jobs[-1][0]}'\n")

    stamp = lambda ms, sep='.': f'{int(ms // 3600000):02d}:{int(ms // 60000 % 60):02d}:{int(ms // 1000 % 60):02d}{sep}{int(ms % 1000):03d}'
    target.with_suffix('.vtt').write_text('WEBVTT\n\n' + ''.join(f"{stamp(s['start'])} --> {stamp(s['start'] + s['length'])}\n{s['text']}\n\n" for s in segments))
    chapters = [(0, 'Введение')] + [(s['start'], s['chapter']) for s in segments if s.get('chapter')]
    ends = [c[0] for c in chapters[1:]] + [total]
    (work / 'chapters.txt').write_text(';FFMETADATA1\ntitle=Окошко: как пользоваться\n' + ''.join(
        f'[CHAPTER]\nTIMEBASE=1/1000\nSTART={int(c[0])}\nEND={int(e)}\ntitle={c[1]}\n' for c, e in zip(chapters, ends)))

    voices = [arg for s in segments for arg in ('-i', str(work / 'audio' / f"{s['id']}.wav"))]
    delays = ';'.join(f"[{i + 2}:a]adelay={int(s['start'])}[a{i}]" for i, s in enumerate(segments))
    mix = ''.join(f'[a{i}]' for i in range(len(segments))) + f'amix=inputs={len(segments)}:normalize=0,apad[voice]'
    subprocess.run(['ffmpeg', '-v', 'error', '-y', '-f', 'concat', '-safe', '0', '-i', work / 'video.txt', '-i', work / 'chapters.txt', *voices,
                    '-filter_complex', f'[0:v]fps=30,tpad=stop_mode=clone:stop_duration=30[v];{delays};{mix}', '-map', '[v]', '-map', '[voice]', '-map_metadata', '1', '-t', f'{total / 1000:.3f}',
                    '-c:v', 'libx264', '-preset', 'medium', '-crf', '21', '-tune', 'animation', '-pix_fmt', 'yuv420p',
                    '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', target], check=True)
    print('\n'.join(f'{stamp(c[0])[3:8]} {c[1]}' for c in chapters))
