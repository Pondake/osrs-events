import { mkLib } from './lib.js';

// A trading hall: round booth with a stone pillar, a big screen on the pillar, a crowd watching it.
export function geScene(THREE, w, h, screen, prop = 'logs', view = { from: [0.9, 3.3, 12.3], at: [0, 3.05, 2.5] }) {
    const L = mkLib(THREE);
    const { box, cyl, sphere, mesh } = L;
    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#1a1714');
    scene.fog = new THREE.Fog('#1a1714', 20, 38);

    // Floor: big grey flags with dents.
    const tex = L.canvasTexture(1024, 1024, (g, W) => {
        const s = W / 8;
        for (let r = 0; r < 8; r++) for (let c = 0; c < 8; c++) {
            const v = 118 + ((r * 5 + c * 3) % 4) * 6;
            g.fillStyle = `rgb(${v},${v - 1},${v - 4})`; g.fillRect(c * s, r * s, s, s);
            g.strokeStyle = '#3a3936'; g.lineWidth = 5; g.strokeRect(c * s, r * s, s, s);
            for (let k = 0; k < 4; k++) {
                const x = c * s + ((r * 31 + c * 17 + k * 41) % 100) / 100 * s, y = r * s + ((r * 13 + c * 29 + k * 23) % 100) / 100 * s;
                g.fillStyle = 'rgba(40,40,38,0.45)'; g.beginPath(); g.ellipse(x, y, 9, 5, 0.3, 0, 7); g.fill();
            }
        }
    });
    tex.wrapS = tex.wrapT = THREE.RepeatWrapping; tex.repeat.set(4, 4);
    const floor = new THREE.Mesh(new THREE.PlaneGeometry(40, 40), new THREE.MeshLambertMaterial({ map: tex }));
    floor.rotation.x = -Math.PI / 2; floor.receiveShadow = true; scene.add(floor);

    // A full ring of pillars and arches, like the real hall. Pieces right by the
    // camera are left out so they don't fill the frame.
    const R = 11, step = Math.PI / 6;
    const [cx, , cz] = view.from;
    const nearCamera = (a, r) => Math.hypot(Math.sin(a) * r - cx, -Math.cos(a) * r - cz) < 5.5;
    for (let i = 0; i < 12; i++) {
        const a = i * step;
        if (!nearCamera(a, R)) scene.add(box(0.9, 7.5, 0.9, '#3d3b37', Math.sin(a) * R, 3.75, -Math.cos(a) * R));
        const mid = a + step / 2, rMid = R * Math.cos(step / 2);
        if (nearCamera(mid, rMid)) continue;
        const arch = mesh(new THREE.TorusGeometry(R * Math.sin(step / 2), 0.28, 4, 12, Math.PI), '#d8cfae', { flatShading: true });
        arch.position.set(Math.sin(mid) * rMid, 3.4, -Math.cos(mid) * rMid);
        arch.rotation.y = -mid; scene.add(arch);
    }
    const wall = mesh(new THREE.CylinderGeometry(11.6, 11.6, 2.2, 36, 1, true), '#2e2c29', { side: THREE.DoubleSide });
    wall.position.y = 7; scene.add(wall);

    // Central booth: octagonal counter, tan wood with diamond inlays.
    const booth = new THREE.Group();
    const sides = 8, Rb = 2.9;
    for (let i = 0; i < sides; i++) {
        const a = (i / sides) * Math.PI * 2 + Math.PI / 8;
        const seg = new THREE.Group();
        const width = 2 * Rb * Math.tan(Math.PI / sides);
        seg.add(box(width, 1.2, 0.22, '#a88d62', 0, 0.6, 0));
        seg.add(box(width + 0.08, 0.12, 0.42, '#8f744c', 0, 1.26, 0));
        for (let k = 0; k < 6; k++) seg.add(box(0.12, 0.1, 0.06, '#c8ad80', -width / 2 + 0.2 + k * (width - 0.4) / 5, 1.1, 0.13));
        const dia = box(0.32, 0.32, 0.05, '#8a7048', 0, 0.55, 0.12); dia.rotation.z = Math.PI / 4; seg.add(dia);
        const dia2 = box(0.18, 0.18, 0.06, '#b89c70', 0, 0.55, 0.13); dia2.rotation.z = Math.PI / 4; seg.add(dia2);
        seg.position.set(Math.sin(a) * Rb, 0, Math.cos(a) * Rb);
        seg.rotation.y = a;
        booth.add(seg);
    }
    // Clerks inside the booth.
    [[-0.9, 2.0, '#7d7a80'], [0.9, 2.0, '#3a2d5e'], [0, 2.3, '#2e2a4a']].forEach(([x, z, shirt]) => {
        const c = L.person({ shirt, legs: '#2a2633', hair: '#2a1a10' }); c.position.set(x, 0.3, z); booth.add(c);
    });
    // Pillar: dark stone drums.
    for (let i = 0; i < 6; i++) booth.add(cyl(1.55, 1.55, 1.18, 10, i % 2 ? '#34332f' : '#2c2b28', 0, 0.6 + i * 1.2, 0));
    scene.add(booth);

    // The screen, hung on the pillar and tipped down at the crowd.
    const scr = new THREE.Group();
    const sw = 6.4, sh = 3.6;
    scr.add(box(sw + 0.4, sh + 0.4, 0.3, '#1c1b1d', 0, 0, -0.1));
    const face = new THREE.Mesh(new THREE.PlaneGeometry(sw, sh), new THREE.MeshBasicMaterial({ map: L.canvasTexture(1280, 720, screen) }));
    face.position.z = 0.06; scr.add(face);
    // Brackets back to the pillar.
    scr.add(box(0.2, 0.2, 1.4, '#2a2826', -1.6, 0.6, -0.8), box(0.2, 0.2, 1.4, '#2a2826', 1.6, 0.6, -0.8));
    scr.position.set(0, 4.75, 2.4); scr.rotation.x = 0.16;
    scene.add(scr);
    const glow = new THREE.PointLight('#ffc98a', 30, 12, 1.4); glow.position.set(0, 3.6, 4.8); scene.add(glow);

    // Crowd, mostly backs to us, looking up at the screen.
    const shirts = ['#6b4f8a', '#8a2f2f', '#2f5d8a', '#5f6b3a', '#7d7a80', '#a0702a', '#3a3a3a', '#2f7a5a', '#8a5a7a', '#4a4f8a', '#b0a080', '#5a3a2a'];
    const hairs = ['#2a1a10', '#d9c38a', '#5a3a1a', '#111', '#8a3a1a', '#bbb'];
    const skins = ['#c99a6e', '#8a5a3a', '#e0b48a', '#6b4429', '#d6a77a'];
    const hats = [null, null, 'santa', null, '#5a3a8a', null, 'party', null, null, '#2a5a2a', null, null];
    const spots = [[-3.6, 6.0], [-2.2, 6.4], [-0.7, 6.6], [0.8, 6.5], [2.3, 6.2], [3.7, 5.8], [-4.4, 7.4], [-2.8, 7.8], [-1.3, 8.1], [0.3, 8.2], [1.8, 8.0], [3.3, 7.6], [4.7, 7.1], [-5.2, 5.6], [5.2, 5.3]];
    spots.forEach(([x, z], i) => {
        const p = L.person({
            shirt: shirts[i % shirts.length], hair: hairs[i % hairs.length], skin: skins[i % skins.length],
            legs: i % 3 ? '#3a3328' : '#2a2a3a', hat: hats[i % hats.length],
            arms: i === 2 || i === 9 ? 'cheer' : i === 4 ? 'up' : 'down',
        });
        p.position.set(x, 0, z);
        p.rotation.y = Math.PI + Math.atan2(x, z - 2) * 0.9;
        p.children.forEach((c) => { if (c.position.y > 1.3) c.rotation.x = -0.25; });
        scene.add(p);
    });

    // A prop on the counter that says which race this is.
    const P = new THREE.Group();
    if (prop === 'logs') {
        for (let i = 0; i < 5; i++) {
            const lg = cyl(0.2, 0.2, 1.3, 7, i % 2 ? '#7a5230' : '#6a4626', (i % 3 - 1) * 0.42, 0.2 + Math.floor(i / 3) * 0.36, 0);
            lg.rotation.x = Math.PI / 2; P.add(lg);
            const end = cyl(0.16, 0.16, 1.32, 7, '#c9a46a', lg.position.x, lg.position.y, 0); end.rotation.x = Math.PI / 2; end.scale.set(1, 1, 1); P.add(end);
        }
    } else {
        P.add(box(1.2, 0.6, 0.8, '#6b4424', 0, 0.3, 0), box(1.26, 0.1, 0.86, '#c9a23a', 0, 0.62, 0));
        const lid = box(1.2, 0.18, 0.8, '#7a4f2a', 0, 0.85, -0.38); lid.rotation.x = -1.1; P.add(lid);
        for (let i = 0; i < 7; i++) P.add(cyl(0.11, 0.11, 0.04, 8, '#f0c43a', -0.4 + (i % 4) * 0.25, 0.66 + Math.floor(i / 4) * 0.05, -0.1 + (i % 3) * 0.12));
        const gem = new THREE.Mesh(new THREE.OctahedronGeometry(0.17, 0), new THREE.MeshBasicMaterial({ color: '#e0503a' })); gem.position.set(0.15, 0.86, 0.05); P.add(gem);
    }
    P.position.set(-1.5, 1.32, 2.8); P.rotation.y = 0.3; P.scale.setScalar(0.6); scene.add(P);

    L.lights(scene, { key: [-5, 13, 9], target: [0, 0, 3], size: 12, intensity: 2.2 });
    const camera = new THREE.PerspectiveCamera(44, w / h, 0.1, 100);
    camera.position.set(...view.from);
    camera.lookAt(...view.at);
    return { scene, camera };
}

