<template>
    <div class="space-y-4">
        <div class="grid grid-cols-1 items-stretch gap-2 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] sm:gap-4">
            <template v-for="(team, i) in [assigned[0] ?? null, assigned[1] ?? null]" :key="i">
                <span v-if="i" class="osrs-game-font self-center text-center text-muted" aria-hidden="true">{{ $t('battleship.versus') }}</span>
                <div
                    class="flex min-h-24 flex-col justify-center gap-2 rounded-lg p-3 ring"
                    :class="team ? 'bg-primary/5 ring-primary' : 'ring-default'"
                    :data-team-place="i + 1"
                >
                    <p class="text-xs font-medium text-muted">{{ $t('battleship.team_number', { n: i + 1 }) }}</p>
                    <div v-if="team" class="flex min-w-0 items-center gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-highlighted">{{ team.name }}</p>
                            <p class="truncate text-xs text-muted">{{ team.guild_name || $t('teams.private_team') }}</p>
                        </div>
                        <u-button v-if="!locked" icon="i-lucide-x" color="neutral" variant="ghost" :aria-label="$t('battleship.team_remove', { team: team.name })" @click="emit('remove', team)" />
                    </div>
                    <u-select
                        v-else-if="available.length || loading"
                        :model-value="undefined"
                        :items="items"
                        :placeholder="$t('admin.select_team_placeholder')"
                        :aria-label="$t('battleship.team_number', { n: i + 1 })"
                        :loading="loading || adding"
                        :disabled="locked || adding || i > assigned.length"
                        class="w-full"
                        @update:model-value="(id) => emit('pick', id)"
                    />
                    <p v-else class="text-sm text-muted">{{ $t('battleship.team_place_open') }}</p>
                </div>
            </template>
        </div>

        <p v-if="locked" class="text-sm text-muted">{{ $t('battleship.teams_locked') }}</p>
        <p v-else-if="assigned.length < 2" class="flex items-start gap-2 text-sm text-muted">
            <u-icon name="i-lucide-swords" class="mt-0.5 size-4 shrink-0" />
            {{ $t('battleship.teams_other_clan') }}
        </p>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    assigned: { type: Array, default: () => [] },
    available: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    adding: { type: Boolean, default: false },
    locked: { type: Boolean, default: false },
});

const emit = defineEmits(['pick', 'remove']);

const items = computed(() => props.available.map((team) => ({
    label: team.guild_name ? `${team.name} · ${team.guild_name}` : team.name,
    value: team.id,
})));
</script>
