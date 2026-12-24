import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { clampToSea, isPlaced, placementProblem, randomFleet, turnedPosition } from '@/Support/battleship';

const copy = (ships) => ships.map((ship) => ({ ...ship }));

export const shipName = (name) => trans(`battleship.ship_${name.toLowerCase()}`);

/** "Sloop, Skiff and Raft" */
export function shipNames(ships) {
    const names = ships.map((ship) => shipName(ship.name));
    const last = names.pop();

    return names.length ? trans('battleship.ships_and', { a: names.join(', '), b: last }) : last;
}

/**
 * A fleet being placed: every move is checked, says why when it cannot be
 * made, and can be undone. `onChange` hears about the ones that went through.
 */
export function useFleet({ size, onChange = () => {} }) {
    const ships = ref([]);
    const picked = ref(null);
    const problem = ref('');
    const history = ref([]);

    const pickedShip = computed(() => ships.value.find((ship) => ship.name === picked.value) ?? null);
    const missing = computed(() => ships.value.filter((ship) => !isPlaced(ship)));

    function load(fleet) {
        ships.value = copy(fleet);
    }

    function explain(ship, issue) {
        return trans(`battleship.no_room_${issue.key}`, {
            ship: shipName(ship.name),
            other: issue.other ? shipName(issue.other) : '',
        });
    }

    function commit(next) {
        history.value = [...history.value.slice(-39), copy(ships.value)];
        ships.value = next;
        problem.value = '';
        onChange();
    }

    const replace = (ship) => commit(ships.value.map((s) => (s.name === ship.name ? ship : s)));

    function pick(name) {
        picked.value = name;
        problem.value = '';
    }

    function place(name, x, y) {
        const ship = ships.value.find((s) => s.name === name);
        const issue = placementProblem(ships.value, ship, x, y, size());
        picked.value = name;

        if (issue) {
            problem.value = explain(ship, issue);

            return false;
        }

        replace({ ...ship, position: x + y * size() });

        return true;
    }

    /** Dropping or tapping near the edge puts the ship at the nearest square it fits. */
    function placeNear(name, x, y) {
        const ship = ships.value.find((s) => s.name === name);

        return place(name, ...clampToSea(ship, x, y, size()));
    }

    function move(name, dx, dy) {
        const { position } = ships.value.find((s) => s.name === name);

        return place(name, (position % size()) + dx, Math.floor(position / size()) + dy);
    }

    function canMove(ship, dx, dy) {
        return !placementProblem(ships.value, ship, (ship.position % size()) + dx, Math.floor(ship.position / size()) + dy, size());
    }

    function turn(name) {
        const ship = ships.value.find((s) => s.name === name);
        picked.value = name;

        if (!isPlaced(ship)) {
            replace({ ...ship, vertical: !ship.vertical });

            return true;
        }

        const position = turnedPosition(ships.value, ship, size());

        if (position === null) {
            problem.value = explain(ship, { key: 'rotate' });

            return false;
        }

        replace({ ...ship, vertical: !ship.vertical, position });

        return true;
    }

    function takeOff(name) {
        replace({ ...ships.value.find((s) => s.name === name), position: null });
        picked.value = null;
    }

    function clear() {
        commit(ships.value.map((ship) => ({ ...ship, position: null })));
        picked.value = null;
    }

    function shuffle() {
        commit(randomFleet(ships.value, size()));
        picked.value = null;
    }

    function undo() {
        if (!history.value.length) return;

        ships.value = history.value.at(-1);
        history.value = history.value.slice(0, -1);
        picked.value = null;
        problem.value = '';
        onChange();
    }

    return {
        ships, picked, pickedShip, problem, history, missing,
        load, explain, pick, place, placeNear, move, canMove, turn, takeOff, clear, shuffle, undo,
    };
}
