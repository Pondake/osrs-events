import { mkLib } from './lib.js';

export default async function (THREE, w, h) {
    const L = mkLib(THREE);
    const { box, cyl, sphere, rod, mesh, mat } = L;
    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#17110c');
    scene.fog = new THREE.Fog('#17110c', 14, 26);

    // Table: planks.
    const planks = new THREE.Group();
    const woods = ['#7a5230', '#6e4a2b', '#835a35', '#734d2d'];
    for (let i = 0; i < 9; i++) planks.add(box(9.6, 0.3, 0.62, woods[i % 4], 0, -0.15, -2.6 + i * 0.64));
    scene.add(planks);

    // Card: wooden frame with a 5x5 grid.
    const card = new THREE.Group();
    card.add(box(4.1, 0.18, 4.7, '#4a3020', 0, 0.09, 0));
    card.add(box(3.8, 0.06, 4.4, '#2a1d14', 0, 0.2, 0));
    const header = L.canvasTexture(512, 96, (g, W, H) => {
        g.fillStyle = '#3a2516'; g.fillRect(0, 0, W, H);
        g.font = 'bold 74px "Cinzel Variable"'; g.textAlign = 'center'; g.textBaseline = 'middle';
        'BINGO'.split('').forEach((ch, i) => { g.fillStyle = '#ffcf3f'; g.fillText(ch, W / 10 + i * W / 5, H / 2 + 4); });
    });
    const hdr = new THREE.Mesh(new THREE.PlaneGeometry(3.6, 0.62), new THREE.MeshLambertMaterial({ map: header }));
    hdr.rotation.x = -Math.PI / 2; hdr.position.set(0, 0.235, -1.82); card.add(hdr);
    const done = new Set([0, 6, 12, 18, 24, 2, 9, 15, 20]);
    const nums = [7, 22, 41, 53, 68, 3, 19, 38, 50, 71, 12, 28, 0, 57, 62, 9, 17, 33, 46, 66, 1, 25, 44, 59, 74];
    const cell = 0.7;
    for (let r = 0; r < 5; r++) for (let c = 0; c < 5; c++) {
        const i = r * 5 + c;
        const x = (c - 2) * cell, z = (r - 2) * cell + 0.32;
        const tex = L.canvasTexture(128, 128, (g, W, H) => {
            g.fillStyle = done.has(i) ? '#e6d3a3' : '#d8c08a'; g.fillRect(0, 0, W, H);
            g.strokeStyle = '#8a6a3a'; g.lineWidth = 8; g.strokeRect(4, 4, W - 8, H - 8);
            g.fillStyle = '#3a2516'; g.font = 'bold 60px "Cinzel Variable"'; g.textAlign = 'center'; g.textBaseline = 'middle';
            g.fillText(i === 12 ? '★' : String(nums[i]), W / 2, H / 2 + 3);
        });
        const top = new THREE.MeshLambertMaterial({ map: tex });
        const side = mat('#b89a62');
        const t = new THREE.Mesh(new THREE.BoxGeometry(cell * 0.9, 0.08, cell * 0.9), [side, side, top, side, side, side]);
        t.position.set(x, 0.27, z); t.castShadow = t.receiveShadow = true; card.add(t);
        if (done.has(i)) {
            // A green daub: a squat gem-cut token.
            const d = mesh(new THREE.CylinderGeometry(0.22, 0.25, 0.09, 8), '#2f9a4a', { transparent: true, opacity: 0.88 });
            d.position.set(x, 0.36, z); card.add(d);
        }
    }
    card.position.set(-1.7, 0, 0.3); card.rotation.y = 0.18;
    scene.add(card);

    // Dragon dagger across the card.
    const dagger = new THREE.Group();
    const blade = new THREE.Shape();
    blade.moveTo(0, -0.09); blade.lineTo(1.25, -0.05); blade.lineTo(1.5, 0); blade.lineTo(1.25, 0.05); blade.lineTo(0, 0.09); blade.lineTo(0, -0.09);
    const bladeGeo = new THREE.ExtrudeGeometry(blade, { depth: 0.04, bevelEnabled: true, bevelSize: 0.015, bevelThickness: 0.015, bevelSegments: 1 });
    const bl = mesh(bladeGeo, '#b8242a'); bl.rotation.x = Math.PI / 2; bl.position.set(0, 0, 0.02); dagger.add(bl);
    dagger.add(box(0.1, 0.07, 0.5, '#d9b44a', -0.02, 0, 0));
    const grip = cyl(0.045, 0.045, 0.5, 6, '#5a1a1a', -0.3, 0, 0); grip.rotation.z = Math.PI / 2; dagger.add(grip);
    dagger.add(sphere(0.07, '#d9b44a', -0.58, 0, 0, 6, 4));
    dagger.scale.setScalar(1.0); dagger.position.set(-1.0, 0.45, 1.75); dagger.rotation.set(0, 0.55, 0.05);
    scene.add(dagger);

    // A small stack of coins on the card.
    for (let i = 0; i < 4; i++) scene.add(cyl(0.16, 0.16, 0.05, 10, '#e0b437', 0.35 + (i % 2) * 0.03, 0.03 + i * 0.055, 2.55));
    for (let i = 0; i < 3; i++) scene.add(cyl(0.16, 0.16, 0.05, 10, '#d4a72c', 0.72, 0.03 + i * 0.055, 2.35));

    // Bingo cage.
    const cage = new THREE.Group();
    const R = 0.95, Lc = 1.9;
    const wire = '#2a2622';
    const rods = 14;
    for (let i = 0; i < rods; i++) {
        const a = (i / rods) * Math.PI * 2;
        cage.add(rod([-Lc / 2, Math.cos(a) * R, Math.sin(a) * R], [Lc / 2, Math.cos(a) * R, Math.sin(a) * R], 0.025, wire, 4));
    }
    for (const x of [-Lc / 2, -Lc / 6, Lc / 6, Lc / 2]) {
        const ring = mesh(new THREE.TorusGeometry(R, 0.03, 4, 18), wire); ring.rotation.y = Math.PI / 2; ring.position.x = x; cage.add(ring);
    }
    // Door hatch, a little brass.
    cage.add(rod([-0.35, R * 0.98, 0.25], [0.35, R * 0.98, 0.25], 0.035, '#b8892f'));
    cage.add(rod([-0.35, R * 0.98, -0.2], [0.35, R * 0.98, -0.2], 0.035, '#b8892f'));
    // Balls inside, settled at the bottom.
    const ballCols = ['#f3ede0', '#f3ede0', '#f3ede0', '#d23a32', '#3a6fd2', '#f3ede0', '#e0b437', '#f3ede0', '#3aa35a'];
    // The cage is tipped forward; the balls stay level so they rest on its floor.
    const pile = new THREE.Group(); pile.rotation.x = -0.35; cage.add(pile);
    let k = 0;
    for (let i = 0; i < 26; i++) {
        const x = -0.75 + (i % 7) * 0.25 + (Math.floor(i / 7) % 2) * 0.12;
        const layer = Math.floor(i / 7);
        const zSpread = [0, -0.25, 0.25, 0][layer] ?? 0;
        const z = zSpread + ((i * 37) % 10) / 40 - 0.12;
        const y = -R + 0.16 + layer * 0.18 + Math.abs(z) * 0.3;
        pile.add(sphere(0.12, ballCols[k++ % ballCols.length], x, y, z, 8, 6));
    }
    // Axle and crank.
    cage.add(rod([-Lc / 2 - 0.35, 0, 0], [Lc / 2 + 0.7, 0, 0], 0.05, '#3a3632'));
    cage.add(rod([Lc / 2 + 0.6, 0, 0], [Lc / 2 + 0.6, 0.55, 0.15], 0.04, '#3a3632'));
    const knob = cyl(0.07, 0.07, 0.35, 6, '#6b3f1e', Lc / 2 + 0.78, 0.58, 0.17); knob.rotation.z = Math.PI / 2; cage.add(knob);
    cage.position.y = 1.65;
    cage.rotation.x = 0.35;
    const cageAll = new THREE.Group(); cageAll.add(cage);
    // A-frame stands.
    for (const x of [-Lc / 2 - 0.2, Lc / 2 + 0.2]) {
        cageAll.add(rod([x, 1.65, 0], [x, 0.05, 0.75], 0.04, wire));
        cageAll.add(rod([x, 1.65, 0], [x, 0.05, -0.75], 0.04, wire));
        cageAll.add(rod([x, 0.04, 0.8], [x, 0.04, -0.8], 0.035, wire));
    }
    cageAll.add(rod([-Lc / 2 - 0.2, 0.04, 0.8], [Lc / 2 + 0.2, 0.04, 0.8], 0.035, wire));
    cageAll.add(rod([-Lc / 2 - 0.2, 0.04, -0.8], [Lc / 2 + 0.2, 0.04, -0.8], 0.035, wire));
    // Ball tray in front.
    cageAll.add(box(1.1, 0.05, 0.36, '#2a2622', 0, 0.42, 0.95));
    cageAll.add(box(1.1, 0.12, 0.04, '#2a2622', 0, 0.47, 1.12));
    cageAll.add(rod([-0.5, 0.42, 0.85], [-0.5, 0.05, 0.8], 0.03, wire), rod([0.5, 0.42, 0.85], [0.5, 0.05, 0.8], 0.03, wire));
    const drawn = (n, x, col) => {
        const tex = L.canvasTexture(128, 64, (g, W, H) => {
            g.fillStyle = col; g.fillRect(0, 0, W, H);
            g.fillStyle = '#fff8ea'; g.beginPath(); g.arc(W / 4, H / 2, 22, 0, 7); g.fill(); g.beginPath(); g.arc(W * 3 / 4, H / 2, 22, 0, 7); g.fill();
            g.fillStyle = '#1d1a16'; g.font = 'bold 24px "Instrument Sans"'; g.textAlign = 'center'; g.textBaseline = 'middle';
            g.fillText(n, W / 4, H / 2 + 1); g.fillText(n, W * 3 / 4, H / 2 + 1);
        });
        const b = new THREE.Mesh(new THREE.SphereGeometry(0.13, 14, 10), new THREE.MeshLambertMaterial({ map: tex }));
        b.position.set(x, 0.58, 0.97); b.rotation.y = -0.9; b.castShadow = true; cageAll.add(b);
    };
    drawn('22', -0.2, '#d23a32'); drawn('9', 0.12, '#3a6fd2');
    cageAll.position.set(2.45, 0, -0.4); cageAll.rotation.y = -0.38;
    scene.add(cageAll);

    // Gnome at the crank: short, big head, pointed hat, green tunic.
    const gnome = L.person({ skin: '#d6a77a', shirt: '#3f7a3a', legs: '#7a5a2e', hair: '#e8e0d0', arms: 'forward', scale: 0.78 });
    const hat = cyl(0.01, 0.24, 0.62, 6, '#b3302a', 0, 1.88, 0); gnome.add(hat);
    const beard = mesh(new THREE.ConeGeometry(0.17, 0.32, 5), '#ece6da'); beard.position.set(0, 1.27, 0.13); beard.rotation.x = Math.PI; gnome.add(beard);
    gnome.children.forEach((c) => { if (c.position.y > 1.3) c.scale.multiplyScalar(1.12); });
    gnome.position.set(4.25, 0.8, 0.5); gnome.rotation.y = -Math.PI / 2 - 0.35;
    scene.add(gnome);
    const crate = new THREE.Group();
    crate.add(box(0.9, 0.8, 0.9, '#8a6238', 0, 0.4, 0));
    for (const y of [0.08, 0.72]) crate.add(box(0.94, 0.1, 0.94, '#5e4024', 0, y, 0));
    crate.add(box(0.94, 0.8, 0.08, '#6e4c2a', 0, 0.4, 0.44));
    crate.position.set(4.3, 0, 0.5); crate.rotation.y = 0.2; scene.add(crate);

    // Back wall: rough stone blocks.
    const stones = ['#3e3a35', '#36332f', '#433f39', '#312e2a', '#3b3732'];
    for (let r = 0; r < 9; r++) for (let c = -7; c < 8; c++) {
        const off = r % 2 ? 0.5 : 0;
        const b = box(1.0 - 0.06, 0.55 - 0.06, 0.4, stones[(r * 7 + c * 3 + 20) % 5], (c + off) * 1.0, -0.2 + r * 0.55, -3.6);
        b.rotation.z = (((r * 13 + c * 7) % 5) - 2) * 0.006; scene.add(b);
    }
    // Torch on the wall.
    const torch = new THREE.Group();
    torch.add(box(0.12, 0.5, 0.12, '#4a3020', 0, 0, 0), box(0.3, 0.06, 0.3, '#2a2622', 0, -0.05, -0.12));
    const flame = new THREE.Mesh(new THREE.ConeGeometry(0.14, 0.42, 5), new THREE.MeshBasicMaterial({ color: '#ffb02e' }));
    flame.position.y = 0.42; torch.add(flame);
    const flame2 = new THREE.Mesh(new THREE.ConeGeometry(0.07, 0.24, 5), new THREE.MeshBasicMaterial({ color: '#fff1a8' }));
    flame2.position.y = 0.36; torch.add(flame2);
    torch.position.set(-3.6, 2.3, -3.3); torch.rotation.x = 0.25; scene.add(torch);
    const glow = new THREE.PointLight('#ff9a3a', 18, 7, 1.6); glow.position.set(-3.6, 2.8, -2.8); scene.add(glow);

    L.lights(scene, { key: [4, 11, 7], size: 7 });

    const camera = new THREE.PerspectiveCamera(30, w / h, 0.1, 100);
    camera.position.set(0.9, 4.2, 7.5);
    camera.lookAt(1.9, 1.0, 0.0);
    return { scene, camera };
}
