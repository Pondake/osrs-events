<template>
    <span v-if="!moment">{{ $t('boards.no_dates') }}</span>
    <client-only v-else>
        <u-popover
            v-model:open="open"
            mode="hover"
            :open-delay="150"
            :close-delay="100"
            :content="{ side: 'top', sideOffset: 6 }"
            :ui="{ content: 'z-[60] max-w-[calc(100vw-1rem)] px-3 py-2' }"
        >
            <time
                :datetime="moment.toISOString()"
                tabindex="0"
                class="underline decoration-dotted decoration-1 underline-offset-2 cursor-help rounded-sm focus-visible:outline-2 focus-visible:outline-primary"
                @click="toggle"
                @focus="open = true"
                @blur="open = false"
            >{{ text }}</time>

            <template #content>
                <div class="text-sm">
                    <p class="font-semibold text-highlighted">{{ headline }}</p>
                    <p class="mt-1.5 text-xs text-muted tabular-nums">{{ gameLine }}</p>
                </div>
            </template>
        </u-popover>

        <template #fallback>
            <time :datetime="moment.toISOString()">{{ fallbackText }}</time>
        </template>
    </client-only>
</template>

<script setup>
import { computed, ref } from 'vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import { relativeTime } from '@/Support/board';
import { trans } from 'laravel-vue-i18n';
import { formatOffset, formatShort, offsetMinutes, toMoment, formatWeekday } from '@/Support/eventTime';

const props = defineProps({
    at: { type: String, default: null },
    relative: { type: Boolean, default: false },
    capitalise: { type: Boolean, default: false },
    // Day and month only; the time moves to the hover card.
    dateOnly: { type: Boolean, default: false },
});

const open = ref(false);

const moment = computed(() => toMoment(props.at));

// Says what the trigger does not: the date behind a countdown, or the countdown behind a date.
const headline = computed(() => (props.relative || props.dateOnly
    ? `${formatWeekday(moment.value)} ${formatShort(moment.value)}`
    : `${formatWeekday(moment.value)}, ${relativeTime(moment.value)}`));

const gameLine = computed(() => {
    const offset = offsetMinutes(moment.value);

    return trans('time.game_line', {
        time: formatShort(moment.value, { timeZone: 'UTC' }),
        yours: offset === 0 ? trans('time.same_clock') : trans('time.your_offset', { offset: formatOffset(offset) }),
    });
});

function cased(value) {
    return props.capitalise ? value.charAt(0).toUpperCase() + value.slice(1) : value;
}

const text = computed(() => cased(props.relative ? relativeTime(moment.value) : formatShort(moment.value, { time: !props.dateOnly })));

// The server cannot know the viewer's zone, so until mount the page says game time outright.
const fallbackText = computed(() => cased(props.relative
    ? relativeTime(moment.value)
    : props.dateOnly
        ? formatShort(moment.value, { timeZone: 'UTC', time: false })
        : `${formatShort(moment.value, { timeZone: 'UTC' })} UTC`));

// Hover cards ignore touch; a tap opens it, except inside a link where the tap navigates.
function toggle(event) {
    if (event.currentTarget.closest('a')) return;

    open.value = !open.value;
}
</script>
