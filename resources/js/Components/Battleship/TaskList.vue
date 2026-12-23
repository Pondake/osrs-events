<template>
    <div class="flex min-h-0 flex-col" data-task-list>
        <div class="flex shrink-0 items-center gap-3">
            <h2 class="shrink-0 text-base! font-semibold text-highlighted">{{ $t(canFire ? 'battleship.list_title' : 'battleship.list_title_watch') }}</h2>
            <u-input
                v-model="search"
                type="search"
                icon="i-lucide-search"
                size="sm"
                class="ml-auto w-full max-w-52"
                :placeholder="$t('battleship.list_search')"
                :aria-label="$t('battleship.list_search')"
            />
        </div>

        <div class="mt-3 min-h-0 flex-1 overflow-y-auto max-lg:max-h-96" tabindex="0" :aria-label="$t('battleship.list_title_watch')">
            <template v-for="group in groups" :key="group.key">
                <h3 v-if="group.title" class="py-1 text-xs! font-semibold" :class="group.key === 'near' ? 'text-primary' : 'text-muted'">{{ group.title }}</h3>
                <ul>
                    <li v-for="row in group.rows" :key="row.position">
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-3 rounded-sm px-2 py-1 text-left text-sm hover:bg-elevated focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary"
                            :data-task="row.name"
                            @click="emit('select', row.position)"
                            @pointerenter="emit('hover', row.position)"
                            @pointerleave="emit('hover', null)"
                        >
                            <img v-if="row.iconUrl" :src="row.iconUrl" alt="" loading="lazy" class="size-7 shrink-0 object-contain [image-rendering:pixelated]" />
                            <u-icon v-else name="i-lucide-scroll-text" class="mx-1 size-5 shrink-0 text-muted" />
                            <span class="min-w-0 flex-1 truncate">{{ row.label ?? $t('battleship.square_empty') }}</span>
                            <span v-if="row.requiredCount > 1" class="shrink-0 text-xs text-muted tabular-nums">{{ row.done }}/{{ row.requiredCount }}</span>
                            <b class="w-7 shrink-0 text-right tabular-nums text-muted">{{ row.name }}</b>
                        </button>
                    </li>
                </ul>
            </template>
            <p v-if="!groups.length" class="py-6 text-sm text-muted">{{ $t(search ? 'battleship.list_none' : 'battleship.list_done') }}</p>
        </div>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { coordinate } from '@/Support/battleship';

const props = defineProps({
    // The squares this team can still fire at, or all of them for a spectator.
    squares: { type: Array, required: true },
    size: { type: Number, required: true },
    near: { type: Set, default: () => new Set() },
    progress: { type: Object, default: () => ({}) },
    canFire: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'hover']);

const search = ref('');

const groups = computed(() => {
    const words = search.value.trim().toLowerCase();
    const rows = props.squares
        .map((square) => ({ ...square, name: coordinate(square.position, props.size), done: props.progress[square.position] ?? 0 }))
        .filter((row) => !words || row.label?.toLowerCase().includes(words) || row.name.toLowerCase() === words)
        // What the team already started on comes first.
        .sort((a, b) => (b.done > 0) - (a.done > 0) || (a.label ?? '').localeCompare(b.label ?? ''));
    const near = rows.filter((row) => props.near.has(row.position));
    const rest = rows.filter((row) => !props.near.has(row.position));

    return [
        { key: 'near', title: trans('battleship.list_near'), rows: near },
        { key: 'rest', title: near.length ? trans('battleship.list_rest') : '', rows: rest },
    ].filter((group) => group.rows.length);
});
</script>
