import { tileCenter, travelPath } from './snakesLadders';

// Each lap after a snake is pushed off the line before it, alternating sides,
// so a stretch walked twice reads as two lines. In shares of a tile.
const LAP_OFFSETS = [0, 0.2, -0.2, 0.36, -0.36];

function shifter(cols) {
    const cell = 100 / cols;

    return (point, lap) => {
        const d = LAP_OFFSETS[lap % LAP_OFFSETS.length] * cell;

        return { x: point.x + d, y: point.y + d };
    };
}

/**
 * A recorded route as drawable pieces, in the 0-100 space of the board overlay.
 *
 * `legs` is what to draw: a walk over every tile in between (so it follows
 * the rows the way a piece does), then the snake or ladder ride if there was
 * one. `stops` is where rolls ended, one per spot: two rolls that end on the
 * same tile in the same lap share a stop. `lap` counts snakes taken so far;
 * `lastLap` is the one the piece is on now.
 */
export function routeGeometry(moves, cols) {
    const shifted = shifter(cols);
    const legs = [];
    const stops = [];
    let lap = 0;

    for (const move of moves) {
        const step = move.landed >= move.from ? 1 : -1;
        const walk = [];

        for (let p = move.from; ; p += step) {
            walk.push(shifted(tileCenter(p, cols), lap));
            if (p === move.landed) break;
        }

        if (walk.length > 1) {
            legs.push({ key: `${move.seq}-walk`, kind: 'walk', lap, points: walk });
        }

        if (move.jump && move.to !== move.landed) {
            const type = move.jump === 'snake' ? 'SNAKE' : 'LADDER';
            const ride = travelPath(move.landed, move.to, cols, type);
            const points = ride.length ? ride : [tileCenter(move.landed, cols), tileCenter(move.to, cols)];
            const from = lap;

            if (move.jump === 'snake') lap++;

            legs.push({ key: `${move.seq}-jump`, kind: move.jump, lap: from, points: points.map((pt, i) => shifted(pt, i === 0 ? from : lap)) });
        }

        const at = shifted(tileCenter(move.to, cols), lap);
        const shared = stops.find((stop) => stop.lap === lap && stop.position === move.to);

        if (shared) {
            shared.seqs.push(move.seq);
        } else {
            stops.push({ seq: move.seq, seqs: [move.seq], position: move.to, lap, at });
        }
    }

    const trace = legs.flatMap((leg) => leg.points);
    const lengths = [0];
    for (let i = 1; i < trace.length; i++) {
        lengths.push(lengths[i - 1] + Math.hypot(trace[i].x - trace[i - 1].x, trace[i].y - trace[i - 1].y));
    }
    const total = lengths.at(-1) || 1;

    // Where along the whole route each stop is reached, 0 to 1, so it can
    // appear when the line drawing in gets there.
    let cursor = 0;
    for (const stop of stops) {
        while (cursor < trace.length - 1 && (trace[cursor].x !== stop.at.x || trace[cursor].y !== stop.at.y)) cursor++;
        stop.reachedAt = trace.length ? lengths[cursor] / total : 0;
        cursor++;
    }

    return { legs, stops, trace, lastLap: lap, start: moves.length ? tileCenter(moves[0].from, cols) : null };
}

export function pathData(points) {
    return points.map((pt, i) => `${i === 0 ? 'M' : 'L'}${pt.x.toFixed(2)} ${pt.y.toFixed(2)}`).join(' ');
}

/**
 * The move a live update describes, in the shape the route list holds. The
 * stream does not carry the die itself; outside the clamp at the finish the
 * distance walked is the same number.
 */
export function moveFromStream(player) {
    return {
        seq: player.move_seq,
        rolled: player.last_move_landed - player.last_move_from,
        from: player.last_move_from,
        landed: player.last_move_landed,
        to: player.current_position,
        jump: player.last_move_jump,
        by: null,
        at: new Date().toISOString(),
    };
}