// Leaderboard on the screen, dressed like a sports broadcast.
export function board({ title, metric, strap, rows, ticker, emblem, accent = '#f5b301' }) {
    return (g, W, H) => {
        const bg = g.createLinearGradient(0, 0, 0, H);
        bg.addColorStop(0, '#2b2016'); bg.addColorStop(1, '#130d08');
        g.fillStyle = bg; g.fillRect(0, 0, W, H);
        g.save(); g.globalAlpha = 0.05; g.fillStyle = '#fff';
        for (let x = -H; x < W; x += 90) { g.beginPath(); g.moveTo(x, H); g.lineTo(x + 40, H); g.lineTo(x + 40 + H, 0); g.lineTo(x + H, 0); g.fill(); }
        g.restore();

        g.fillStyle = accent; g.beginPath(); g.moveTo(0, 0); g.lineTo(W * 0.56, 0); g.lineTo(W * 0.52, 112); g.lineTo(0, 112); g.fill();
        g.fillStyle = '#1b1405'; g.font = '800 72px "Cinzel Variable"'; g.textBaseline = 'middle'; g.fillText(title, 40, 60);
        g.fillStyle = '#f2e6d0'; g.font = 'bold 44px "Instrument Sans"'; g.textAlign = 'right'; g.fillText(metric, W - 40, 40);
        g.fillStyle = '#bfae92'; g.font = '30px "Instrument Sans"'; g.fillText(strap, W - 40, 84); g.textAlign = 'left';
        // LIVE pill.
        g.fillStyle = '#d42a2a'; g.beginPath(); g.roundRect(95, 150, 140, 52, 26); g.fill();
        g.fillStyle = '#fff'; g.beginPath(); g.arc(127, 176, 10, 0, 7); g.fill();
        g.font = 'bold 32px "Instrument Sans"'; g.fillText('LIVE', 149, 178);

        // Emblem on the left.
        const ex = 165, ey = 390;
        const ring = g.createRadialGradient(ex, ey, 20, ex, ey, 130);
        ring.addColorStop(0, accent); ring.addColorStop(1, '#3a2a10');
        g.fillStyle = ring; g.beginPath(); g.arc(ex, ey, 120, 0, 7); g.fill();
        g.fillStyle = '#130d08'; g.beginPath(); g.arc(ex, ey, 100, 0, 7); g.fill();
        emblem(g, ex, ey);

        const medals = ['#f5c542', '#cfd6e0', '#cd8a4a', '#5a4a38'];
        const avatars = ['#3f7a3a', '#6b4f8a', '#2f5d8a', '#8a2f2f'];
        const max = rows[0][1], left = 330, barX = 720, barMax = W - barX - 250;
        rows.forEach(([name, value, label, delta], i) => {
            const y = 160 + i * 112;
            g.fillStyle = i === 0 ? 'rgba(255,255,255,0.07)' : 'rgba(255,255,255,0.025)';
            g.beginPath(); g.roundRect(left - 14, y, W - left - 26, 96, 14); g.fill();
            g.fillStyle = medals[i]; g.beginPath(); g.arc(left + 32, y + 48, 28, 0, 7); g.fill();
            g.fillStyle = '#14110a'; g.font = 'bold 34px "Instrument Sans"'; g.textAlign = 'center'; g.fillText(String(i + 1), left + 32, y + 50);
            g.fillStyle = avatars[i]; g.beginPath(); g.roundRect(left + 76, y + 20, 56, 56, 12); g.fill();
            g.fillStyle = '#fff'; g.font = 'bold 32px "Instrument Sans"'; g.fillText(name[0], left + 104, y + 50); g.textAlign = 'left';
            g.fillStyle = '#f2e6d0'; g.font = (i === 0 ? 'bold ' : '') + '40px "Instrument Sans"'; g.fillText(name, left + 148, y + 50);
            const bw = barMax * (value / max);
            const grad = g.createLinearGradient(barX, 0, barX + bw, 0);
            grad.addColorStop(0, i === 0 ? accent : '#6b5236'); grad.addColorStop(1, i === 0 ? '#fff3b0' : '#a8875c');
            g.fillStyle = '#2e2319'; g.beginPath(); g.roundRect(barX, y + 26, barMax, 44, 22); g.fill();
            g.fillStyle = grad; g.beginPath(); g.roundRect(barX, y + 26, bw, 44, 22); g.fill();
            g.fillStyle = 'rgba(255,255,255,0.25)'; g.beginPath(); g.roundRect(barX + 10, y + 31, Math.max(0, bw - 20), 9, 4); g.fill();
            g.fillStyle = '#fff'; g.font = 'bold 40px "Instrument Sans"'; g.textAlign = 'right'; g.fillText(label, W - 50, y + 36);
            if (delta) { g.fillStyle = '#4ade80'; g.font = 'bold 24px "Instrument Sans"'; g.fillText('▲ ' + delta, W - 50, y + 72); }
            g.textAlign = 'left';
        });

        g.fillStyle = '#0d0906'; g.fillRect(0, H - 80, W, 80);
        g.fillStyle = accent; g.fillRect(0, H - 80, 250, 80);
        g.fillStyle = '#1b1405'; g.font = 'bold 28px "Instrument Sans"'; g.fillText('LATEST', 30, H - 40);
        g.fillStyle = '#f2e6d0'; g.font = '34px "Instrument Sans"'; g.fillText(ticker, 280, H - 40);
    };
}

