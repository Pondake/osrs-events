// Shared low-poly helpers: flat-shaded, chunky, warm light, like an old 3D MMO.
export function mkLib(THREE) {
    const mats = new Map();
    const mat = (color, opts = {}) => {
        const key = color + JSON.stringify(opts);
        if (!mats.has(key)) mats.set(key, new THREE.MeshLambertMaterial({ color, flatShading: false, ...opts }));
        return mats.get(key);
    };
    const mesh = (geo, color, opts) => {
        const m = new THREE.Mesh(geo, typeof color === 'string' || typeof color === 'number' ? mat(color, opts) : color);
        m.castShadow = true; m.receiveShadow = true;
        return m;
    };
    const box = (w, h, d, color, x = 0, y = 0, z = 0) => { const m = mesh(new THREE.BoxGeometry(w, h, d), color); m.position.set(x, y, z); return m; };
    const cyl = (rt, rb, h, seg, color, x = 0, y = 0, z = 0) => { const m = mesh(new THREE.CylinderGeometry(rt, rb, h, seg), color); m.position.set(x, y, z); return m; };
    const sphere = (r, color, x = 0, y = 0, z = 0, ws = 7, hs = 5) => { const m = mesh(new THREE.SphereGeometry(r, ws, hs), color); m.position.set(x, y, z); return m; };
    // A rod between two points.
    const rod = (a, b, r, color, seg = 5) => {
        const A = new THREE.Vector3(...a), B = new THREE.Vector3(...b);
        const len = A.distanceTo(B);
        const m = mesh(new THREE.CylinderGeometry(r, r, len, seg), color);
        m.position.copy(A).add(B).multiplyScalar(0.5);
        m.quaternion.setFromUnitVectors(new THREE.Vector3(0, 1, 0), B.clone().sub(A).normalize());
        return m;
    };
    const group = (...kids) => { const g = new THREE.Group(); kids.forEach((k) => g.add(k)); return g; };

    // Lights: warm key with shadows, cool fill, ambient.
    const lights = (scene, { key = [6, 10, 6], target = [0, 0, 0], size = 8, intensity = 2.6 } = {}) => {
        scene.add(new THREE.HemisphereLight(0xfff1d6, 0x3a2c1c, 1.1));
        const sun = new THREE.DirectionalLight(0xffe2b0, intensity);
        sun.position.set(...key); sun.target.position.set(...target);
        sun.castShadow = true; sun.shadow.mapSize.set(2048, 2048);
        const c = sun.shadow.camera; c.left = -size; c.right = size; c.top = size; c.bottom = -size; c.near = 0.5; c.far = 60;
        sun.shadow.bias = -0.0005; sun.shadow.normalBias = 0.02;
        scene.add(sun, sun.target);
        const fill = new THREE.DirectionalLight(0x9db4ff, 0.5); fill.position.set(-6, 4, -2); scene.add(fill);
    };

    // A blocky person in the old-MMO style. Colors: skin, shirt, legs, hair, and optional hat.
    const person = ({ skin = '#c99a6e', shirt = '#6b4f8a', legs = '#4a3a2c', hair = '#3b2614', hat = null, scale = 1, armsUp = 0, arms = 'down' } = {}) => {
        const g = new THREE.Group();
        const leg = (x) => box(0.17, 0.62, 0.2, legs, x, 0.31, 0);
        g.add(leg(-0.11), leg(0.11));
        g.add(box(0.2, 0.08, 0.28, '#2b2018', -0.11, 0.04, 0.04), box(0.2, 0.08, 0.28, '#2b2018', 0.11, 0.04, 0.04));
        const torso = mesh(new THREE.CylinderGeometry(0.25, 0.2, 0.62, 10), shirt); torso.position.y = 0.93; g.add(torso);
        g.add(box(0.48, 0.1, 0.26, '#3a2a1c', 0, 0.66, 0)); // belt
        const armGeo = (side) => {
            const a = new THREE.Group();
            const up = box(0.13, 0.5, 0.15, shirt, 0, -0.25, 0);
            const hand = box(0.11, 0.12, 0.12, skin, 0, -0.55, 0);
            a.add(up, hand);
            a.position.set(side * 0.31, 1.2, 0);
            if (arms === 'up') a.rotation.x = -Math.PI * 0.85 + armsUp * side;
            else if (arms === 'forward') a.rotation.x = -Math.PI * 0.45;
            else if (arms === 'cheer') { a.rotation.z = side * 2.5; }
            else a.rotation.z = side * 0.08;
            return a;
        };
        g.add(armGeo(-1), armGeo(1));
        const head = mesh(new THREE.IcosahedronGeometry(0.2, 1), skin); head.position.y = 1.45; head.scale.set(1, 1.15, 1); g.add(head);
        const hairM = mesh(new THREE.IcosahedronGeometry(0.21, 1), hair); hairM.position.set(0, 1.52, -0.04); hairM.scale.set(1.05, 0.8, 1); g.add(hairM);
        if (hat === 'santa') {
            const h = cyl(0.02, 0.22, 0.36, 6, '#b3202a', 0, 1.74, 0); h.rotation.z = 0.25; g.add(h, cyl(0.24, 0.24, 0.07, 8, '#f2ede4', 0, 1.6, 0), sphere(0.06, '#f2ede4', -0.05, 1.92, 0));
        } else if (hat === 'party') {
            g.add(cyl(0.03, 0.2, 0.34, 6, '#c9302c', 0, 1.78, 0));
        } else if (hat === 'tricorne') {
            const brim = cyl(0.34, 0.34, 0.06, 3, '#2a2622', 0, 1.63, -0.02); brim.rotation.y = Math.PI; g.add(brim);
            g.add(cyl(0.17, 0.22, 0.18, 7, '#2a2622', 0, 1.74, -0.02), cyl(0.225, 0.225, 0.03, 7, '#c9a23a', 0, 1.67, -0.02));
        } else if (hat) {
            g.add(cyl(0.23, 0.23, 0.1, 7, hat, 0, 1.64, 0), cyl(0.17, 0.2, 0.18, 7, hat, 0, 1.75, 0));
        }
        g.scale.setScalar(scale);
        g.traverse((o) => { if (o.isMesh) { o.castShadow = true; o.receiveShadow = true; } });
        return g;
    };

    const canvasTexture = (w, h, draw) => {
        const c = document.createElement('canvas'); c.width = w; c.height = h;
        draw(c.getContext('2d'), w, h);
        const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 8;
        return t;
    };

    return { mat, mesh, box, cyl, sphere, rod, group, lights, person, canvasTexture };
}
