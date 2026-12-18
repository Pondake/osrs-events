import { trans, transChoice } from 'laravel-vue-i18n';

export function toMoment(value) {
    if (!value) return null;

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

/**
 * The viewer's own clock preference, so a 12-hour locale reads "1:00 am"
 * while the rest of the wording stays en-GB like everywhere else on the site.
 */
function clock(timeZone) {
    const cycle = timeZone === 'UTC'
        ? 'h23'
        : new Intl.DateTimeFormat(undefined, { hour: 'numeric' }).resolvedOptions().hourCycle;
    const twelve = cycle === 'h11' || cycle === 'h12';

    return { hour: twelve ? 'numeric' : '2-digit', minute: '2-digit', hourCycle: cycle };
}

export function viewerTimeZone() {
    return new Intl.DateTimeFormat().resolvedOptions().timeZone;
}

/**
 * Short form for cards and headings: "19 Dec, 01:00", with the year only when
 * it is not this year.
 */
export function formatShort(date, { timeZone, now = new Date() } = {}) {
    const zone = timeZone ?? viewerTimeZone();
    const yearOf = (d) => new Intl.DateTimeFormat('en-GB', { year: 'numeric', timeZone: zone }).format(d);

    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        year: yearOf(date) === yearOf(now) ? undefined : 'numeric',
        ...clock(timeZone),
        timeZone: zone,
    }).format(date);
}

/** Long form for the popover: "Saturday 19 December 2026, 01:00". */
export function formatLong(date, { timeZone } = {}) {
    return new Intl.DateTimeFormat('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        ...clock(timeZone),
        timeZone: timeZone ?? viewerTimeZone(),
    }).format(date);
}

/** For sentences: "21 Dec 2026, 20:00" on the viewer's clock, or "… UTC" when asked for game time. */
export function formatEventMoment(value, timeZone) {
    const moment = toMoment(value);
    if (!moment) return '—';

    const text = formatShort(moment, { timeZone, now: new Date(0) });

    return timeZone === 'UTC' ? `${text} UTC` : text;
}

/** Minutes the viewer's clock is ahead of UTC at that moment (DST included). */
export function offsetMinutes(date) {
    return -date.getTimezoneOffset();
}

/** "UTC+1", "UTC−5", "UTC+5:30", "UTC". */
export function formatOffset(minutes) {
    if (minutes === 0) return 'UTC';

    const sign = minutes > 0 ? '+' : '−';
    const abs = Math.abs(minutes);
    const hours = Math.floor(abs / 60);
    const rest = abs % 60;

    return `UTC${sign}${hours}${rest ? `:${String(rest).padStart(2, '0')}` : ''}`;
}

/** "1 hour ahead of game time", "5 hours 30 minutes behind game time", "the same as game time". */
export function describeDifference(minutes) {
    if (minutes === 0) return trans('time.same_as_game');

    const abs = Math.abs(minutes);
    const hours = Math.floor(abs / 60);
    const rest = abs % 60;

    const parts = [];
    if (hours) parts.push(transChoice('time.hours', hours, { count: hours }));
    if (rest) parts.push(transChoice('time.minutes', rest, { count: rest }));

    return trans(minutes > 0 ? 'time.ahead_of_game' : 'time.behind_game', { amount: parts.join(' ') });
}

/**
 * A translated sentence cut around one placeholder, so a component can put
 * markup where the value goes: ["Until ", ""] for "Until :date".
 */
export function splitAround(key, placeholder) {
    const marker = '\u0000';

    return trans(key, { [placeholder]: marker }).split(marker);
}
