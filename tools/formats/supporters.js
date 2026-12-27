import { mkLib } from './lib.js';

// The camp on /supporters: a clearing around a fire, and the people who stand in it.
// The page places the people itself, so every part is drawn from the same angle.
const TILT = 0.42;
// Far off, so that the front row of a large camp is hardly larger than the back row.
const FAR = 400;

const pair = (x, z) => [[-x, z], [x, z]];
// Rows stand half a step apart, so that a name fits between the two people in front of it.
const RING = [...pair(2.7, 0), ...pair(5.4, 0), ...pair(1.35, 3), ...pair(4.05, 3), ...pair(4.05, -3), ...pair(1.35, -3), ...pair(6.75, 3), ...pair(6.75, -3)];
const PATH = (rows) => rows.flatMap(([z, x]) => (x ? pair(x, z) : [[0, z]]));

// Things stand clear of the places, also of the picture of whoever stands behind them: people are drawn over the camp.
/** By shape, smallest first. The page takes the first one with a place for everybody. */
export const LAYOUTS = {
    'wide-6': {
        w: 1440, h: 640, rx: 8.6, rz: 4.3, view: 17.8, at: 0.95, dist: 21.4,
        slots: [...pair(2.25, 0.4), ...pair(4.65, -0.6), ...pair(6.75, 0.5)],
        tent: [-5.6, -2.5], pines: [[-7.4, -1.3, 1], [-3.9, -3.4, 1.25], [-1.7, -3.8, 1.05], [1.4, -3.9, 1.3], [3.6, -3.5, 1.05], [5.6, -2.9, 1.35], [7.4, -1.5, 0.95]],
        logs: [3.95, 3.15], stump: [-4.2, 3.2], rocks: [[0.2, 3.6], [6.8, 2.1], [-7.1, 2.0]], benches: [[-1.1, 2.4, 0.35], [1.6, 2.5, -0.3]],
    },
    'wide-16': {
        w: 1440, rx: 8.7, rz: 6, view: 18.2, bend: 2.6,
        slots: RING,
        tent: [-5.3, -4.6], pines: [-7.3, -3.2, -1.2, 1.1, 3.1, 5.2, 7.2],
        logs: [0, 5.1], stump: [-2.7, 5], rocks: [[8.0, 0.2], [-8.1, 0.3], [2.6, 5.1]], benches: [],
    },
    'wide-26': {
        w: 1440, rx: 8.8, rz: 9, view: 18.4, bend: 2.8,
        slots: [...RING, [0, 6], ...pair(2.7, 6), ...pair(5.4, 6), [0, -5.9], ...pair(2.7, -5.9), ...pair(5.4, -5.9)],
        tent: [-4.05, -7.5], pines: [-7.7, -6.1, -2.1, 0.3, 2.4, 4.6, 6.9],
        logs: [1.35, 7.9], stump: [-1.35, 7.9], rocks: [[8.2, 0.2], [-8.3, 0.3], [4.05, 7.9]], benches: [],
    },
    'tall-4': {
        w: 760, h: 660, rx: 4.5, rz: 4.7, view: 9.5, at: 1.2, dist: 23.4,
        slots: [...pair(1.95, -0.2), ...pair(2.35, 2.8)],
        tent: [-2.2, -3.0], pines: [[-3.7, -1.9, 1], [-0.4, -4.2, 1.2], [1.4, -3.9, 1.35], [3.0, -3.0, 1.1], [3.9, -1.5, 0.85]],
        logs: [0.2, 3.5], stump: null, rocks: [[-3.9, 1.1], [4.0, 1.0]], benches: [],
    },
    'tall-10': {
        w: 760, rx: 4.5, rz: 10.8, cz: 3.2, view: 9.5, bend: 3.4,
        slots: PATH([[0, 2.3], [3.2, 2.3], [6.1, 0], [-5, 2.3], [9, 2.4], [11.9, 0]]),
        tent: [0, -6.3], pines: [-3.4, -1.9, 1.9, 3.5],
        logs: [2.3, 12.4], stump: null, rocks: [[-4.0, 2.4], [4.0, 7]], benches: [],
    },
    'tall-19': {
        w: 760, rx: 4.5, rz: 19.6, cz: 12, view: 9.5, bend: 4,
        slots: PATH([[0, 2.3], [3.2, 2.3], [6.1, 0], [-5, 2.3], [9, 2.4], [11.9, 0], [14.8, 2.4], [17.7, 0], [20.6, 2.4], [23.5, 0], [26.4, 2.4], [29.3, 0]]),
        tent: [0, -6.3], pines: [-3.4, -1.9, 1.9, 3.5],
        logs: [2.3, 29.8], stump: null, rocks: [[-4.0, 2.4], [4.0, 7], [-4.0, 16.4]], benches: [],
    },
};

