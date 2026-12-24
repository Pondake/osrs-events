import { mkLib } from './lib.js';

export function snakeMesh(THREE, points, { radius = 0.22, seg = 120, sides = 7, top = '#4a8a30', dark = '#1f3d16', belly = '#d9c27a' } = {}) {
    const curve = new THREE.CatmullRomCurve3(points.map((p) => new THREE.Vector3(...p)), false, 'catmullrom', 0.4);
    const frames = curve.computeFrenetFrames(seg, false);
    const pos = [], col = [], idx = [];
    const cTop = new THREE.Color(top), cDark = new THREE.Color(dark), cBelly = new THREE.Color(belly);
    for (let i = 0; i <= seg; i++) {
        const t = i / seg;
        const p = curve.getPointAt(t);
        // Thick in the middle, a point at the tail (t=0), a neck before the head (t=1).
        const r = radius * Math.min(1, Math.pow(t / 0.35, 0.7)) * (t > 0.93 ? 0.85 : 1);
        const N = frames.normals[i], B = frames.binormals[i];
        for (let j = 0; j < sides; j++) {
            const a = (j / sides) * Math.PI * 2;
            const v = new THREE.Vector3().addScaledVector(N, Math.cos(a) * r).addScaledVector(B, Math.sin(a) * r).add(p);
            pos.push(v.x, v.y, v.z);
            const up = Math.cos(a) * N.y + Math.sin(a) * B.y; // >0 faces up
            const band = i % 6 < 2 || (i % 6 === 3 && Math.abs(Math.sin(a)) > 0.6);
            const c = up < -0.35 ? cBelly : band ? cDark : cTop;
            col.push(c.r, c.g, c.b);
        }
    }
    for (let i = 0; i < seg; i++) for (let j = 0; j < sides; j++) {
        const a = i * sides + j, b = i * sides + ((j + 1) % sides), c = (i + 1) * sides + j, d = (i + 1) * sides + ((j + 1) % sides);
        idx.push(a, c, b, b, c, d);
    }
    const g = new THREE.BufferGeometry();
    g.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
    g.setAttribute('color', new THREE.Float32BufferAttribute(col, 3));
    g.setIndex(idx); g.computeVertexNormals();
    const m = new THREE.Mesh(g.toNonIndexed(), new THREE.MeshLambertMaterial({ vertexColors: true, flatShading: true, side: THREE.DoubleSide }));
    m.geometry.computeVertexNormals();
    m.castShadow = m.receiveShadow = true;

    const grp = new THREE.Group(); grp.add(m);
    // Head: a wedge, pointing along the curve's end.
    const end = curve.getPointAt(1), dir = curve.getTangentAt(1);
    const head = new THREE.Group();
    const skull = new THREE.Mesh(new THREE.IcosahedronGeometry(radius * 1.35, 0), new THREE.MeshLambertMaterial({ color: top, flatShading: true }));
    skull.scale.set(1.0, 0.62, 1.45); skull.castShadow = true; head.add(skull);
    const jaw = new THREE.Mesh(new THREE.BoxGeometry(radius * 1.6, radius * 0.4, radius * 2.2), new THREE.MeshLambertMaterial({ color: belly, flatShading: true }));
    jaw.position.set(0, -radius * 0.45, radius * 0.25); head.add(jaw);
    for (const s of [-1, 1]) {
        const eye = new THREE.Mesh(new THREE.IcosahedronGeometry(radius * 0.28, 0), new THREE.MeshBasicMaterial({ color: '#f5d33a' }));
        eye.position.set(s * radius * 0.78, radius * 0.38, radius * 0.6); head.add(eye);
        const pupil = new THREE.Mesh(new THREE.BoxGeometry(radius * 0.06, radius * 0.3, radius * 0.1), new THREE.MeshBasicMaterial({ color: '#111' }));
        pupil.position.set(s * radius * 0.98, radius * 0.38, radius * 0.66); head.add(pupil);
    }
    const tongue = new THREE.Mesh(new THREE.BoxGeometry(radius * 0.12, radius * 0.06, radius * 1.4), new THREE.MeshBasicMaterial({ color: '#c3262b' }));
    tongue.position.set(0, -radius * 0.35, radius * 2.4); head.add(tongue);
    for (const s of [-1, 1]) {
        const f = new THREE.Mesh(new THREE.BoxGeometry(radius * 0.1, radius * 0.06, radius * 0.5), tongue.material);
        f.position.set(s * radius * 0.12, -radius * 0.35, radius * 3.2); f.rotation.y = s * 0.5; head.add(f);
    }
    head.position.copy(end).addScaledVector(dir, radius * 0.6);
    head.lookAt(end.clone().add(dir));
    grp.add(head);
    return grp;
}

