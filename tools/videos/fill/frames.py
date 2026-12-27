import bisect, json, os
from PIL import Image
FAST = 5
HERE = os.path.dirname(os.path.abspath(__file__))


def clip(what):
    d = json.load(open(os.path.join(HERE, f'frames-{what}.json')))
    times = [(m['t'] - d['t0']) / d['K'] for m in d['meta']]
    b, pad = d['box'], 14
    phone = what.endswith('-phone')
    crop = [round(v * d['ZOOM']) for v in (b['x'] - pad, b['y'] - pad, b['x'] + b['width'] + pad, b['y'] + b['height'] + pad)]

    # Filling the rest plays FAST times faster.
    start, stop = d['marks']['fast'], d['marks']['fastEnd']
    saved = (stop - start) * (1 - 1 / FAST)

    def at(t):
        if t > start:
            t = min(start + (t - start) * FAST, stop) if t < stop - saved else t + saved
        i = max(0, bisect.bisect_right(times, t) - 1)
        im = Image.open(os.path.join(HERE, f'frames-{what}', d['meta'][i]['file'])).convert('RGB')
        if phone:
            return im
        im = im.crop(crop)
        return im.resize((1200, round(im.height * 1200 / im.width)), Image.LANCZOS)

    return at, times[-1] - saved
