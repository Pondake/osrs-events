import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { xsrfHeader } from '@/Support/csrf';
import { openEnd } from '@/Support/board';
import { isEmptyDraft, nextEmptyPosition, shapes } from '@/Support/quickFill';

const NAMES = { board: 'board.tile', bingo: 'bingo.square_number', battleship: 'battleship.task_n' };

/**
 * The state behind quick fill: which tile is open, and saving it.
 *
 * Saves show on the board at once and are sent one after another, so typing
 * through a whole board never waits for the server and never arrives out of
 * order.
 *
 * @param kind     'board', 'bingo' or 'battleship', see Support/quickFill
 * @param eventId  getter
 * @param records  the page's own list of tiles or squares, written to directly
 * @param total    getter: how many positions the grid has
 * @param reload   the props that depend on the tiles, refetched on close
 * @param base     getter: the address saves go to, for an admin who is not a host
 * @param name     names a position, where its number says too little
 * @param locked   records this account cannot see, so "next empty" passes them by
 */
export function useQuickFill({ kind, eventId, records, total, reload, base = () => `/events/${eventId()}`, locked = () => false, name = (at) => trans(NAMES[kind], { n: at + 1 }) }) {
    const shape = shapes[kind];
    const position = ref(null);
    const revision = ref(0);
    // Set by the panel, which holds the draft.
    const unsaved = ref(false);
    // Asked to close with a change that is not saved: the panel asks what to do.
    const leaving = ref(false);

    let queue = Promise.resolve();
    let dirty = false;

    const recordAt = (at) => records.value.find((record) => record.position === at)
        ?? { id: null, position: at, type: 'NORMAL' };

    const draftAt = (at) => shape.read(recordAt(at));
    const endAt = (at) => (kind === 'board' ? openEnd(recordAt(at), total()) : null);
    const isEmptyAt = (at) => isEmptyDraft(draftAt(at)) && !endAt(at) && !locked(recordAt(at));

    function put(record) {
        const known = records.value.some((existing) => existing.position === record.position);

        records.value = known
            ? records.value.map((existing) => (existing.position === record.position ? record : existing))
            : [...records.value, record];
    }

    async function send(record, draft) {
        const [method, url] = kind === 'board'
            ? ['POST', `${base()}/tiles`]
            : ['PATCH', `${base()}/${kind}/squares/${record.id}`];

        const response = await fetch(url, {
            method,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...xsrfHeader() },
            body: JSON.stringify(shape.body(record, draft)),
        });

        if (!response.ok) throw new Error(`saving position ${record.position} failed: ${response.status}`);

        return response.json();
    }

    async function toast(options) {
        const { useToast } = await import('@nuxt/ui/composables/useToast');

        useToast().add(options);
    }

    function save(at, draft, { undoable = true } = {}) {
        const record = recordAt(at);
        const before = shape.read(record);

        put(shape.write(record, draft));
        dirty = true;

        queue = queue.then(async () => {
            try {
                const { id } = await send(record, draft);
                const current = recordAt(at);

                if (current.id !== id) put({ ...current, id });
            } catch (error) {
                console.error(error);
                put(shape.write(recordAt(at), before));
                revision.value++;
                toast({ id: 'quick-fill-error', color: 'error', title: trans('tile_editor.quick_save_failed', { name: name(at) }) });
            }
        });

        if (undoable && !isEmptyDraft(before)) {
            toast({
                id: 'quick-fill-undo',
                color: 'neutral',
                title: trans(isEmptyDraft(draft) ? 'tile_editor.quick_cleared' : 'tile_editor.quick_replaced', { name: name(at) }),
                actions: [{
                    label: trans('common.undo'),
                    color: 'neutral',
                    variant: 'outline',
                    onClick: () => {
                        save(at, before, { undoable: false });
                        revision.value++;
                    },
                }],
            });
        }
    }

    function open(at) {
        position.value = at;
    }

    function close({ force = false } = {}) {
        if (unsaved.value && !force) {
            leaving.value = true;

            return;
        }

        leaving.value = false;
        position.value = null;

        if (!dirty) return;

        dirty = false;
        queue.then(() => router.reload({ only: reload }));
    }

    const nextEmpty = () => nextEmptyPosition(position.value, total(), isEmptyAt);

    return reactive({ kind, position, revision, unsaved, leaving, open, close, save, draftAt, endAt, nameOf: name, nextEmpty, base, total });
}