const SKINS = ['#c99a6e', '#8a5a3a', '#e0b48a', '#6b4429', '#d6a77a'];

const PEOPLE = [
    { gear: { robe: '#a8201c', trim: '#e0b030', weapon: 'staff', orb: '#ffd34a', shaft: '#c9a23a' }, hat: 'party', hatColor: '#e8d84a', hair: '#2a1a10' },
    { gear: { cape: 'fire', weapon: 'sword' }, shirt: '#4a4f58', legs: '#3a3f48', hat: 'helm', hatColor: '#9aa0a8' },
    { gear: { cape: '#2a6a3a', trim: '#c9a23a', pet: '#5a3a2a' }, shirt: '#3a7a3a', legs: '#4a3a24', hair: '#8a3a1a' },
    { gear: { robe: '#2c3a78', trim: '#c8cfe8', weapon: 'staff', orb: '#4ad0e8' }, hat: 'wizard', hatColor: '#2c3a78', hair: '#bbb' },
    { gear: { cape: '#2f5d8a', trim: '#e8d84a' }, shirt: '#2f6d9a', legs: '#2a2a3a', hat: 'party', hatColor: '#2a62d9', arms: 'cheer', hair: '#d9c38a' },
    { gear: { cape: '#8a2f2f', trim: '#f0f0f0', weapon: 'spear' }, shirt: '#c8c8c0', legs: '#a8a8a0', hat: 'helm', hatColor: '#c8c8c0' },
    { gear: { robe: '#6a1a5a', trim: '#e8d84a' }, hat: 'party', hatColor: '#d0322c', arms: 'cheer', hair: '#111' },
    { gear: { cape: '#6a4a2a' }, shirt: '#b0a080', legs: '#5a3a2a', hat: 'tricorne', hair: '#5a3a1a' },
    { gear: { robe: '#e8e4da', trim: '#2a9a5a', weapon: 'staff', orb: '#5ae08a' }, hair: '#8a3a1a' },
    { gear: { cape: 'fire' }, shirt: '#6b4f8a', legs: '#4a3a6a', arms: 'cheer', hair: '#111' },
    { gear: { robe: '#1f1d20', trim: '#a8201c', weapon: 'staff', orb: '#d0322c', shaft: '#2a2226' }, hat: 'wizard', hatColor: '#1f1d20' },
    { gear: { cape: '#c9a23a', weapon: 'sword' }, shirt: '#2f5a8a', legs: '#2a3a5a', hat: 'helm', hatColor: '#3a6aa0' },
    { gear: { cape: '#e8e4da', trim: '#d0322c', pet: '#d8a24a' }, shirt: '#a83a2a', legs: '#4a3a2c', hat: 'party', hatColor: '#f0f0f0' },
    { gear: { robe: '#2a7a78', trim: '#e8d84a' }, hat: 'party', hatColor: '#8a3ac0', arms: 'cheer', hair: '#d9c38a' },
    { gear: { cape: '#3a2a4a', weapon: 'spear' }, shirt: '#2f6a3a', legs: '#24482a', hat: 'helm', hatColor: '#3a8a4a' },
    { gear: { pet: '#8a8a90' }, shirt: '#c88a3a', legs: '#3a3a44', hat: 'tricorne' },
];
const CLANS = [
    { color: '#8a2430', trim: '#e8c04a' },
    { color: '#24507a', trim: '#e8e4da' },
    { color: '#2f6a3a', trim: '#e8d84a' },
    { color: '#5a2f7a', trim: '#e0b8e8' },
    { color: '#2e2e33', trim: '#d0322c' },
    { color: '#c06a1e', trim: '#2a2320' },
    { color: '#1f7a78', trim: '#f0e6c8' },
    { color: '#d8d2c2', trim: '#24507a' },
];
export const COUNTS = { person: PEOPLE.length, clan: CLANS.length };

