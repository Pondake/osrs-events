<template>
    <!-- SSR: `u-popover` and `u-calendar` both reach @nuxt/ui's `#imports`
         barrel (docs/ssr-gotchas.md #6). Safe only because this is reached
         through BoardSettingsModal, which every page loads inside
         <client-only>. Do not render it from a server-rendered page. -->
    <div class="flex flex-col gap-2">
        <u-popover v-model:open="open">
            <u-button
                color="neutral"
                variant="outline"
                icon="i-lucide-calendar"
                class="w-full justify-start font-normal"
                :class="hasError ? 'ring ring-error' : ''"
            >
                <span v-if="label" class="truncate">{{ label }}</span>
                <span v-else class="text-dimmed">{{ $t('admin.date_range_placeholder') }}</span>
                <span v-if="duration" class="ms-auto shrink-0 ps-3 text-xs text-muted">{{ duration }}</span>
            </u-button>

            <template #content>
                <div class="p-2">
                    <u-calendar
                        v-model="range"
                        range
                        :ui="{ cellTrigger: CELL }"
                        class="p-2"
                    />
                    <p v-if="duration" class="px-2 pb-1 text-xs text-muted text-center">{{ duration }}</p>
                </div>
            </template>
        </u-popover>

        <div class="grid grid-cols-2 gap-2">
            <label class="flex flex-col gap-1 text-xs text-muted">
                {{ $t('admin.date_range_start_time') }}
                <u-input
                    type="time"
                    :model-value="startTime"
                    :disabled="!startDay"
                    class="w-full"
                    @update:model-value="setTime('start', $event)"
                />
            </label>
            <label class="flex flex-col gap-1 text-xs text-muted">
                {{ $t('admin.date_range_end_time') }}
                <u-input
                    type="time"
                    :model-value="endTime"
                    :disabled="!endDay"
                    class="w-full"
                    @update:model-value="setTime('end', $event)"
                />
            </label>
        </div>

        <p v-if="zoneHint" class="text-xs text-muted">{{ zoneHint }}</p>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { CalendarDate } from '@internationalized/date';
import { trans, transChoice } from 'laravel-vue-i18n';
import { formatOffset, formatShort, offsetMinutes, toMoment, viewerTimeZone } from '@/Support/eventTime';

const props = defineProps({
    // ISO moments (or empty): what the form posts and the server stores.
    start: { type: String, default: '' },
    end: { type: String, default: '' },
    hasError: { type: Boolean, default: false },
});

const emit = defineEmits(['update:start', 'update:end']);

const open = ref(false);

// The ends stay solid and the days between drop to a tint, so a fortnight
// reads as one span. Spelled out in full because Tailwind scans source text.
const CELL = [
    'data-selected:bg-primary/15 data-selected:text-highlighted data-selected:rounded-none',
    'data-selection-start:bg-primary data-selection-start:text-inverted data-selection-start:rounded-full',
    'data-selection-end:bg-primary data-selection-end:text-inverted data-selection-end:rounded-full',
].join(' ');

const DEFAULT_TIME = { start: '00:00', end: '23:59' };

const pad = (n) => String(n).padStart(2, '0');

const startMoment = computed(() => toMoment(props.start));
const endMoment = computed(() => toMoment(props.end));

// The host picks days and times on their own clock; the calendar works in local days.
function localDay(date) {
    return date ? new CalendarDate(date.getFullYear(), date.getMonth() + 1, date.getDate()) : undefined;
}

function localTime(date) {
    return date ? `${pad(date.getHours())}:${pad(date.getMinutes())}` : '';
}

function combine(day, time) {
    const [hours, minutes] = (time || '00:00').split(':').map(Number);

    return new Date(day.year, day.month - 1, day.day, hours, minutes).toISOString();
}

const startDay = computed(() => localDay(startMoment.value));
const endDay = computed(() => localDay(endMoment.value));
const startTime = computed(() => localTime(startMoment.value));
const endTime = computed(() => localTime(endMoment.value));

const range = computed({
    get: () => ({ start: startDay.value, end: endDay.value }),
    set: (value) => {
        emit('update:start', value?.start ? combine(value.start, startTime.value || DEFAULT_TIME.start) : '');
        emit('update:end', value?.end ? combine(value.end, endTime.value || DEFAULT_TIME.end) : '');

        // Only once both ends exist: the first click of a range sets the start alone.
        if (value?.start && value?.end) {
            open.value = false;
        }
    },
});

function setTime(edge, time) {
    const day = edge === 'start' ? startDay.value : endDay.value;
    if (!day || !time) return;

    emit(`update:${edge}`, combine(day, time));
}

const dayFormatter = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });

const label = computed(() => {
    if (!startMoment.value) return null;

    const from = dayFormatter.format(startMoment.value);

    return endMoment.value ? `${from} – ${dayFormatter.format(endMoment.value)}` : from;
});

const duration = computed(() => {
    if (!startDay.value || !endDay.value) return null;

    const days = Math.round((endDay.value.toDate('UTC') - startDay.value.toDate('UTC')) / 86400000) + 1;

    return transChoice('admin.date_range_days', days, { count: days });
});

// The comparison a host needs before posting the event in a clan chat.
const zoneHint = computed(() => {
    if (!startMoment.value || !endMoment.value) return null;

    return trans('admin.date_range_zone_hint', {
        zone: `${viewerTimeZone()}, ${formatOffset(offsetMinutes(startMoment.value))}`,
        start: formatShort(startMoment.value, { timeZone: 'UTC' }),
        end: formatShort(endMoment.value, { timeZone: 'UTC' }),
    });
});
</script>
