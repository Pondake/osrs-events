/**
 * The geometry of a sea, without anything that draws it.
 *
 * A ship is `{ name, length, position, vertical }`; `position` is its top-left
 * square, or null while it is still off the sea. BattleshipService holds the
 * same rules and has the last word.
 */
export const coordinate = (position, size) => String.fromCharCode(65 + (position % size)) + (Math.floor(position / size) + 1);

export const isPlaced = (ship) => ship.position !== null && ship.position !== undefined;

export const spanOf = (ship) => ({ width: ship.vertical ? 1 : ship.length, height: ship.vertical ? ship.length : 1 });

export function cellsOf(ship, size) {
    if (!isPlaced(ship)) return [];

    return Array.from({ length: ship.length }, (_, i) => ship.position + i * (ship.vertical ? size : 1));
}

/** Percentages, so a ship lies right on a sea of any width. */
export function boxOf(ship, size) {
    const { width, height } = spanOf(ship);

    return {
        left: `${((ship.position % size) / size) * 100}%`,
        top: `${(Math.floor(ship.position / size) / size) * 100}%`,
        width: `${(width / size) * 100}%`,
        height: `${(height / size) * 100}%`,
    };
}

/** Why a ship cannot lie there: `{ key: 'off' }`, `{ key: 'overlap', other }`, or null when it can. */
export function placementProblem(fleet, ship, x, y, size, vertical = ship.vertical) {
    const { width, height } = spanOf({ ...ship, vertical });

    if (x < 0 || y < 0 || x + width > size || y + height > size) return { key: 'off' };

    const cells = cellsOf({ ...ship, vertical, position: x + y * size }, size);
    const other = fleet.find((s) => s.name !== ship.name && cellsOf(s, size).some((cell) => cells.includes(cell)));

    return other ? { key: 'overlap', other: other.name } : null;
}

/** The nearest square from which the whole ship still fits on the sea. */
export function clampToSea(ship, x, y, size) {
    const { width, height } = spanOf(ship);

    return [Math.max(0, Math.min(size - width, x)), Math.max(0, Math.min(size - height, y))];
}

/** Where a placed ship can lie once turned, as close by as possible. */
export function turnedPosition(fleet, ship, size) {
    const x = ship.position % size;
    const y = Math.floor(ship.position / size);
    const shifts = [];

    for (let dx = 1 - ship.length; dx < ship.length; dx++) {
        for (let dy = 1 - ship.length; dy < ship.length; dy++) shifts.push([dx, dy]);
    }

    shifts.sort((a, b) => Math.abs(a[0]) + Math.abs(a[1]) - Math.abs(b[0]) - Math.abs(b[1]));

    const shift = shifts.find(([dx, dy]) => !placementProblem(fleet, ship, x + dx, y + dy, size, !ship.vertical));

    return shift ? x + shift[0] + (y + shift[1]) * size : null;
}

const pick = (list, random) => list[Math.floor(random() * list.length)];

export function randomFleet(fleet, size, random = Math.random) {
    for (;;) {
        const placed = [];

        for (const ship of fleet) {
            const over = new Map();

            for (const vertical of [false, true]) {
                for (let position = 0; position < size * size; position++) {
                    if (!placementProblem(placed, ship, position % size, Math.floor(position / size), size, vertical)) {
                        const option = { ...ship, position, vertical };

                        for (const cell of cellsOf(option, size)) over.set(cell, [...(over.get(cell) ?? []), option]);
                    }
                }
            }

            if (!over.size) break;

            // A square first, then a ship over it, see BattleshipService::completeFleet().
            const options = pick([...over.values()], random);
            placed.push(pick(options, random));
        }

        if (placed.length === fleet.length) return placed;
    }
}

/** Open squares beside a hit on a ship that is still afloat. */
export function squaresNearHits(hits, sunkCells, fired, size) {
    const near = new Set();

    for (const position of hits) {
        if (sunkCells.has(position)) continue;

        const x = position % size;
        const y = Math.floor(position / size);

        for (const [nx, ny] of [[x + 1, y], [x - 1, y], [x, y + 1], [x, y - 1]]) {
            const cell = nx + ny * size;

            if (nx >= 0 && ny >= 0 && nx < size && ny < size && !fired.has(cell)) near.add(cell);
        }
    }

    return near;
}

/** Newest first, with the shot that finished a ship naming that ship. */
export function shotLog(battle) {
    const sankAt = new Map();

    for (const team of battle.teams) {
        for (const ship of team.ships.filter((s) => s.sunk)) {
            const cells = cellsOf(ship, battle.size);
            const last = battle.shots
                .filter((shot) => shot.teamId !== team.id && shot.result === 'HIT' && cells.includes(shot.position))
                .sort((a, b) => a.at.localeCompare(b.at))
                .at(-1);

            if (last) sankAt.set(last, ship.name);
        }
    }

    return battle.shots
        .map((shot) => ({ ...shot, sank: sankAt.get(shot) ?? null }))
        .sort((a, b) => b.at.localeCompare(a.at));
}

/** null when the link will do, otherwise the message to show. */
export function proofProblem(value) {
    const link = value.trim();

    if (!link) return 'battleship.claim_proof_required';

    try {
        const url = new URL(link);

        return ['http:', 'https:'].includes(url.protocol) && url.hostname.includes('.') ? null : 'battleship.claim_proof_invalid';
    } catch {
        return 'battleship.claim_proof_invalid';
    }
}

/** Enemy waters halfway through a battle, for a picture of what an event looks like. */
export const BATTLE_EXAMPLE = {
    size: 8,
    flag: '#2d6cc0',
    ships: [{ name: 'SLOOP', length: 4, position: 10, vertical: false }],
    shots: [
        ...[10, 11, 12, 13, 38].map((position) => ({ position, result: 'HIT' })),
        ...[6, 24, 35, 45, 57].map((position) => ({ position, result: 'MISS' })),
    ],
};
