<template>
    <span v-if="!moment">{{ $t('boards.no_dates') }}</span>
    <client-only v-else>
        <u-popover
            v-model:open="open"
            mode="hover"
            :open-delay="150"
            :close-delay="100"
            :content="{ side: 'top', sideOffset: 6 }"
            :ui="{ content: 'z-[60] w-[min(20rem,calc(100vw-1rem))] p-3' }"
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
                    <p class="font-semibold text-highlighted">{{ formatLong(moment) }}</p>
                    <p class="text-xs text-muted">{{ relativeTime(moment) }}</p>

                    <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 mt-3">
                        <dt class="text-muted">{{ $t('time.your_time') }}</dt>
                        <dd>
                            <span class="tabular-nums">{{ formatShort(moment) }}</span>
                            <span class="block text-xs text-muted">{{ zone }} · {{ formatOffset(offset) }}</span>
                        </dd>
                        <dt class="text-muted">{{ $t('time.game_time') }}</dt>
                        <dd class="tabular-nums">{{ formatShort(moment, { timeZone: 'UTC' }) }} UTC</dd>
                    </dl>

                    <p class="mt-2 text-xs text-muted">{{ describeDifference(offset) }}</p>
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
import { describeDifference, formatLong, formatOffset, formatShort, offsetMinutes, toMoment, viewerTimeZone } from '@/Support/eventTime';

const props = defineProps({
    at: { type: String, default: null },
    relative: { type: Boolean, default: false },
    capitalise: { type: Boolean, default: false },
});

const open = ref(false);

const moment = computed(() => toMoment(props.at));

const zone = computed(() => viewerTimeZone());
const offset = computed(() => offsetMinutes(moment.value));

function cased(value) {
    return props.capitalise ? value.charAt(0).toUpperCase() + value.slice(1) : value;
}

const text = computed(() => cased(props.relative ? relativeTime(moment.value) : formatShort(moment.value)));

// The server cannot know the viewer's zone, so until mount the page says game time outright.
const fallbackText = computed(() => cased(props.relative
    ? relativeTime(moment.value)
    : `${formatShort(moment.value, { timeZone: 'UTC' })} UTC`));

// Hover cards ignore touch; a tap opens it, except inside a link where the tap navigates.
function toggle(event) {
    if (event.currentTarget.closest('a')) return;

    open.value = !open.value;
}
</script>
