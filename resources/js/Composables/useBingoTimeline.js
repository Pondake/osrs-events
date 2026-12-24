import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

import { linesFor } from '@/Support/bingoLines';
import { useReplay } from '@/Composables/useReplay';

/**
 * Every approved claim on a bingo card in the order it was made, and the two
 * things built on it: the claim order of one competitor, and the replay of a
 * finished card.
 */
export function useBingoTimeline({ props, card, squares, winLines, onReplayEnd = null }) {
    const timeline = ref(null);
    const waiting = [];
    let requested = false;

    watch(() => props.timeline, (value) => {
        if (value) timeline.value = value;
    });

    function loadTimeline(then = null) {
        if (timeline.value) {
            then?.();

            return;
        }

        if (then) waiting.push(then);
        if (requested) return;

        requested = true;
        router.reload({
            only: ['timeline'],
            preserveUrl: true,
            onSuccess: () => {
                timeline.value = props.timeline ?? [];
                waiting.splice(0).forEach((fn) => fn());
            },
            onError: (errors) => {
                requested = false;
                console.error(errors);
            },
        });
    }

    // Claim order: a hovered row previews, a clicked one stays until closed.
    const hoveredRowId = ref(null);
    const pinnedRowId = ref(null);
    const highlightPosition = ref(null);

    watch([hoveredRowId, pinnedRowId], () => {
        if (hoveredRowId.value || pinnedRowId.value) loadTimeline();
    });

    const claimsOf = (id) => (id ? (timeline.value ?? []).filter((claim) => claim.competitor === id) : []);
    const pinnedClaims = computed(() => claimsOf(pinnedRowId.value));

    // Shared shape of a replay and of the live card, so the grid has one thing to read.
    const replayHolders = ref({});
    const freshPosition = ref(null);
    const replayRows = ref([]);

    const replay = useReplay({
        stepMs: 900,
        keyOf: (claim) => claim.competitor,
        onStep: (step, count) => {
            applyReplay(count);
            freshPosition.value = step.position;
        },
        onSeek: (count) => {
            applyReplay(count);
            freshPosition.value = null;
        },
        onEnd: onReplayEnd,
    });

    const orderByPosition = computed(() => {
        if (replay.active.value) return new Map();

        return new Map(claimsOf(hoveredRowId.value ?? pinnedRowId.value).map((claim, i) => [claim.position, i + 1]));
    });

    function applyReplay(count) {
        const claims = replay.steps.value.slice(0, count);
        const holders = {};

        for (const claim of claims) {
            holders[claim.position] ??= { holders: [], total: 0 };
            const entry = holders[claim.position];
            if (entry.holders.length < 3) entry.holders.push({ name: claim.name, avatarUrl: claim.avatarUrl });
            entry.total++;
        }

        replayHolders.value = holders;

        // Everyone stays in the standings while only some are followed on the card.
        const reached = claims.at(-1)?.order ?? -1;
        replayRows.value = standingsAfter(replay.all.value.filter((claim) => claim.order <= reached));
    }

    // The same scoring as BingoService::score(), over the claims replayed so far.
    function standingsAfter(claims) {
        const points = new Map(squares.value.map((square) => [square.position, square.points ?? 1]));
        const wildcards = squares.value.filter((square) => square.isWildcard).map((square) => square.position);
        const lines = linesFor(card.value.size, winLines.value);
        const byCompetitor = new Map();

        for (const claim of claims) {
            if (!claim.competitor) continue;
            if (!byCompetitor.has(claim.competitor)) byCompetitor.set(claim.competitor, { claim, positions: new Set(wildcards) });
            byCompetitor.get(claim.competitor).positions.add(claim.position);
        }

        return [...byCompetitor.entries()]
            .map(([id, { claim, positions }]) => {
                const done = lines.filter((line) => line.every((p) => positions.has(p))).length;
                const tiles = [...positions].reduce((sum, p) => sum + (points.get(p) ?? 1), 0);

                return {
                    id,
                    name: claim.name,
                    avatarUrl: claim.avatarUrl,
                    squares: positions.size,
                    lines: done,
                    points: tiles + done * (card.value.lineBonus ?? 0),
                    won: false,
                };
            })
            .sort((a, b) => b.points - a.points || b.lines - a.lines || b.squares - a.squares);
    }

    function startReplay() {
        pinnedRowId.value = null;
        loadTimeline(() => replay.start(timeline.value));
    }

    return {
        timeline,
        hoveredRowId,
        pinnedRowId,
        highlightPosition,
        pinnedClaims,
        orderByPosition,
        replay,
        replayHolders,
        replayRows,
        freshPosition,
        startReplay,
    };
}
