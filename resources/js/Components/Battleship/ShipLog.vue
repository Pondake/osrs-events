<template>
    <div class="flex min-h-0 flex-col">
        <h2 class="shrink-0 text-sm! font-semibold text-highlighted">{{ $t('battleship.log') }}</h2>
        <p v-if="!rows.length" class="mt-2 text-sm text-muted">{{ $t('battleship.log_empty') }}</p>
        <ol v-else class="mt-1 min-h-0 flex-1 overflow-y-auto text-sm max-lg:max-h-56" tabindex="0" :aria-label="$t('battleship.log')">
            <li v-for="row in rows" :key="`${row.teamId}-${row.position}`" class="flex items-center gap-2 py-1 pr-2">
                <span class="size-2.5 shrink-0" :style="{ background: flagOf(row.teamId) }" aria-hidden="true" />
                <b class="w-6 shrink-0 tabular-nums">{{ row.coordinate }}</b>
                <span class="min-w-0 flex-1 truncate text-muted" :title="row.team">{{ row.by ?? row.team }}<span v-if="row.by" class="sr-only">, {{ row.team }}</span></span>
                <span class="shrink-0" :class="row.tone">{{ row.text }}</span>
            </li>
        </ol>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';
import { coordinate, shotLog } from '@/Support/battleship';

const props = defineProps({
    battle: { type: Object, required: true },
    myTeamId: { type: String, default: null },
    flagOf: { type: Function, required: true },
});

const rows = computed(() => shotLog(props.battle).map((shot) => {
    const key = shot.sank ? 'sunk' : (shot.result ?? 'PENDING').toLowerCase();
    // The same hit is good news for one side and bad news for the other.
    const landed = !props.myTeamId ? 'text-primary' : shot.teamId === props.myTeamId ? 'text-success' : 'text-error';

    return {
        ...shot,
        coordinate: coordinate(shot.position, props.battle.size),
        team: props.battle.teams.find((team) => team.id === shot.teamId)?.name,
        text: trans(`battleship.log_${key}`, { ship: shot.sank ? trans(`battleship.ship_${shot.sank.toLowerCase()}`) : '' }),
        tone: { sunk: `font-semibold ${landed}`, hit: `font-semibold ${landed}`, miss: 'text-muted', pending: 'text-warning' }[key],
    };
}));
</script>