// The fire at `flame`, or null for the same scene with the fire's light left out.
function light(THREE, L, scene, flame, size = 11, z = 0, strength = 42) {
    L.lights(scene, { key: [-5, 11, 8 + z], target: [0, 0, z], size, intensity: 1.7 });
    if (!flame) return;
    const glow = new THREE.PointLight('#ff9238', strength, 13, 1.35);
    glow.position.set(...flame);
    glow.castShadow = true; glow.shadow.mapSize.set(1024, 1024); glow.shadow.bias = -0.004; glow.shadow.normalBias = 0.05; glow.shadow.camera.near = 0.2;
    scene.add(glow);
}

function lookFrom(THREE, { w, h, view, at, dist = FAR }) {
    const camera = new THREE.PerspectiveCamera((Math.atan((view * h) / w / 2 / dist) * 360) / Math.PI, w / h, dist / 10, dist * 2);
    camera.position.set(0, at + Math.sin(TILT) * dist, Math.cos(TILT) * dist);
    camera.lookAt(0, at, 0);
    camera.updateMatrixWorld();
    return camera;
}

// Width and height of the picture and the height it looks at. A large camp is framed from its treetops to its front edge.
export function frame({ w, h, at, view, rz, cz = 0 }) {
    if (h) return { w, h, at };
    const up = (y, z) => y * Math.cos(TILT) - z * Math.sin(TILT);
    const top = up(4.2, cz - rz), bottom = up(-1.3, cz + rz);
    return { w, h: Math.round((w * (top - bottom)) / view / 2) * 2, at: (top + bottom) / 2 / Math.cos(TILT) };
}

