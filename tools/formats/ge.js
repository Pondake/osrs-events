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

    // Crowd: packed around the booth like the real one, most looking up at the
    // screen, dressed the way a busy world is: robes, capes, armour, staffs.
    let seed = 7;
    const rand = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    const pick = (list) => list[Math.floor(rand() * list.length)];
    const skins = ['#c99a6e', '#8a5a3a', '#e0b48a', '#6b4429', '#d6a77a'];
    const hairs = ['#2a1a10', '#d9c38a', '#5a3a1a', '#111', '#8a3a1a', '#bbb'];
    const outfits = [
        { gear: { cape: 'fire' }, shirt: '#3a3a3a', legs: '#2a2a2a', hat: 'helm', hatColor: '#9aa0a8' },
        { gear: { cape: 'fire' }, shirt: '#6b4f8a', legs: '#4a3a6a' },
        { gear: { cape: 'fire', weapon: 'spear' }, shirt: '#c8c8c0', legs: '#c8c8c0', hat: 'helm', hatColor: '#c8c8c0' },
        { gear: { robe: '#a8201c', trim: '#e0b030', weapon: 'staff', orb: '#ffd34a', shaft: '#c9a23a' }, hat: 'party', hatColor: '#e8d84a' },
        { gear: { robe: '#1c1a1a', trim: '#a8201c', cape: '#1c1a1a' } },
        { gear: { robe: '#262a3a', trim: '#8a8fa8', weapon: 'staff', orb: '#a050e0', shaft: '#3a2a4a' }, hat: 'wizard', hatColor: '#3a2a4a' },
        { gear: { robe: '#e8e4da', trim: '#2a9a5a' } },
        { gear: { cape: '#2f5d8a', trim: '#e8d84a' }, shirt: '#2f5d8a', legs: '#2a2a3a', hat: 'party', hatColor: '#2a52c9' },
        { gear: { cape: '#8a2f2f', trim: '#f0f0f0', weapon: 'sword' }, shirt: '#4a4f58', legs: '#3a3f48', hat: 'helm', hatColor: '#4a4f58' },
        { gear: { cape: '#2a6a3a', trim: '#c9a23a' }, shirt: '#3a6a3a', legs: '#2a4a2a' },
        { gear: { weapon: 'staff', orb: '#4ad0e8' }, shirt: '#8a5a7a', legs: '#3a3328', hat: 'party', hatColor: '#c9302c' },
        { gear: { pet: '#5a3a2a' }, shirt: '#111', legs: '#111', hat: '#111' },
        { gear: { cape: '#c8c8c8', trim: '#5a5a5a' }, shirt: '#b0a080', legs: '#5a3a2a' },
        { gear: { robe: '#6a1a5a', trim: '#e8d84a' }, hat: 'party', hatColor: '#f0f0f0' },
    ];
    const keepClear = (x, z) => Math.hypot(x - cx, z - cz) < 3.2 || Math.hypot(x, z) < 3.6;
    const spots = [];
    for (let tries = 0; spots.length < 46 && tries < 600; tries++) {
        const a = (rand() - 0.5) * Math.PI * 1.5, r = 3.9 + rand() * 5.2;
        const x = Math.sin(a) * r, z = Math.cos(a) * r;
        if (!keepClear(x, z) && z >= -1.5) spots.push({ x, z, o: outfits[spots.length % outfits.length], watching: rand() < 0.75 });
    }
    // Cheering in the rows the camera sees whole: not the heads cut off at the
    // bottom edge, not the far side of the booth.
    spots.filter((p) => p.watching && Math.hypot(p.x - cx, p.z - cz) > 4.6 && Math.hypot(p.x - cx, p.z - cz) < 11)
        .filter((p, k) => k % 2 === 0).slice(0, 8).forEach((p) => { p.cheer = true; });
    for (const { x, z, o, watching, cheer } of spots) {
        const p = L.person({
            skin: pick(skins), hair: pick(hairs), shirt: o.shirt ?? '#6b4f8a', legs: o.legs ?? '#3a3328',
            hat: o.hat ?? null, hatColor: o.hatColor, gear: cheer ? { ...o.gear, weapon: null } : o.gear,
            arms: cheer ? 'cheer' : 'down',
        });
        p.position.set(x, 0, z);
        p.rotation.y = watching ? Math.PI + Math.atan2(x, z - 2) * 0.9 : rand() * Math.PI * 2;
        if (watching) p.children.forEach((c) => { if (c.position.y > 1.3 && !c.isGroup) c.rotation.x = -0.25; });
        scene.add(p);
    }

    // Fires on the floor: someone is always training Firemaking here.
    const fire = (x, z) => {
        const f = new THREE.Group();
        for (let k = 0; k < 3; k++) { const log = box(0.5, 0.1, 0.12, '#4a2a14', 0, 0.06, 0); log.rotation.y = k * 1.05; f.add(log); }
        f.add(cyl(0.01, 0.2, 0.5, 5, '#f08a1c', 0, 0.32, 0), cyl(0.01, 0.12, 0.34, 5, '#ffd85a', 0.05, 0.25, 0.04));
        f.children.slice(3).forEach((m) => { m.material = new THREE.MeshBasicMaterial({ color: m.material.color }); });
        const light = new THREE.PointLight('#ff9a3a', 4, 3.5, 1.6); light.position.y = 0.5; f.add(light);
        f.position.set(x, 0, z); scene.add(f);
    };
    [[-6.8, 4.2], [6.4, 3.6], [-7.5, 1.0], [7.2, 0.4]].forEach(([x, z]) => fire(x, z));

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
