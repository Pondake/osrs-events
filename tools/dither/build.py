"""Renders the dithered light pools behind the landing pages.

One output pixel is one 4px block on screen (CSS scales them with
image-rendering: pixelated), lined up with the 4px grid of .landing-chrome.
Run from the repo root: python3 tools/dither/build.py
"""
import numpy as np
from PIL import Image

OUT = 'public/images/dither'

BAYER = np.array([
    [0, 32, 8, 40, 2, 34, 10, 42], [48, 16, 56, 24, 50, 18, 58, 26],
    [12, 44, 4, 36, 14, 46, 6, 38], [60, 28, 52, 20, 62, 30, 54, 22],
    [3, 35, 11, 43, 1, 33, 9, 41], [51, 19, 59, 27, 49, 17, 57, 25],
    [15, 47, 7, 39, 13, 45, 5, 37], [63, 31, 55, 23, 61, 29, 53, 21],
]) / 64 + 1 / 128


def pool(w, h, cx, cy, rx, ry, peak):
    y, x = np.mgrid[0:h, 0:w]
    d = np.sqrt(((x - cx) / rx) ** 2 + ((y - cy) / ry) ** 2)
    return np.clip(1 - d, 0, 1) ** 1.8 * peak


def render(name, field, rgb, alpha):
    h, w = field.shape
    threshold = np.tile(BAYER, (h // 8 + 1, w // 8 + 1))[:h, :w]
    on = field > threshold
    img = np.zeros((h, w, 4), dtype=np.uint8)
    img[on] = (*rgb, round(alpha * 255))
    Image.fromarray(img, 'RGBA').save(f'{OUT}/{name}.png')


TORCH = (224, 118, 47)
GOLD = (212, 163, 62)
VIOLET = (139, 92, 246)

left = pool(300, 190, 60, -25, 250, 190, 0.4)
right = pool(260, 170, 210, 10, 210, 160, 0.32)
band = pool(300, 120, 150, 60, 150, 58, 0.4)

for theme, scale in (('dark', 1), ('light', 0.5)):
    render(f'torch-left-{theme}', left, TORCH, 0.11 * scale)
    render(f'torch-right-{theme}', right, GOLD, 0.1 * scale)
    render(f'violet-{theme}', band, VIOLET, 0.14 * scale)