/** `flame` is where the light of the fire is: it wanders, and the shadows with it. */
export function camp(THREE, layout, flame = null) {
    const L = mkLib(THREE);
    const { box, cyl, mesh } = L;
    const c = { cz: 0, bend: 2, ...LAYOUTS[layout], ...frame(LAYOUTS[layout]) };
    const scene = new THREE.Scene();
    let seed = 11;
    const rand = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);

    // The island: a ragged slab of grass on earth.
    const N = 44, rim = Array.from({ length: N }, () => 0.94 + rand() * 0.1);
    const round = (v) => Math.sign(v) * Math.abs(v) ** (2 / c.bend);
    const ring = (y, s) => rim.map((r, i) => { const a = (i / N) * Math.PI * 2; return [round(Math.cos(a)) * c.rx * r * s, y, c.cz + round(Math.sin(a)) * c.rz * r * s]; });
    // Trodden earth around the fire.
    const worn = (rx, rz) => rim.map((r, i) => { const a = (i / N) * Math.PI * 2; return [Math.cos(a) * rx * r, 0, Math.sin(a) * rz * r]; });
    const slab = (rings, colors) => {
        const pos = [], col = [];
        const put = (p, k) => { pos.push(...p); col.push(...new THREE.Color(k).toArray()); };
        rings.slice(1).forEach((low, r) => low.forEach((_, i) => {
            const j = (i + 1) % N, up = rings[r], k = colors[r][i % colors[r].length];
            for (const p of [up[i], up[j], low[i], up[j], low[j], low[i]]) put(p, k);
        }));
        const geo = new THREE.BufferGeometry();
        geo.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
        geo.setAttribute('color', new THREE.Float32BufferAttribute(col, 3));
        geo.computeVertexNormals();
        const m = new THREE.Mesh(geo, new THREE.MeshLambertMaterial({ vertexColors: true, side: THREE.DoubleSide }));
        m.receiveShadow = true;
        return m;
    };
    const centre = rim.map(() => [0, 0.001, 0]);
    const grass = ['#5f8238', '#5b7d36', '#62863a'];
    scene.add(slab([centre, worn(c.rx * 0.3, 1.35), worn(c.rx * 0.6, 2.6), ring(0, 1), ring(-0.22, 1.01), ring(-0.7, 0.93), ring(-1.15, 0.78)],
        [['#8a6a42', '#84643e'], ['#6f7a3c', '#6a7539', '#747f40'], grass, ['#5d8237', '#577b33'], ['#b98553', '#ad7b4c', '#c28e5b'], ['#96683e', '#8b5f38']]));

    // Tufts and flowers.
    for (let k = 0; k < 8 * c.rz + 36; k++) {
        const a = rand() * Math.PI * 2, r = 0.42 + rand() * 0.5;
        const x = round(Math.cos(a)) * c.rx * r, z = c.cz + round(Math.sin(a)) * c.rz * r;
        if (Math.hypot(x, z) < 2.2) continue;
        if (k % 6 === 0) scene.add(cyl(0.06, 0.06, 0.05, 5, ['#e8d84a', '#e8e4da', '#d0605a'][k % 3], x, 0.16, z), cyl(0.015, 0.015, 0.16, 3, '#47652b', x, 0.08, z));
        else for (const s of [-1, 0, 1]) { const t = cyl(0.002, 0.035, 0.18 + rand() * 0.12, 3, '#6f9440', x + s * 0.05, 0.1, z); t.rotation.z = -s * 0.35; scene.add(t); }
    }

    const facet = { flatShading: true };
    // Given only an x, a pine stands on the far edge.
    const pines = c.pines.map((p, i) => (Array.isArray(p) ? p : [p, c.cz - c.rz * 0.93 * (1 - Math.abs(p / c.rx) ** c.bend) ** (1 / c.bend), [1, 1.25, 1.05, 1.3, 1.1][i % 5]]));
    for (const [x, z, s] of pines) {
        const g = new THREE.Group();
        g.add(cyl(0.13, 0.19, 0.8, 6, '#5a3d24', 0, 0.4, 0));
        [[0.95, 1.2, 1.1, '#2f5a34'], [0.75, 1.05, 1.8, '#36653a'], [0.5, 0.95, 2.45, '#3f7242']].forEach(([r, hgt, y, k], i) => {
            const m = mesh(new THREE.ConeGeometry(r, hgt, 7), k, facet); m.position.y = y; m.rotation.y = i * 0.5; g.add(m);
        });
        g.position.set(x, 0, z); g.scale.setScalar(s); g.rotation.y = x; scene.add(g);
    }
    for (const [x, z] of c.rocks) {
        const m = mesh(new THREE.DodecahedronGeometry(0.34, 0), '#85837c', facet); m.position.set(x, 0.14, z); m.scale.y = 0.7; m.rotation.y = x; scene.add(m);
        const n = mesh(new THREE.DodecahedronGeometry(0.19, 0), '#75736d', facet); n.position.set(x + 0.36, 0.08, z + 0.14); scene.add(n);
    }

    // Tent with an open flap.
    const tent = new THREE.Group();
    const cloth = (pts, k) => {
        const geo = new THREE.BufferGeometry(); geo.setAttribute('position', new THREE.Float32BufferAttribute(pts.flat(), 3)); geo.computeVertexNormals();
        const m = mesh(geo, k, { side: THREE.DoubleSide, flatShading: true }); tent.add(m);
    };
    const A = [-1.05, 0, 0.95], B = [1.05, 0, 0.95], T = [0, 1.65, 0.95], A2 = [-1.05, 0, -0.95], B2 = [1.05, 0, -0.95], T2 = [0, 1.65, -0.95];
    cloth([A, T, T2, A, T2, A2], '#c9b48a'); cloth([B, T2, T, B, B2, T2], '#b8a277'); cloth([A2, T2, B2], '#a08b62');
    cloth([A, [-0.42, 0, 0.97], T], '#d4c096'); cloth([[0.42, 0, 0.97], B, T], '#d4c096');
    cloth([[-0.42, 0, 0.9], [0.42, 0, 0.9], T], '#2c2118');
    tent.add(cyl(0.04, 0.04, 1.8, 5, '#5a3d24', 0, 0.9, 0.98));
    tent.position.set(c.tent[0], 0, c.tent[1]); tent.rotation.y = 0.4; tent.scale.setScalar(1.15); scene.add(tent);

    // Firewood waiting its turn.
    const log = (len, r) => { const g = new THREE.Group(); const b = cyl(r, r, len, 8, '#6a4626'); const e = cyl(r * 0.82, r * 0.82, len + 0.02, 8, '#c9a46a'); g.add(b, e); g.rotation.z = Math.PI / 2; return g; };
    const pile = new THREE.Group();
    [[0, 0], [0.36, 0], [-0.36, 0], [0.18, 0.31], [-0.18, 0.31], [0, 0.62]].forEach(([z, y]) => { const l = log(1.3, 0.18); l.position.set(0, 0.18 + y, z); pile.add(l); });
    pile.position.set(c.logs[0], 0, c.logs[1]); pile.rotation.y = 1.0; scene.add(pile);
    for (const [x, z, r] of c.benches) { const b = new THREE.Group(); const l = log(1.7, 0.22); l.position.y = 0.2; b.add(l); b.position.set(x, 0, z); b.rotation.y = r; scene.add(b); }
    if (c.stump) {
        const s = new THREE.Group();
        s.add(cyl(0.34, 0.42, 0.45, 9, '#6a4626', 0, 0.22, 0), cyl(0.29, 0.29, 0.02, 9, '#c9a46a', 0, 0.46, 0));
        const axe = new THREE.Group(); axe.add(box(0.06, 0.95, 0.06, '#8a5f36', 0, 0.45, 0), box(0.34, 0.22, 0.05, '#b8bcc4', -0.12, 0, 0)); axe.position.set(0.02, 0.56, 0); axe.rotation.z = -0.5; s.add(axe);
        s.position.set(c.stump[0], 0, c.stump[1]); scene.add(s);
    }

    // Fire pit; the flames are a layer of their own.
    for (let i = 0; i < 11; i++) { const a = (i / 11) * Math.PI * 2; const m = mesh(new THREE.DodecahedronGeometry(0.2, 0), i % 2 ? '#7d7b75' : '#6d6b66', facet); m.position.set(Math.cos(a) * 0.86, 0.1, Math.sin(a) * 0.86); m.rotation.y = i; scene.add(m); }
    scene.add(cyl(0.72, 0.72, 0.04, 12, '#2a2220', 0, 0.03, 0));
    for (let i = 0; i < 5; i++) { const a = (i / 5) * Math.PI * 2; const l = L.rod([Math.cos(a) * 0.62, 0.08, Math.sin(a) * 0.62], [Math.cos(a) * 0.05, 0.62, Math.sin(a) * 0.05], 0.09, '#4a2c16', 6); scene.add(l); }

    // The sides of the island face down, away from the sun.
    const low = new THREE.DirectionalLight('#ffe0b8', 1.1); low.position.set(0, -4, 8); scene.add(low);
    light(THREE, L, scene, flame, Math.max(11, c.rz + 2), c.cz);
    const camera = lookFrom(THREE, c);

    // Where a pair of feet lands, and how large a unit is there, in fractions of the picture.
    const at = (x, y, z) => { const p = new THREE.Vector3(x, y, z).project(camera); return [(p.x + 1) / 2, (1 - p.y) / 2]; };
    const slots = c.slots.map(([x, z]) => { const [px, py] = at(x, 0, z); return { x: px, y: py, unit: at(x + 0.5, 0, z)[0] - at(x - 0.5, 0, z)[0], at: [x, z] }; });
    return { scene, camera, slots, fire: { from: at(-1, 0, 0)[0], to: at(1, 0, 0)[0], top: at(0, 2.5, 0)[1], bottom: at(0, 0, 0.75)[1] } };
}

