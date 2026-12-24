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
    const person = ({ skin = '#c99a6e', shirt = '#6b4f8a', legs = '#4a3a2c', hair = '#3b2614', hat = null, hatColor = '#2a52c9', gear = {}, scale = 1, armsUp = 0, arms = 'down' } = {}) => {
        const g = new THREE.Group();
        const leg = (x) => box(0.17, 0.62, 0.2, legs, x, 0.31, 0);
        if (gear.robe) {
            g.add(cyl(0.24, 0.34, 0.66, 10, gear.robe, 0, 0.33, 0));
            if (gear.trim) g.add(cyl(0.345, 0.35, 0.07, 10, gear.trim, 0, 0.04, 0), box(0.09, 0.66, 0.02, gear.trim, 0, 0.33, 0.3), box(0.09, 0.66, 0.02, gear.trim, 0, 0.33, -0.3));
        } else g.add(leg(-0.11), leg(0.11));
        g.add(box(0.2, 0.08, 0.28, '#2b2018', -0.11, 0.04, 0.04), box(0.2, 0.08, 0.28, '#2b2018', 0.11, 0.04, 0.04));
        const torso = mesh(new THREE.CylinderGeometry(0.25, 0.2, 0.62, 10), gear.robe ?? shirt); torso.position.y = 0.93; g.add(torso);
        if (gear.robe && gear.trim) g.add(box(0.1, 0.6, 0.02, gear.trim, 0, 0.94, 0.235));
        g.add(box(0.48, 0.1, 0.26, '#3a2a1c', 0, 0.66, 0)); // belt
        const armGeo = (side) => {
            const a = new THREE.Group();
            const up = box(0.13, 0.5, 0.15, gear.robe ?? shirt, 0, -0.25, 0);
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
        if (hat === 'party') {
            // Paper crown: a band with a ring of points.
            g.add(cyl(0.215, 0.2, 0.16, 10, hatColor, 0, 1.66, 0));
            for (let k = 0; k < 6; k++) {
                const a = (k / 6) * Math.PI * 2;
                const pt = cyl(0.005, 0.075, 0.09, 4, hatColor, Math.sin(a) * 0.19, 1.785, Math.cos(a) * 0.19);
                pt.rotation.set(Math.cos(a) * 0.15, 0, -Math.sin(a) * 0.15); g.add(pt);
            }
        } else if (hat === 'wizard') {
            g.add(cyl(0.36, 0.36, 0.03, 10, hatColor, 0, 1.64, 0));
            const cone = cyl(0.01, 0.2, 0.62, 8, hatColor, 0, 1.95, -0.03); cone.rotation.x = -0.25; g.add(cone);
        } else if (hat === 'helm') {
            g.add(cyl(0.23, 0.235, 0.34, 8, hatColor, 0, 1.55, 0));
            for (const [x, z, r] of [[0, 0, 0], [-0.12, 0, 0.5], [0.12, 0, -0.5], [0, -0.12, 0]]) {
                const sp = cyl(0.005, 0.06, 0.26, 4, hatColor, x, 1.83, z); sp.rotation.z = r; g.add(sp);
            }
        } else if (hat === 'tricorne') {
            const brim = cyl(0.34, 0.34, 0.06, 3, '#2a2622', 0, 1.63, -0.02); brim.rotation.y = Math.PI; g.add(brim);
            g.add(cyl(0.17, 0.22, 0.18, 7, '#2a2622', 0, 1.74, -0.02), cyl(0.225, 0.225, 0.03, 7, '#c9a23a', 0, 1.67, -0.02));
        } else if (hat) {
            g.add(cyl(0.23, 0.23, 0.1, 7, hat, 0, 1.64, 0), cyl(0.17, 0.2, 0.18, 7, hat, 0, 1.75, 0));
        }
        if (gear.cape) {
            const fire = gear.cape === 'fire';
            const geo = new THREE.CylinderGeometry(0.27, 0.36, 1.22, 4, 1, true, Math.PI * 0.75, Math.PI * 0.5);
            const cape = mesh(geo, fire ? '#ffffff' : gear.cape, { side: THREE.DoubleSide });
            if (fire) {
                const tex = canvasTexture(64, 128, (c, W, H) => {
                    const gr = c.createLinearGradient(0, 0, 0, H); gr.addColorStop(0, '#f0a030'); gr.addColorStop(1, '#c8561c');
                    c.fillStyle = gr; c.fillRect(0, 0, W, H);
                    c.fillStyle = '#5a2a10';
                    for (let k = 0; k < 40; k++) { const x = (k * 37) % W, y = (k * 53) % H; c.beginPath(); c.ellipse(x, y, 3.5, 2.5, k, 0, 7); c.fill(); }
                });
                cape.material = new THREE.MeshLambertMaterial({ map: tex, side: THREE.DoubleSide, emissive: '#ffffff', emissiveMap: tex, emissiveIntensity: 0.25 });
            }
            cape.position.set(0, 0.64, -0.02); g.add(cape);
            if (gear.trim) {
                const t = mesh(new THREE.CylinderGeometry(0.365, 0.365, 0.08, 4, 1, true, Math.PI * 0.75, Math.PI * 0.5), gear.trim, { side: THREE.DoubleSide });
                t.position.set(0, 0.08, -0.02); g.add(t);
            }
        }
        if (gear.weapon === 'sword') {
            const sw = new THREE.Group();
            sw.add(box(0.1, 1.2, 0.03, '#c9ccd2', 0, 0.6, 0), box(0.32, 0.06, 0.08, gear.hilt ?? '#c9a23a', 0, 0, 0), box(0.05, 0.26, 0.05, '#3a2a1c', 0, -0.15, 0));
            sw.position.set(0.12, 1.0, -0.28); sw.rotation.z = -0.55; g.add(sw);
        } else if (gear.weapon === 'staff') {
            const st = new THREE.Group();
            st.add(box(0.06, 2.1, 0.06, gear.shaft ?? '#5a3a1e', 0, 1.05, 0), sphere(0.11, gear.orb ?? '#4ad0e8', 0, 2.16, 0));
            st.position.set(0.42, 0, 0.05); g.add(st);
        }
        if (gear.weapon === 'spear') {
            const sp = new THREE.Group();
            sp.add(box(0.05, 2.4, 0.05, '#4a3a2a', 0, 1.2, 0), cyl(0.005, 0.07, 0.3, 4, '#b8bcc4', 0, 2.55, 0));
            sp.position.set(0.42, 0, 0.05); sp.rotation.z = -0.08; g.add(sp);
        }
        if (gear.pet) {
            const pet = new THREE.Group();
            pet.add(sphere(0.16, gear.pet, 0, 0.16, 0), sphere(0.11, gear.pet, 0, 0.36, 0.08), box(0.05, 0.1, 0.05, gear.pet, -0.07, 0.48, 0.06), box(0.05, 0.1, 0.05, gear.pet, 0.07, 0.48, 0.06));
            pet.position.set(0.5, 0, -0.1); g.add(pet);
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
