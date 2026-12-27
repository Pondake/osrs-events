/**
 * The drawn look: flat light in steps, an uneven wash and an ink line around every part.
 *
 * Works on a canvas twice the final size, from three views of the same scene: the colours, which
 * part and which paint a pixel belongs to, and how far away it is.
 */
const canvas = (w, h) => Object.assign(document.createElement('canvas'), { width: w, height: h });
const ctx = (c) => c.getContext('2d', { willReadFrequently: true });
const clamp = (v) => Math.max(0, Math.min(255, v));
const GLOW = 255;

/** Smooth random hills between 0 and 1, `size` pixels wide. */
function hills(size, seed) {
    const at = (x, y) => { const v = Math.sin(x * 127.1 + y * 311.7 + seed * 74.7) * 43758.5453; return v - Math.floor(v); };
    const ease = (t) => t * t * (3 - 2 * t);
    return (x, y) => {
        const X = Math.floor(x / size), Y = Math.floor(y / size), a = ease(x / size - X), b = ease(y / size - Y);
        return (at(X, Y) * (1 - a) + at(X + 1, Y) * a) * (1 - b) + (at(X, Y + 1) * (1 - a) + at(X + 1, Y + 1) * a) * b;
    };
}

function views(THREE, renderer, scene, camera, steps, { from, detail }) {
    const { width: w, height: h } = renderer.domElement;
    const take = () => { renderer.render(scene, camera); const c = canvas(w, h); ctx(c).drawImage(renderer.domElement, 0, 0); return ctx(c).getImageData(0, 0, w, h); };
    const ramp = new THREE.DataTexture(new Uint8Array(steps), steps.length, 1, THREE.RedFormat);
    ramp.minFilter = ramp.magFilter = THREE.NearestFilter; ramp.needsUpdate = true;

    const parts = [], hidden = [], paints = new Map();
    scene.traverse((o) => {
        if (!o.isMesh) return;
        if (o.material.transparent || o.material.isShadowMaterial) return hidden.push(o);
        if (!paints.has(o.material)) paints.set(o.material, paints.size + 1);
        parts.push({ o, own: o.material, paint: paints.get(o.material), glow: o.material.isMeshBasicMaterial });
    });
    const toon = new Map();
    const each = (make) => parts.forEach((p, i) => { p.o.material = make(p, i); });
    each(({ own, glow }) => {
        if (glow || !own.isMeshLambertMaterial) return own;
        if (!toon.has(own)) toon.set(own, new THREE.MeshToonMaterial({ color: own.color, map: own.map, vertexColors: own.vertexColors, side: own.side, emissive: own.emissive, emissiveMap: own.emissiveMap, emissiveIntensity: own.emissiveIntensity, gradientMap: ramp }));
        return toon.get(own);
    });
    const color = take();

    const { background, fog } = scene;
    scene.background = null; scene.fog = null;
    hidden.forEach((o) => { o.visible = false; });
    const flat = (r, g, b) => new THREE.MeshBasicMaterial({ color: new THREE.Color().setRGB(r / 255, g / 255, b / 255, THREE.SRGBColorSpace), side: THREE.DoubleSide });
    each(({ glow, paint }, i) => flat(glow ? GLOW : (paint * 37) % 250, (i * 67) % 256, (i >> 2) % 256));
    const part = take();
    const far = new THREE.ShaderMaterial({
        side: THREE.DoubleSide,
        uniforms: { from: { value: from }, detail: { value: detail } },
        vertexShader: 'varying float d; void main() { vec4 p = modelViewMatrix * vec4(position, 1.0); d = -p.z; gl_Position = projectionMatrix * p; }',
        fragmentShader: 'varying float d; uniform float from; uniform float detail; void main() { float v = (d - from) * detail; gl_FragColor = vec4(floor(v) / 255.0, fract(v), 0.0, 1.0); }',
    });
    each(() => far);
    const depth = take();
    each(({ own }) => own);
    hidden.forEach((o) => { o.visible = true; });
    Object.assign(scene, { background, fog });
    return { w, h, color, part, depth };
}

const LINE = 6;
const RIM = 14;
const INK = 0.18;
const SATURATION = 1.12;

/**
 * `k` makes lines and wash coarser, for a picture that is shown small. Distances are read from
 * `from` on, up to 255 / `detail` units; `everywhere` draws the lines however far away a part is.
 */
export function drawn(THREE, renderer, scene, camera, k = 1, { from = 0, detail = 8, everywhere = false } = {}) {
    const { w, h, color, part, depth } = views(THREE, renderer, scene, camera, [135, 200, 255], { from, detail });
    const src = color.data, id = part.data, dep = depth.data;
    const img = new ImageData(new Uint8ClampedArray(src), w, h), d = img.data;
    const broad = hills(130 * k, 3), grain = hills(9 * k, 5), slow = hills(60, 9);

    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
        const i = (y * w + x) * 4;
        if (!id[i + 3]) continue;
        const l = d[i] * 0.3 + d[i + 1] * 0.59 + d[i + 2] * 0.11;
        const f = id[i] === GLOW ? 1 : 0.86 + broad(x, y) * 0.34 + (grain(x, y) - 0.5) * 0.09;
        for (let c = 0; c < 3; c++) d[i + c] = clamp((l + (d[i + c] - l) * SATURATION) * f + 10);
    }

    const reach = (x, y) => (Math.max(0, Math.min(h - 1, y)) * w + Math.max(0, Math.min(w - 1, x))) * 4;
    const far = (i) => (dep[i] + dep[i + 1] / 255) / detail;
    const lines = new Uint8ClampedArray(d);
    const ring = (t) => Array.from({ length: 12 }, (_, n) => [Math.round(Math.cos(n * Math.PI / 6) * t), Math.round(Math.sin(n * Math.PI / 6) * t)]);
    const rings = Array.from({ length: 80 }, (_, t) => ring(t / 2));
    const thick = (px, x, y) => rings[Math.max(2, Math.min(79, Math.round(px * k * (1 + slow(x + 500, y) - 0.5))))];

    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
        const i = (y * w + x) * 4, inside = id[i + 3] > 128;
        // Fire and light have no line of their own.
        if (inside && id[i] === GLOW) continue;
        let on = -1;
        if (inside) for (const [a, b] of thick(LINE / 2, x, y)) {
            const j = reach(x + a, y + b);
            if (id[j + 3] < 128) continue;
            if (id[i] === id[j] && id[i + 1] === id[j + 1] && id[i + 2] === id[j + 2]) continue;
            const step = Math.abs(far(i) - far(j));
            // Beads of one paint in a row are one body; only a step in depth parts them.
            if (id[i] === id[j] && step < 0.16) continue;
            if (Math.abs(src[i] - src[j]) + Math.abs(src[i + 1] - src[j + 1]) + Math.abs(src[i + 2] - src[j + 2]) < 24 && !everywhere && far(i) > 10) continue;
            on = i;
            break;
        }
        // The outer line lies around the object, so thin parts keep their colour.
        else for (const px of [RIM / 2, RIM / 4]) for (const [a, b] of thick(px, x, y)) {
            const j = reach(x + a, y + b);
            if (id[j + 3] > 128 && id[j] !== GLOW && (everywhere || far(j) < 12)) on = j;
        }
        if (on >= 0) lines.set([src[on] * INK, src[on + 1] * INK, src[on + 2] * INK, 255], i);
    }
    img.data.set(lines);
    const out = canvas(w, h);
    ctx(out).putImageData(img, 0, 0);
    return out;
}
