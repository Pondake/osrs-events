/**
 * Light and shadow of the campfire on /supporters, and the way back from it. Places are [x, z] on the
 * ground with the fire at [0, 0], z towards the viewer.
 */

// How much of the ground's depth is seen: the sine of TILT in tools/formats/supporters.js.
const DEPTH = 0.408;

/** How much firelight reaches somebody, 0 to 1: less further away, and little in somebody else's shadow. */
export function firelight(at, everybody) {
    const distance = Math.hypot(...at);
    const shaded = everybody.some(([x, z]) => {
        const along = (x * at[0] + z * at[1]) / distance;
        const beside = Math.abs(x * at[1] - z * at[0]) / distance;

        return along > 0.5 && along < distance - 0.5 && beside < 0.55;
    });

    return +(Math.max(0.35, 1.1 - distance * 0.08) * (shaded ? 0.35 : 1)).toFixed(2);
}

/** Lays a picture of somebody down on the ground, pointing away from the fire. */
export function shadowMatrix([x, z]) {
    const distance = Math.hypot(x, z);
    const [dx, dz] = [x / distance, z / distance];
    const length = Math.min(1.15, 0.6 + distance * 0.08);
    const values = [-dz, dx * DEPTH, -dx * length, -dz * DEPTH * length, 0, 0];

    return `matrix(${values.map((value) => +value.toFixed(3)).join(', ')})`;
}

/** A step back from the fire as a CSS translate, for a picture of `width` by `height`. */
export function stepBack([x, z], [width, height], step = 0.9) {
    const distance = Math.hypot(x, z);

    return [(x / distance) * step / width, ((z / distance) * step * DEPTH) / height]
        .map((part) => `${+(part * 100).toFixed(1)}%`)
        .join(', ');
}
