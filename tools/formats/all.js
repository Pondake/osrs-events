import { mkLib } from './lib.js';
import { geScene, board, axeEmblem } from './ge.js';
import bingo from './bingo.js';
import snakes from './snakes.js';
import battleship from './battleship.js';

export default async function (THREE, w, h) {
    const L = mkLib(THREE);
    const { box } = L;
    const { scene } = geScene(THREE, w, h, board({
        title: 'SKILL RACE', metric: 'XP GAINED', strap: 'Woodcutting, from the hiscores', emblem: axeEmblem,
        ticker: 'Oak Wren gained 18,240 xp in the last hour',
        rows: [['Oak Wren', 1.4, '+1.4M xp', '18K'], ['Mossy Pike', 1.1, '+1.1M xp', '9K'], ['Lumbro', 0.76, '+760K xp'], ['Sir Fletch', 0.43, '+430K xp']],
    }));
    const isPerson = (o) => o.isGroup && o.position.y === 0 && Math.hypot(o.position.x, o.position.z) > 3.6 && o.children.length > 6;
    scene.children.filter((o) => isPerson(o) && (o.position.z > 4.6 || o.position.z < 0 || Math.abs(o.position.x) < 4)).forEach((o) => scene.remove(o));

    // The screen hangs a little lower and smaller, so its title fits above the table.
    const screen = scene.children.find((o) => o.isGroup && Math.abs(o.position.y - 4.75) < 0.01);
    screen.scale.setScalar(0.86); screen.position.y = 4.35;

    const T = new THREE.Group();
    const woods = ['#7a5230', '#6e4a2b', '#835a35', '#734d2d'];
    for (let i = 0; i < 7; i++) T.add(box(7.6, 0.2, 0.58, woods[i % 4], 0, -0.1, -1.8 + i * 0.6));
    T.add(box(7.82, 0.26, 0.12, '#4a3020', 0, -0.12, 2.15), box(7.82, 0.26, 0.12, '#4a3020', 0, -0.12, -2.15), box(0.12, 0.26, 4.3, '#4a3020', -3.85, -0.12, 0), box(0.12, 0.26, 4.3, '#4a3020', 3.85, -0.12, 0));
    for (const x of [-3.5, 3.5]) for (const z of [-1.8, 1.8]) T.add(box(0.3, 1.05, 0.3, '#4a3020', x, -0.7, z));
    T.scale.setScalar(0.82); T.position.set(0, 1.0, 7.0); scene.add(T);

    const put = (objs, s, x, y, z, ry = 0, origin = [0, 0, 0]) => {
        const g = new THREE.Group(), inner = new THREE.Group();
        objs.forEach((o) => inner.add(o)); inner.position.set(...origin); g.add(inner);
        g.scale.setScalar(s); g.position.set(x, y, z); g.rotation.y = ry; T.add(g); return g;
    };

    const B = (await bingo(THREE, w, h)).scene.children.slice();
    put(B.slice(1, 3), 0.43, -2.62, 0, 0.8, 0.03, [1.7, 0, -0.3]);
    put(B.slice(10, 13), 0.5, -2.55, 0, -1.15, 0.12, [-3.1, 0, 0]);

    // The board with its snake, ladder, tinted tiles and pawn; not the grass around it.
    const S = (await snakes(THREE, w, h)).scene.children.slice(1);
    put(S.filter((o) => Math.abs(o.position.x) < 3.4 && Math.abs(o.position.z) < 3.4 && o.position.y >= -0.2 && o.geometry?.type !== 'ConeGeometry' && !o.isLight), 0.47, 0, 0.15, 0.15, 0);

    // A tray of sea with the two fleets.
    const A = (await battleship(THREE, w, h)).scene.children;
    const ships = A.filter((o) => o.isGroup && o.children.length > 14 && o.position.z < 2 && o.position.y < 0.3);
    const tray = new THREE.Group();
    const tw = 2.3;
    const seaGeo = new THREE.PlaneGeometry(tw, tw, 14, 14), sp = seaGeo.attributes.position;
    for (let i = 0; i < sp.count; i++) sp.setZ(i, Math.sin(i * 2.7) * 0.015);
    const sea = new THREE.Mesh(seaGeo.toNonIndexed(), new THREE.MeshLambertMaterial({ color: '#2a8aa6', flatShading: true }));
    sea.geometry.computeVertexNormals(); sea.rotation.x = -Math.PI / 2; sea.position.y = 0.16; sea.receiveShadow = true; tray.add(sea);
    for (const s of [-1, 1]) tray.add(box(tw + 0.2, 0.28, 0.12, '#5a3a20', 0, 0.14, s * (tw / 2 + 0.05)), box(0.12, 0.28, tw + 0.2, '#5a3a20', s * (tw / 2 + 0.05), 0.14, 0));
    const line = new THREE.MeshBasicMaterial({ color: '#a8e0ee', transparent: true, opacity: 0.55 });
    for (let i = 1; i < 6; i++) {
        const o = -tw / 2 + i * tw / 6;
        const a = new THREE.Mesh(new THREE.BoxGeometry(tw, 0.01, 0.015), line); a.position.set(0, 0.19, o); tray.add(a);
        const b = new THREE.Mesh(new THREE.BoxGeometry(0.015, 0.01, tw), line); b.position.set(o, 0.19, 0); tray.add(b);
    }
    const sail = (s, x, z, ry, sc) => { s.position.set(x, 0.2, z); s.rotation.y = ry; s.scale.setScalar(sc); tray.add(s); };
    sail(ships[0], 0.2, -0.62, 0.12, 0.42); sail(ships[1], -0.3, 0.5, -0.3, 0.42);
    for (const [x, z, k] of [[-0.2, 0.5, 1], [-0.5, 0.42, 0.75]]) [['#ff7a1a', 0.13, 0.42], ['#ffb02e', 0.09, 0.32], ['#fff1a8', 0.045, 0.18]].forEach(([c, r, hg]) => {
        const f = new THREE.Mesh(new THREE.ConeGeometry(r * k, hg * k, 5), new THREE.MeshBasicMaterial({ color: c })); f.position.set(x, 0.35 + hg * k / 2, z + 0.01); tray.add(f);
    });
    for (const [x, z] of [[0.75, 0.75], [-0.8, -0.2]]) { const r = L.mesh(new THREE.TorusGeometry(0.13, 0.025, 4, 12), '#e8f6f8'); r.rotation.x = Math.PI / 2; r.position.set(x, 0.2, z); tray.add(r); }
    tray.scale.setScalar(0.8); tray.position.set(2.64, 0, 0.3); tray.rotation.y = -0.05; T.add(tray);

    // Players on the far side of the table, looking at the games.
    const players = [
        [-0.95, 'cheer', { shirt: '#2f5d8a', legs: '#2a2a3a', hat: 'party', hatColor: '#c9302c', hair: '#5a3a1a' }],
        [0.4, 'down', { gear: { robe: '#262a3a', trim: '#8a8fa8' }, hat: 'wizard', hatColor: '#4a3a7a', hair: '#bbb' }],
        [1.75, 'cheer', { shirt: '#3a6a3a', legs: '#2a4a2a', hat: 'party', hatColor: '#e8d84a', skin: '#8a5a3a', hair: '#111' }],
        [3.0, 'down', { shirt: '#8a2f2f', legs: '#3a3f48', hat: 'helm', hatColor: '#9aa0a8' }],
    ];
    for (const [x, arms, o] of players) {
        const p = L.person({ ...o, arms, scale: 1.2 }); p.position.set(x, 0, 4.7); p.rotation.y = -x * 0.08; scene.add(p);
    }
    const lamp = new THREE.PointLight('#ffdca0', 26, 9, 1.5); lamp.position.set(0.5, 4.2, 9.2); scene.add(lamp);

    const camera = new THREE.PerspectiveCamera(34, w / h, 0.1, 100);
    // Straight on, so the table, the booth and the screen share one vanishing point.
    camera.position.set(0, 5.0, 15.6);
    camera.lookAt(0, 2.3, 5.2);
    return { scene, camera };
}
