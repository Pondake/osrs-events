<template>
    <div class="rounded-lg border border-default bg-elevated/70 px-3 py-2 flex flex-col gap-1" role="group" :aria-label="$t('events.replay_title')">
        <div class="flex items-center gap-1 sm:gap-2">
            <u-button
                :icon="playing ? 'i-lucide-pause' : 'i-lucide-play'"
                color="primary"
                variant="soft"
                :aria-label="playing ? $t('events.replay_pause') : $t('events.replay_play')"
                :class="hitArea"
                @click="$emit('toggle')"
            />
            <u-button
                icon="i-lucide-rotate-ccw"
                color="neutral"
                variant="ghost"
                :aria-label="$t('events.replay_restart')"
                :class="hitArea"
                @click="$emit('seek', 0)"
            />
            <u-slider
                class="flex-1 mx-1 sm:mx-2"
                :min="0"
                :max="Math.max(total, 1)"
                :step="1"
                :model-value="index"
                :aria-label="$t('events.replay_position_label')"
                @update:model-value="$emit('seek', $event)"
            />
            <u-button
                :label="`${speed}×`"
                color="neutral"
                variant="ghost"
                class="tabular-nums"
                :class="hitArea"
                :aria-label="$t('events.replay_speed', { speed })"
                @click="$emit('speed', nextSpeed)"
            />
            <u-button
                icon="i-lucide-x"
                color="neutral"
                variant="ghost"
                :aria-label="$t('events.replay_close')"
                :class="hitArea"
                @click="$emit('close')"
            />
        </div>
        <div class="flex items-center justify-between gap-2 text-xs text-muted tabular-nums">
            <span>{{ index ? $t('events.replay_position', { index, total }) : $t('events.replay_start') }}</span>
            <span v-if="when">{{ when }}</span>
        </div>
        <div v-if="people.length > 1" class="flex items-center gap-1.5 pt-1.5 mt-0.5 border-t border-default overflow-x-auto sm:flex-wrap sm:overflow-visible" role="group" :aria-label="$t('events.replay_follow')">
            <u-button
                :label="$t('events.replay_follow_all')"
                size="xs"
                :color="only.length ? 'neutral' : 'primary'"
                :variant="only.length ? 'ghost' : 'soft'"
                :aria-pressed="!only.length"
                class="shrink-0"
                :class="hitArea"
                @click="$emit('follow-all')"
            />
            <u-button
                v-for="person in people"
                :key="person.id"
                size="xs"
                :color="only.includes(person.id) ? 'primary' : 'neutral'"
                :variant="only.includes(person.id) ? 'soft' : 'ghost'"
                :aria-pressed="only.includes(person.id)"
                class="max-w-44 shrink-0"
                :class="hitArea"
                @click="$emit('follow', person.id)"
            >
                <span v-if="person.color" class="size-2.5 rounded-full shrink-0" :style="{ background: person.color }" />
                <u-avatar :src="person.avatarUrl ?? undefined" :alt="person.name" size="3xs" class="shrink-0" />
                <span class="truncate">{{ person.name }}</span>
            </u-button>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

import { REPLAY_SPEEDS } from '@/Composables/useReplay';
import { formatShort, toMoment } from '@/Support/eventTime';

const props = defineProps({
    index: { type: Number, required: true },
    total: { type: Number, required: true },
    playing: { type: Boolean, required: true },
    speed: { type: Number, required: true },
    at: { type: String, default: null },
    // Who can be followed: [{ id, name, avatarUrl, color? }].
    people: { type: Array, default: () => [] },
    only: { type: Array, default: () => [] },
});

defineEmits(['toggle', 'seek', 'speed', 'close', 'follow', 'follow-all']);

const hitArea = "relative before:absolute before:-inset-1.5 before:content-['']";

const nextSpeed = computed(() => REPLAY_SPEEDS[(REPLAY_SPEEDS.indexOf(props.speed) + 1) % REPLAY_SPEEDS.length]);

const when = computed(() => {
    const moment = toMoment(props.at);

    return moment ? formatShort(moment) : null;
});
</script>