/** The flames at a moment of their loop, t from 0 to 1. */
export function flames(THREE, layout, t) {
    const c = { ...LAYOUTS[layout], ...frame(LAYOUTS[layout]) };
    const scene = new THREE.Scene();
    const tongue = (r, h, color, x, z, phase, y = 0.12) => {
        const geo = new THREE.ConeGeometry(r, h, 6, 4); geo.translate(0, h / 2, 0);
        const p = geo.attributes.position;
        for (let i = 0; i < p.count; i++) {
            const k = p.getY(i) / h, a = (t + phase) * Math.PI * 2;
            const belly = 1 + Math.sin(Math.min(1, k * 1.6) * Math.PI) * 0.35;
            p.setX(i, p.getX(i) * belly + Math.sin(a - k * 3) * 0.16 * k * k);
            p.setZ(i, p.getZ(i) * belly);
        }
        const m = new THREE.Mesh(geo, new THREE.MeshBasicMaterial({ color }));
        m.position.set(x, y, z); m.scale.y = 1 + 0.16 * Math.sin((t + phase) * Math.PI * 2) + 0.07 * Math.sin((t * 2 + phase) * Math.PI * 2);
        scene.add(m);
    };
    tongue(0.46, 1.65, '#e8641a', 0, -0.1, 0);
    tongue(0.28, 1.1, '#e8641a', -0.34, 0.02, 0.35); tongue(0.28, 1.2, '#ee7420', 0.34, -0.02, 0.7);
    tongue(0.33, 1.2, '#f79a24', 0, 0.2, 0.2); tongue(0.18, 0.75, '#f79a24', -0.28, 0.3, 0.6); tongue(0.18, 0.8, '#f79a24', 0.3, 0.28, 0.95);
    tongue(0.2, 0.72, '#ffdc62', 0, 0.42, 0.45);
    for (let i = 0; i < 6; i++) {
        const k = (t + i / 6) % 1;
        const s = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.06, 0.06), new THREE.MeshBasicMaterial({ color: '#ffb84a' }));
        s.position.set(Math.sin(i * 2.4) * 0.4 + Math.sin(k * 5 + i) * 0.12, 0.9 + k * 1.5, 0); s.scale.setScalar(1 - k * 0.8); scene.add(s);
    }
    return { scene, camera: lookFrom(THREE, c) };
}

