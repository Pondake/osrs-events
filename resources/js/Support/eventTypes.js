import { trans } from 'laravel-vue-i18n';
import { formatBoardSize } from '@/Support/board';
import { metricKindFor, metricLabel } from '@/Support/metrics';

/**
 * Icon and label for each event type.
 *
 * Mirrors `Event::EVENT_TYPES` on the server, which is where the icons are
 * also declared for the create form. Duplicated here rather than read from the
 * shared `site.eventTypes` prop because a card renders in lists that have no
 * business reaching into page state for a label — and the icon strings must be
 * literal in source anyway, or Tailwind's icon scan never bundles them.
 */
const EVENT_TYPE_META = {
    // Lucide has no snake icon — `worm` was the stand-in and read as neither
    // a snake nor anything else recognizable. `mdi:snake` is a real,
    // filled snake glyph; pulled in `@iconify-json/mdi` for it specifically
    // (that set also has `mdi:ladder`, kept in reserve — see BoardCard.vue
    // if the mark ever needs to say "ladder" too, not just "snake").
    SNAKES_LADDERS: { icon: 'i-mdi-snake', label: 'events.type_snakes_ladders' },
    SKILL_RACE: { icon: 'i-lucide-trophy', label: 'events.type_skill_race' },
    DROP_RACE: { icon: 'i-lucide-swords', label: 'events.type_drop_race' },
    BINGO: { icon: 'i-lucide-grid-3x3', label: 'events.type_bingo' },
    BATTLESHIP: { icon: 'i-lucide-ship', label: 'events.type_battleship', beta: true },
};

/**
 * @returns {{icon: string, label: string, beta: boolean}|null} null for an unknown type, so
 * a caller renders nothing rather than an empty badge.
 */
export function eventTypeMeta(type) {
    const meta = EVENT_TYPE_META[type];

    return meta ? { icon: meta.icon, label: trans(meta.label), beta: Boolean(meta.beta) } : null;
}

export const EVENT_TYPES = Object.keys(EVENT_TYPE_META);

/** The events page, filtered on one type; BoardController::index() reads the parameter. */
export function eventsHref(type = null) {
    return type ? `/events?type=${type.toLowerCase().replaceAll('_', '-')}` : '/events';
}

/** What an event is, on one line: its type, its size or metric, and whether teams play it. */
export function eventKindLine(event) {
    const detail = event.size ? formatBoardSize(event.size)
        : event.bingo_size ? `${event.bingo_size}×${event.bingo_size}`
            : event.metric ? metricLabel(event.metric, metricKindFor(event.type)) : null;

    return [
        eventTypeMeta(event.type)?.label,
        detail,
        event.mode === 'TEAM' && event.type !== 'BATTLESHIP' ? trans('boards.team_mode') : null,
    ].filter(Boolean).join(' · ');
}
