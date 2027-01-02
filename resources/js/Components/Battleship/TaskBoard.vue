<template>
    <section class="grid items-start gap-4 lg:grid-cols-[minmax(0,min(58%,max(30rem,100svh-13rem)))_minmax(0,1fr)] lg:gap-8" data-task-board>
        <battle-sea
            class="max-sm:-mx-4 max-sm:border-x-0"
            :size="size"
            :squares="squares"
            :selected="quick.position"
            editing
            @select="emit('select', $event)"
        />

        <div class="flex flex-col gap-4 max-lg:order-first">
            <div>
                <h2 class="text-base! font-semibold text-highlighted">{{ $t(empty ? 'battleship.setup_title' : 'battleship.setup_done') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ $t('battleship.setup_desc', { total: squares.length }) }}</p>
            </div>
            <div>
                <p class="mb-1.5 text-sm font-medium tabular-nums">{{ $t('battleship.setup_progress', { filled: squares.length - empty, total: squares.length }) }}</p>
                <u-progress :model-value="squares.length - empty" :max="squares.length" :color="empty ? 'primary' : 'success'" />
            </div>
            <div v-if="hosting" class="flex flex-wrap gap-2">
                <u-button
                    v-if="empty"
                    icon="i-lucide-dices"
                    :loading="filling"
                    :label="$t(empty === squares.length ? 'battleship.fill_random' : 'tile_list.fill_empty')"
                    @click="emit('fill')"
                />
                <u-button color="neutral" variant="outline" icon="i-lucide-list-ordered" :label="$t('battleship.tasks_open')" @click="emit('list')" />
            </div>
            <p class="text-sm text-muted">{{ $t('battleship.setup_click') }}</p>
        </div>
    </section>
</template>

<script setup>
import { computed } from 'vue';
import BattleSea from '@/Components/Battleship/BattleSea.vue';

/** The host's side of a battle that has not started: which tasks are in play. */
const props = defineProps({
    size: { type: Number, required: true },
    squares: { type: Array, required: true },
    // What useQuickFill() returned.
    quick: { type: Object, required: true },
    filling: { type: Boolean, default: false },
    // Off for an admin on somebody else's event, who only changes single tasks.
    hosting: { type: Boolean, default: true },
});

const emit = defineEmits(['select', 'fill', 'list']);

const empty = computed(() => props.squares.filter((square) => !square.label).length);
</script>
