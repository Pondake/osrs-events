import { mkLib } from './lib.js';
import { mkItems } from './art-items.js';

/** ?item=dragon draws the object with its shadow on nothing. */
export default async function (THREE, w, h) {
    const q = new URLSearchParams(location.search);
    const L = mkLib(THREE);
    const scene = new THREE.Scene();
    const item = new THREE.Group().add(mkItems(THREE, L)[q.get('item')]());
    const { min, max } = new THREE.Box3().setFromObject(item);
    // The picture is square, so nothing may stick out of the middle.
    item.scale.setScalar(Math.min(1, 2.45 / max.y, 1.85 / Math.max(max.x, -min.x)));
    const catcher = new THREE.Mesh(new THREE.PlaneGeometry(30, 20), new THREE.ShadowMaterial({ opacity: 0.42 }));
    catcher.rotation.x = -Math.PI / 2; catcher.receiveShadow = true;
    scene.add(item, catcher);
    L.lights(scene, { key: [4, 9, 6], size: 6 });
    const camera = new THREE.PerspectiveCamera(26, w / h, 0.1, 60);
    camera.position.set(0, 2.5, 8.2);
    camera.lookAt(0, 1.18, 0);
    return { scene, camera };
}