export const axeEmblem = (g, x, y) => {
    g.save(); g.translate(x, y); g.rotate(-0.6);
    g.fillStyle = '#a0703a'; g.fillRect(-9, -70, 18, 140);
    g.fillStyle = '#cfd6e0'; g.beginPath(); g.moveTo(8, -62); g.quadraticCurveTo(70, -60, 62, -10); g.lineTo(8, -22); g.fill();
    g.fillStyle = '#8a94aa'; g.fillRect(4, -64, 10, 44);
    g.restore();
};

export const skullEmblem = (g, x, y) => {
    g.fillStyle = '#e8e0cc';
    g.beginPath(); g.arc(x, y - 10, 54, Math.PI, 0); g.lineTo(x + 44, y + 30); g.lineTo(x - 44, y + 30); g.fill();
    g.fillRect(x - 30, y + 26, 60, 26);
    g.fillStyle = '#130d08';
    g.beginPath(); g.ellipse(x - 21, y + 2, 15, 18, 0, 0, 7); g.fill();
    g.beginPath(); g.ellipse(x + 21, y + 2, 15, 18, 0, 0, 7); g.fill();
    g.beginPath(); g.moveTo(x, y + 18); g.lineTo(x - 7, y + 30); g.lineTo(x + 7, y + 30); g.fill();
    for (let k = -2; k <= 2; k++) g.fillRect(x + k * 12 - 2, y + 38, 4, 14);
    g.fillStyle = '#e8e0cc';
    for (const s of [-1, 1]) { g.beginPath(); g.moveTo(x + s * 40, y - 40); g.quadraticCurveTo(x + s * 80, y - 70, x + s * 70, y - 100); g.quadraticCurveTo(x + s * 60, y - 60, x + s * 28, y - 52); g.fill(); }
};
