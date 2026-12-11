"""Small board-only / standings-only loops for the create form's type step.

Cut from the guide videos in public/videos: each clip is cropped to the
board or the standings panel, without the site header or sidebar. Bingo's
guide video is mostly dialogs, so its clip is recorded on its own
(bingo-record.mjs, bingo-encode.py).

    python tools/videos/preview/crop.py

Writes preview-<type>-<hash>.{webm,mp4} and a poster to public/videos/ and
prints the names to put in TypeFields.vue.
"""
import hashlib
import os
import shutil
import subprocess
import sys
import tempfile

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..', '..'))
VIDEOS = os.path.join(ROOT, 'public', 'videos')
FFMPEG = os.environ.get('FFMPEG', 'ffmpeg')
WIDTH = 640

# source and crop (w, h, x, y).
CLIPS = {
    'snakes-ladders': {'source': 'sl-board-f0050b86.webm', 'crop': (1023, 1023, 72, 159)},
    'skill-race': {'source': 'skill-race-f2b51bd7.webm', 'crop': (1012, 1272, 78, 165)},
    'drop-race': {'source': 'drop-race-6bca09a8.webm', 'crop': (1012, 1272, 78, 165)},
}


def run(*args):
    subprocess.run([FFMPEG, '-v', 'error', '-y', *args], check=True)


def filter_for(clip):
    w, h, x, y = clip['crop']

    return f'[0:v]crop={w}:{h}:{x}:{y},scale={WIDTH}:-2,setsar=1[v]'


def hashed(path, name, ext):
    digest = hashlib.sha256(open(path, 'rb').read()).hexdigest()[:8]
    target = os.path.join(VIDEOS, f'{name}-{digest}.{ext}')
    shutil.copyfile(path, target)

    return os.path.basename(target)


def main():
    work = tempfile.mkdtemp()

    for kind, clip in CLIPS.items():
        source = os.path.join(VIDEOS, clip['source'])
        graph = filter_for(clip)
        webm, mp4, poster = (os.path.join(work, f'{kind}.{e}') for e in ('webm', 'mp4', 'webp'))

        run('-i', source, '-filter_complex', graph, '-map', '[v]', '-an',
            '-c:v', 'libvpx-vp9', '-crf', '36', '-b:v', '0', '-row-mt', '1', webm)
        run('-i', source, '-filter_complex', graph, '-map', '[v]', '-an',
            '-c:v', 'libx264', '-crf', '26', '-preset', 'slow', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', mp4)
        run('-i', webm, '-frames:v', '1', '-c:v', 'libwebp', '-quality', '80', poster)

        name = f'preview-{kind}'
        print(kind, hashed(webm, name, 'webm'), hashed(mp4, name, 'mp4'), hashed(poster, f'{name}-poster', 'webp'))

    shutil.rmtree(work)


if __name__ == '__main__':
    sys.exit(main())
