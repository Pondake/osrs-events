import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { canLandOn } from '@/Support/quickFill';
import { connectionBetween, isSameRow, jumpParts, tileCenter } from '@/Support/snakesLadders';

/** How far a press travels before it is a drag rather than a click. */
const DRAG_THRESHOLD = 6;
const SCROLL_ZONE = 72;
const SCROLL_STEP = 14;

/**
 * Placing a snake or a ladder by dragging it onto the tile it leads to.
 *
 * A press that does not move picks the piece up instead: the next tile that
 * is clicked, tapped or chosen with Enter is the target. That is the way in
 * for a keyboard, and for a board that has to be scrolled to reach the tile.
 *
 * @param box    ref to the element the connector overlay is drawn on
 * @param cols   ref
 * @param total  ref
 * @param confirms ref: a target is shown first and placed by confirm(), for
 *                 a screen where a finger covers the tile it lands on
 * @param place  called with (from, type, target)
 */
export function useJumpPlacement({ box, cols, total, confirms, place }) {
    // { type, from, over, point, picking, chosen }, `point` in the overlay's 0-100 space.
    const active = ref(null);

    let press = null;
    let cursor = null;
    let frame = null;

    const canLand = (position) => active.value !== null
        && canLandOn(active.value.type, active.value.from, position, total.value);

    function track() {
        if (!active.value || !cursor || !box.value) return;

        const rect = box.value.getBoundingClientRect();
        const tile = document.elementFromPoint(cursor.x, cursor.y)?.closest('[data-tile-position]');
        const position = tile && box.value.contains(tile) ? Number(tile.dataset.tilePosition) : null;

        active.value.over = position !== null && canLand(position) ? position : null;
        active.value.point = {
            x: ((cursor.x - rect.left) / rect.width) * 100,
            y: ((cursor.y - rect.top) / rect.height) * 100,
        };
    }

    // A 9x9 board is taller than most screens, so holding a piece near an
    // edge scrolls towards the tile it is meant for.
    function scrollAtEdges() {
        frame = requestAnimationFrame(scrollAtEdges);

        if (!cursor) return;

        const direction = (at, size) => (at < SCROLL_ZONE ? -1 : at > size - SCROLL_ZONE ? 1 : 0);
        const down = direction(cursor.y, window.innerHeight);
        const scroller = box.value?.closest('[data-tile-scroller]');
        const across = scroller && scroller.scrollWidth > scroller.clientWidth ? direction(cursor.x, window.innerWidth) : 0;

        if (!down && !across) return;

        window.scrollBy({ top: down * SCROLL_STEP, behavior: 'instant' });
        scroller?.scrollBy({ left: across * SCROLL_STEP, behavior: 'instant' });
        track();
    }

    function onMove(event) {
        // A finger that moves while a piece is picked up is scrolling.
        if (active.value?.chosen || (active.value?.picking && event.pointerType !== 'mouse')) return;

        cursor = { x: event.clientX, y: event.clientY };

        if (press && Math.hypot(cursor.x - press.x, cursor.y - press.y) > DRAG_THRESHOLD) {
            active.value = { type: press.type, from: press.from, over: null, point: null, picking: false, chosen: false };
            press = null;
            frame = requestAnimationFrame(scrollAtEdges);
        }

        track();
    }

    function onUp() {
        if (active.value && !active.value.picking) {
            const { from, type, over } = active.value;

            if (over !== null && confirms.value) {
                pick(type, from);
                choose(over);

                return;
            }

            stop();
            if (over !== null) place(from, type, over);

            return;
        }

        if (press) stop();
    }

    /** The browser took the touch over, to scroll. That only ends a drag. */
    function onCancel() {
        if (!active.value?.picking) stop();
    }

    function onFocus(event) {
        const tile = event.target.closest?.('[data-tile-position]');

        if (!tile || !active.value?.picking || active.value.chosen || !event.target.matches(':focus-visible')) return;

        const position = Number(tile.dataset.tilePosition);

        active.value.over = canLand(position) ? position : null;
    }

    function onKey(event) {
        if (event.key !== 'Escape') return;

        event.stopPropagation();
        event.preventDefault();
        stop();
    }

    function listen() {
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
        window.addEventListener('pointercancel', onCancel);
        window.addEventListener('focusin', onFocus);
        window.addEventListener('keydown', onKey, true);
    }

    function stop() {
        cancelAnimationFrame(frame);
        window.removeEventListener('pointermove', onMove);
        window.removeEventListener('pointerup', onUp);
        window.removeEventListener('pointercancel', onCancel);
        window.removeEventListener('focusin', onFocus);
        window.removeEventListener('keydown', onKey, true);
        press = null;
        cursor = null;
        active.value = null;
    }

    function grab(type, from, event) {
        if (event.button !== 0) return;

        // Or the browser starts selecting text along the way.
        event.preventDefault();
        stop();
        press = { type, from, x: event.clientX, y: event.clientY };
        listen();
    }

    function pick(type, from) {
        stop();
        active.value = { type, from, over: null, point: null, picking: true, chosen: false };
        listen();
    }

    /** A click on a tile while a piece is picked up. */
    function choose(position) {
        if (!active.value?.picking || !canLand(position)) return;

        const { from, type } = active.value;

        if (confirms.value) {
            active.value = { ...active.value, over: position, point: null, chosen: true };

            return;
        }

        stop();
        place(from, type, position);
    }

    function confirm() {
        if (!active.value?.chosen) return;

        const { from, type, over } = active.value;

        stop();
        place(from, type, over);
    }

    const preview = computed(() => {
        const jump = active.value;

        if (!jump || (jump.over === null && !jump.point)) return null;

        const end = jump.over !== null ? tileCenter(jump.over, cols.value) : jump.point;
        const conn = connectionBetween(tileCenter(jump.from, cols.value), end, 100 / cols.value);

        if (!conn) return null;

        const flat = jump.over !== null && isSameRow(jump.from, jump.over, cols.value);

        return { key: 'preview', type: jump.type, from: jump.from, parts: jumpParts(jump.type, conn, flat), ends: [] };
    });

    onBeforeUnmount(stop);

    return reactive({ active, preview, grab, pick, choose, confirm, canLand, cancel: stop });
}