// A picture of one supporter: SPRITE units wide and high, feet at FEET from the bottom.
export const SPRITE = { person: [2.4, 2.9], clan: [3.4, 3.7] };
export const FEET = 0.42;

/** side: 1 stands left of the fire and looks right, -1 the other way round. */
export function supporter(THREE, kind, i, side, lit) {
    const L = mkLib(THREE);
    const { box, cyl } = L;
    const scene = new THREE.Scene();
    const [w, h] = SPRITE[kind];
    const put = (o, x, z, turn = 0.62) => { const p = L.person(o); p.position.set(x, 0, z); p.rotation.y = side * turn; scene.add(p); };
    if (kind === 'person') {
        const o = PEOPLE[i];
        put({ skin: SKINS[i % SKINS.length], ...o }, 0, 0);
    } else {
        const { color, trim } = CLANS[i];
        const kit = { shirt: color, legs: '#2e2a28', gear: { cape: color, trim } };
        put({ ...kit, skin: SKINS[i], hat: 'helm', hatColor: '#9aa0a8' }, -side * 0.62, -0.1);
        put({ ...kit, skin: SKINS[i + 1], hair: '#d9c38a', arms: 'cheer', gear: { cape: trim, trim: color } }, side * 0.62, -0.25);
        put({ ...kit, skin: SKINS[i + 2], hair: '#3b2614', hat: 'party', hatColor: trim }, side * 0.05, 0.45);
        const b = new THREE.Group();
        b.add(box(0.07, 3.0, 0.07, '#5a3d24', 0, 1.5, 0), box(1.0, 0.07, 0.07, '#5a3d24', 0, 2.88, 0.04), cyl(0.002, 0.08, 0.22, 4, trim, 0, 3.1, 0));
        const shape = new THREE.Shape([[-0.43, 0], [0.43, 0], [0.43, -1.05], [0, -1.35], [-0.43, -1.05]].map(([x, y]) => new THREE.Vector2(x, y)));
        const flag = L.mesh(new THREE.ShapeGeometry(shape), color, { side: THREE.DoubleSide }); flag.position.set(0, 2.86, 0.07); b.add(flag);
        const stripe = box(0.86, 0.09, 0.02, trim, 0, 2.62, 0.09);
        const gem = box(0.34, 0.34, 0.02, trim, 0, 2.17, 0.09); gem.rotation.z = Math.PI / 4;
        b.add(stripe, gem); b.position.set(0, 0, -0.55); b.rotation.y = side * 0.2; scene.add(b);
    }
    light(THREE, L, scene, lit ? [side * 2.3, 1.1, 1.1] : null, 11, 0, 15);

    // The same tilt as the camp, framed so that a unit is as wide here as it is there.
    const dist = 40, camera = new THREE.PerspectiveCamera((2 * Math.atan(h / 2 / dist) * 180) / Math.PI, w / h, 0.1, 200);
    const mid = h / 2 - FEET;
    camera.position.set(0, Math.sin(TILT) * dist + mid * Math.cos(TILT), Math.cos(TILT) * dist - mid * Math.sin(TILT));
    camera.lookAt(0, mid * Math.cos(TILT), -mid * Math.sin(TILT));
    return { scene, camera };
}
