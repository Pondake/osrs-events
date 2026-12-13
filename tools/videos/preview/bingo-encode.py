"""Crossfades bingo-record.mjs's stills into the bingo preview clip.

    node tools/videos/preview/bingo-record.mjs
    python tools/videos/preview/bingo-encode.py
"""
import glob
import os
import shutil
import sys
import tempfile

sys.path.insert(0, os.path.dirname(__file__))
from crop import WIDTH, hashed, run  # noqa: E402

HERE = os.path.dirname(os.path.abspath(__file__))
HOLD = 1.4
FADE = 0.35
LAST = 3.0


def main():
    stills = sorted(glob.glob(os.path.join(HERE, 'frames-bingo', 's*.png')))
    work = tempfile.mkdtemp()

    inputs, chain = [], []
    for i, still in enumerate(stills):
        length = (LAST if i == len(stills) - 1 else HOLD) + FADE
        inputs += ['-loop', '1', '-t', f'{length}', '-framerate', '30', '-i', still]
        chain.append(f'[{i}:v]scale={WIDTH}:-2:flags=lanczos,setsar=1,format=yuv420p[s{i}]')

    previous, offset = 's0', 0.0
    for i in range(1, len(stills)):
        offset += HOLD
        chain.append(f'[{previous}][s{i}]xfade=transition=fade:duration={FADE}:offset={offset:.2f}[x{i}]')
        previous = f'x{i}'

    graph = ';'.join(chain)
    source = [*inputs, '-filter_complex', graph, '-map', f'[{previous}]', '-an']
    webm, mp4, poster = (os.path.join(work, f'bingo.{e}') for e in ('webm', 'mp4', 'webp'))

    run(*source, '-c:v', 'libvpx-vp9', '-crf', '34', '-b:v', '0', '-row-mt', '1', webm)
    run(*source, '-c:v', 'libx264', '-crf', '24', '-preset', 'slow', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', mp4)
    run('-i', webm, '-frames:v', '1', '-c:v', 'libwebp', '-quality', '80', poster)

    print('bingo', hashed(webm, 'preview-bingo', 'webm'), hashed(mp4, 'preview-bingo', 'mp4'), hashed(poster, 'preview-bingo-poster', 'webp'))
    shutil.rmtree(work)


if __name__ == '__main__':
    sys.exit(main())
