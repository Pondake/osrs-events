import { mkLib } from './lib.js';

export default async function (THREE, w, h) {
    const L = mkLib(THREE);
    const { box, cyl, sphere, rod, mesh, mat } = L;
    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#142430');
    scene.fog = new THREE.Fog('#142430', 16, 34);

    // Sea: low swell, flat-shaded.
    const seaGeo = new THREE.PlaneGeometry(60, 60, 60, 60);
    const sp = seaGeo.attributes.position;
    for (let i = 0; i < sp.count; i++) {
        const x = sp.getX(i), y = sp.getY(i);
        sp.setZ(i, Math.sin(x * 0.9 + y * 0.4) * 0.07 + Math.cos(y * 1.3 - x * 0.3) * 0.05);
    }
    seaGeo.computeVertexNormals();
    const sea = new THREE.Mesh(seaGeo, mat('#1f6a80'));
    sea.rotation.x = -Math.PI / 2; sea.receiveShadow = true; scene.add(sea);

    // The 8x8 battle grid, floating marker lines on the water.
    const gridMat = new THREE.MeshBasicMaterial({ color: '#8fd0e0', transparent: true, opacity: 0.35 });
    const N = 8, S = 1.5, x0 = -N * S / 2, z0 = -N * S / 2 - 3;
    for (let i = 0; i <= N; i++) {
        const a = new THREE.Mesh(new THREE.BoxGeometry(N * S, 0.02, 0.04), gridMat); a.position.set(0, 0.12, z0 + i * S); scene.add(a);
        const b = new THREE.Mesh(new THREE.BoxGeometry(0.04, 0.02, N * S), gridMat); b.position.set(x0 + i * S, 0.12, z0 + N * S / 2); scene.add(b);
    }
    const cellPos = (c, r) => [x0 + (c + 0.5) * S, z0 + (r + 0.5) * S];

    const ship = ({ len = 3.2, sailCol = '#e8dcc0', stripe = '#b3302a' } = {}) => {
        const g = new THREE.Group();
        const hull = new THREE.Shape();
        hull.moveTo(-len / 2, 0.35); hull.lineTo(len / 2 + 0.35, 0.45); hull.lineTo(len / 2 - 0.1, -0.15); hull.lineTo(-len / 2 + 0.15, -0.2); hull.lineTo(-len / 2, 0.35);
        const hg = new THREE.ExtrudeGeometry(hull, { depth: 0.8, bevelEnabled: false });
        hg.translate(0, 0, -0.4);
        g.add(mesh(hg, '#6e4626'));
        g.add(box(len + 0.2, 0.06, 0.84, '#4a2e18', 0.1, 0.38, 0));
        for (const z of [-0.41, 0.41]) g.add(box(len, 0.06, 0.03, '#a0703a', 0.05, 0.15, z));
        g.add(box(len - 0.4, 0.04, 0.7, '#8a6238', 0, 0.36, 0));
        g.add(cyl(0.05, 0.06, 2.2, 6, '#5a3a20', 0, 1.45, 0));
        const sailTex = L.canvasTexture(64, 64, (c, W) => { c.fillStyle = sailCol; c.fillRect(0, 0, W, W); c.fillStyle = stripe; c.fillRect(0, 22, W, 20); });
        const sail = new THREE.Mesh(new THREE.PlaneGeometry(1.5, 1.3, 4, 1), new THREE.MeshLambertMaterial({ map: sailTex, side: THREE.DoubleSide, flatShading: true }));
        const sp2 = sail.geometry.attributes.position;
        for (let i = 0; i < sp2.count; i++) sp2.setZ(i, Math.cos(sp2.getX(i) * 1.9) * 0.18);
        sail.geometry.computeVertexNormals();
        sail.rotation.y = Math.PI / 2; sail.position.set(0.12, 1.55, 0); sail.castShadow = true; g.add(sail);
        g.add(box(0.06, 0.06, 1.7, '#5a3a20', 0, 2.2, 0));
        const flag = new THREE.Mesh(new THREE.PlaneGeometry(0.4, 0.22), new THREE.MeshLambertMaterial({ color: stripe, side: THREE.DoubleSide }));
        flag.position.set(-0.2, 2.6, 0); g.add(flag);
        // Shields along the side.
        for (let i = 0; i < 4; i++) for (const z of [-0.43, 0.43]) {
            const sh = cyl(0.14, 0.14, 0.04, 7, i % 2 ? stripe : '#d9c27a', -len / 2 + 0.6 + i * 0.6, 0.3, z); sh.rotation.x = Math.PI / 2; g.add(sh);
        }
        g.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.receiveShadow = true; } });
        return g;
    };

    // A whole ship, afloat.
    const s1 = ship(); const p1 = cellPos(5, 2); s1.position.set(p1[0] + 0.7, 0.05, p1[1]); s1.rotation.y = 0.15; scene.add(s1);
    // A hit ship, listing and burning.
    const s2 = ship({ len: 2.6, sailCol: '#d8d0bc', stripe: '#2f5d8a' });
    const p2 = cellPos(2, 4); s2.position.set(p2[0], -0.12, p2[1]); s2.rotation.set(0.12, -0.5, -0.08); scene.add(s2);
    // Its sail has burnt away.
    s2.traverse((o) => { if (o.geometry?.parameters?.width === 1.5) o.visible = false; });
    const fire = (x, y, z, k = 1) => {
        const f = new THREE.Group();
        [['#ff7a1a', 0.32, 0.8], ['#ffb02e', 0.22, 0.6], ['#fff1a8', 0.1, 0.35]].forEach(([c, r, hgt], i) => {
            const cone = new THREE.Mesh(new THREE.ConeGeometry(r * k, hgt * k, 5), new THREE.MeshBasicMaterial({ color: c }));
            cone.position.y = hgt * k / 2 - i * 0.04; f.add(cone);
        });
        f.position.set(x, y, z); scene.add(f);
        for (let i = 0; i < 4; i++) scene.add(sphere((0.14 + i * 0.07) * k, i % 2 ? '#55555a' : '#66666b', x - 0.25 * i, y + 0.8 + i * 0.4, z - 0.15 * i, 6, 4));
        const lt = new THREE.PointLight('#ff8a2a', 6, 5, 1.5); lt.position.set(x, y + 0.6, z); scene.add(lt);
    };
    fire(p2[0] + 0.3, 0.35, p2[1] + 0.1, 1.1);
    fire(p2[0] - 0.6, 0.3, p2[1] - 0.25, 0.8);

    // Misses: rings and splashes on the water.
    const splash = (c, r, big = false) => {
        const [x, z] = cellPos(c, r);
        const ring = mesh(new THREE.TorusGeometry(big ? 0.45 : 0.38, 0.05, 4, 14), '#d9f0f5'); ring.rotation.x = Math.PI / 2; ring.position.set(x, 0.12, z); scene.add(ring);
        if (big) for (let i = 0; i < 6; i++) {
            const a = (i / 6) * Math.PI * 2;
            const sp3 = mesh(new THREE.ConeGeometry(0.08, 0.7 - (i % 2) * 0.3, 4), '#e8f6f8');
            sp3.position.set(x + Math.cos(a) * 0.2, 0.35, z + Math.sin(a) * 0.2); sp3.rotation.set(Math.sin(a) * 0.4, 0, -Math.cos(a) * 0.4); scene.add(sp3);
        }
    };
    splash(1, 1); splash(6, 6); splash(4, 5, true); splash(0, 6);

    // Dock and cannon in the foreground.
    const dock = new THREE.Group();
    for (let i = 0; i < 7; i++) dock.add(box(0.5, 0.14, 4.4, i % 2 ? '#7a5230' : '#6e4a2b', i * 0.52, 0.6, 0));
    for (const [x, z] of [[0, -2], [3.1, -2], [0, 2], [3.1, 2]]) dock.add(cyl(0.16, 0.16, 1.8, 6, '#4a3020', x, -0.2, z));
    dock.position.set(-6.2, 0, 7.4); dock.rotation.y = 0.35; scene.add(dock);

    const cannon = new THREE.Group();
    cannon.add(box(0.9, 0.35, 0.7, '#5a3a20', 0, 0.2, 0));
    for (const z of [-0.4, 0.4]) for (const x of [-0.3, 0.3]) { const wh = cyl(0.2, 0.2, 0.1, 8, '#3a2614', x, 0.12, z); wh.rotation.x = Math.PI / 2; cannon.add(wh); }
    const barrel = cyl(0.18, 0.24, 1.5, 8, '#2c2c30', 0.3, 0.55, 0); barrel.rotation.z = -Math.PI / 2 + 0.3; cannon.add(barrel);
    cannon.add(sphere(0.1, '#2c2c30', -0.45, 0.35, 0));
    cannon.position.set(-4.7, 0.67, 6.0); cannon.rotation.y = 0.75; scene.add(cannon);
    // Muzzle smoke and the ball in flight.
    for (let i = 0; i < 3; i++) scene.add(sphere(0.12 + i * 0.06, '#d8d8d8', -4.05 + i * 0.3, 1.2 + i * 0.1, 5.3 - i * 0.25, 6, 4));
    // The shot landing just short of the whole ship.
    const [px, pz] = cellPos(4, 2);
    for (let i = 0; i < 7; i++) {
        const a = (i / 7) * Math.PI * 2, hgt = 1.6 - (i % 3) * 0.4;
        const col = mesh(new THREE.ConeGeometry(0.12, hgt, 4), '#e8f6f8');
        col.position.set(px + Math.cos(a) * 0.18, hgt / 2, pz + Math.sin(a) * 0.18); col.rotation.set(Math.sin(a) * 0.25, 0, -Math.cos(a) * 0.25); scene.add(col);
    }
    for (let i = 0; i < 5; i++) scene.add(sphere(0.09, '#e8f6f8', px + Math.cos(i * 1.3) * 0.5, 1.4 + (i % 2) * 0.4, pz + Math.sin(i * 1.3) * 0.5, 5, 3));
    const foam = mesh(new THREE.TorusGeometry(0.55, 0.07, 4, 14), '#d9f0f5'); foam.rotation.x = Math.PI / 2; foam.position.set(px, 0.12, pz); scene.add(foam);
    const captain = L.person({ shirt: '#2f5d8a', legs: '#2a2633', hair: '#3b2614', hat: 'tricorne' });
    captain.position.set(-6.3, 0.67, 5.0); captain.rotation.y = 3.7; scene.add(captain);

    L.lights(scene, { key: [-6, 12, 8], target: [0, 0, 0], size: 12, intensity: 2.3 });
    const camera = new THREE.PerspectiveCamera(36, w / h, 0.1, 100);
    camera.position.set(-7.0, 4.6, 11.4);
    camera.lookAt(-0.5, 0.5, -1.4);
    return { scene, camera };
}