export function ladderMesh(L, length, width = 0.7, rungs = 7) {
    const g = L.group();
    const wood = '#8a5a2b', light = '#a8743a';
    g.add(L.box(0.1, length, 0.1, wood, -width / 2, length / 2, 0), L.box(0.1, length, 0.1, wood, width / 2, length / 2, 0));
    for (let i = 0; i < rungs; i++) g.add(L.box(width, 0.07, 0.08, light, 0, (i + 0.6) * (length / rungs), 0));
    return g;
}

export default async function (THREE, w, h) {
    const L = mkLib(THREE);
    const { box, cyl, sphere } = L;
    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#151a12');
    scene.fog = new THREE.Fog('#151a12', 14, 26);

    // Ground: grass tufts and dirt around the board.
    const ground = new THREE.Mesh(new THREE.PlaneGeometry(40, 40, 30, 30), L.mat('#3b5a26'));
    const gp = ground.geometry.attributes.position;
    for (let i = 0; i < gp.count; i++) gp.setZ(i, (Math.sin(i * 12.9898) * 43758.5453 % 1) * 0.12);
    ground.geometry.computeVertexNormals();
    ground.rotation.x = -Math.PI / 2; ground.position.y = -0.35; ground.receiveShadow = true; scene.add(ground);

    // Board, 7x7, numbered as a tile race.
    const n = 7, size = 6;
    const tex = L.canvasTexture(1024, 1024, (g, W) => {
        const s = W / n;
        for (let r = 0; r < n; r++) for (let c = 0; c < n; c++) {
            const row = n - 1 - r;
            const pos = row * n + (row % 2 ? n - 1 - c : c);
            g.fillStyle = (r + c) % 2 ? '#d6c28c' : '#9c8a5c';
            g.fillRect(c * s, r * s, s, s);
            g.strokeStyle = '#6b5530'; g.lineWidth = 6; g.strokeRect(c * s + 3, r * s + 3, s - 6, s - 6);
            g.fillStyle = '#3a2a16'; g.font = 'bold 44px "Cinzel Variable"'; g.textAlign = 'left'; g.textBaseline = 'top';
            g.fillText(String(pos + 1), c * s + 14, r * s + 10);
        }
    });
    const top = new THREE.MeshLambertMaterial({ map: tex });
    const side = L.mat('#5a3a20');
    const board = new THREE.Mesh(new THREE.BoxGeometry(size, 0.3, size), [side, side, top, side, side, side]);
    board.castShadow = board.receiveShadow = true; scene.add(board);
    scene.add(box(size + 0.4, 0.24, size + 0.4, '#3e2716', 0, -0.2, 0));

    const cellC = (pos) => {
        const row = Math.floor(pos / n), c0 = pos % n, c = row % 2 ? n - 1 - c0 : c0;
        const s = size / n;
        return [(c - (n - 1) / 2) * s, 0.15, ((n - 1) / 2 - row) * s];
    };

    // Snake: head on tile 41, tail on tile 16, an S across the left half.
    const a = cellC(40), b = cellC(15);
    const pts = [
        [b[0] + 0.1, 0.3, b[2] + 0.2],
        [b[0] + 0.9, 0.34, b[2] - 0.4],
        [b[0] + 1.6, 0.36, b[2] - 1.2],
        [b[0] + 0.9, 0.36, b[2] - 2.0],
        [a[0] + 0.3, 0.4, a[2] + 0.15],
        [a[0] + 0.5, 1.0, a[2] + 0.1],
        [a[0] + 0.45, 1.65, a[2] + 0.45],
        [a[0] + 0.7, 1.85, a[2] + 1.25],
    ];
    scene.add(snakeMesh(THREE, pts, { radius: 0.3 }));

    // Ladder: tile 8 up to tile 35, along the right edge.
    const l0 = cellC(7), l1 = cellC(34);
    const len = Math.abs(l1[2] - l0[2]);
    const ladder = ladderMesh(L, len + 0.5, 0.6, 8);
    ladder.position.set(l0[0], 0.24, l0[2] + 0.25);
    ladder.rotation.x = -Math.PI / 2 + 0.08;
    scene.add(ladder);
    // Tiles the two connect get a tint, like on the site.
    for (const [p, c] of [[40, '#c0392b'], [15, '#c0392b'], [7, '#2e9b4a'], [34, '#2e9b4a']]) {
        const q = cellC(p);
        const t = new THREE.Mesh(new THREE.PlaneGeometry(size / n * 0.92, size / n * 0.92), new THREE.MeshBasicMaterial({ color: c, transparent: true, opacity: 0.28 }));
        t.rotation.x = -Math.PI / 2; t.position.set(q[0], 0.152, q[2]); scene.add(t);
    }

    // A d6 mid-roll and a pawn.
    const die = new THREE.Group();
    const faceTex = (pips) => L.canvasTexture(128, 128, (g, W) => {
        g.fillStyle = '#efe6d2'; g.fillRect(0, 0, W, W); g.fillStyle = '#7a1414';
        const P = { 1: [[2, 2]], 2: [[1, 1], [3, 3]], 3: [[1, 1], [2, 2], [3, 3]], 4: [[1, 1], [1, 3], [3, 1], [3, 3]], 5: [[1, 1], [1, 3], [2, 2], [3, 1], [3, 3]], 6: [[1, 1], [1, 2], [1, 3], [3, 1], [3, 2], [3, 3]] }[pips];
        P.forEach(([x, y]) => { g.beginPath(); g.arc(x * W / 4, y * W / 4, 13, 0, 7); g.fill(); });
    });
    const dm = [1, 6, 5, 2, 3, 4].map((p) => new THREE.MeshLambertMaterial({ map: faceTex(p) }));
    const cube = new THREE.Mesh(new THREE.BoxGeometry(0.62, 0.62, 0.62), dm); cube.castShadow = true; die.add(cube);
    die.position.set(4.2, 0.0, 2.4); die.rotation.set(0.62, 0.78, 0.0); scene.add(die);
    // Pawn: gold, on tile 18.
    const pw = cellC(19);
    const pawn = L.group(cyl(0.22, 0.28, 0.12, 8, '#d9a92e', 0, 0.06, 0), cyl(0.1, 0.2, 0.42, 8, '#d9a92e', 0, 0.33, 0), sphere(0.16, '#e7b93a', 0, 0.63, 0, 8, 6));
    pawn.position.set(pw[0], 0.15, pw[2]); scene.add(pawn);

    // Rocks and trees around the board.
    const tree = (x, z, sc) => {
        const t = L.group(cyl(0.12, 0.18, 1.2, 5, '#5a3d22', 0, 0.6, 0));
        t.add(L.sphere(0.8, '#2f5d24', 0, 1.6, 0));
        t.add(L.sphere(0.6, '#3a6e2a', 0.3, 2.1, 0.1));
        t.position.set(x, -0.35, z); t.scale.setScalar(sc); scene.add(t);
    };
    tree(-2.6, -7.2, 1.3); tree(6.4, -4.2, 1.5); tree(-7.5, 1.5, 1.1);
    for (const [x, z, r] of [[-4.6, 2.6, 0.45], [5.6, -0.8, 0.6], [-4.2, -4.4, 0.5]]) {
        const rk = new THREE.Mesh(new THREE.DodecahedronGeometry(r, 0), L.mat('#6b6860')); rk.position.set(x, -0.2, z); rk.scale.y = 0.6; rk.castShadow = true; scene.add(rk);
    }
    // Grass tufts.
    for (let i = 0; i < 60; i++) {
        const ang = i * 2.39, rr = 4.4 + (i * 7 % 13) * 0.4;
        const t = new THREE.Mesh(new THREE.ConeGeometry(0.08, 0.35, 3), L.mat(i % 3 ? '#4d7a2e' : '#5f8f34'));
        t.position.set(Math.cos(ang) * rr, -0.2, Math.sin(ang) * rr); t.rotation.z = Math.sin(i) * 0.3; scene.add(t);
    }

    L.lights(scene, { key: [5, 12, 6], size: 8 });
    const camera = new THREE.PerspectiveCamera(30, w / h, 0.1, 100);
    camera.position.set(5.2, 3.4, 4.9);
    camera.lookAt(-0.7, 0.6, -0.9);
    return { scene, camera };
}
