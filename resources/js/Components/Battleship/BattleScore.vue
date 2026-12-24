<template>
    <section class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 rounded-lg bg-default p-3 ring ring-default sm:gap-6 sm:px-5 sm:py-4" :aria-label="$t('battleship.teams_playing')">
        <template v-for="(team, i) in sides" :key="team?.id ?? i">
            <p v-if="i" class="text-center">
                <template v-if="battle.dealtAt">
                    <span class="osrs-game-font block whitespace-nowrap text-highlighted" aria-hidden="true">{{ afloat(sides[0]) }} - {{ afloat(sides[1]) }}</span>
                    <span class="mt-1 block text-xs text-muted" aria-hidden="true">{{ $t('battleship.score_label') }}</span>
                </template>
                <template v-else>
                    <span class="osrs-game-font text-muted">{{ $t('battleship.versus') }}</span>
                    <span v-if="startsAt" class="mt-1 block text-xs text-muted" data-starts>
                        <span class="block">{{ $t('battleship.starts') }}</span>
                        <event-time :at="startsAt" relative />
                    </span>
                    <start-battle-button v-if="startsAt && startsEvent" class="mt-2" :event-id="startsEvent" :battle="battle" />
                </template>
            </p>
            <div v-if="team" class="flex min-w-0 flex-col gap-1.5" :class="i ? 'items-end text-right' : ''" :data-side="team.id">
                <p class="flex w-full min-w-0 flex-col sm:flex-row sm:items-baseline sm:gap-2" :class="i ? 'sm:flex-row-reverse' : ''">
                    <span class="truncate font-semibold text-highlighted">{{ team.name }}</span>
                    <span v-if="myTeamId" class="shrink-0 text-xs font-semibold max-sm:-order-1" :class="team.id === myTeamId ? 'text-primary' : 'text-muted'">
                        {{ $t(team.id === myTeamId ? 'battleship.your_team' : 'battleship.opponent') }}
                    </span>
                </p>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5" :class="i ? 'flex-row-reverse' : ''">
                    <pixel-art
                        v-for="ship in team.ships"
                        :key="ship.name"
                        :ship="{ name: ship.name, length: ship.length, flag: flagOf(team.id) }"
                        class="h-3 w-auto sm:h-4"
                        :class="ship.sunk ? 'opacity-30 grayscale' : ''"
                    />
                    <span v-if="battle.dealtAt" class="text-xs text-muted tabular-nums max-md:hidden">{{ $tChoice('battleship.shots_count', team.shots, { count: team.shots }) + ', ' + $tChoice('battleship.hits_count', team.hits, { count: team.hits }) }}</span>
                    <span v-else class="inline-flex items-center gap-1 text-xs" :class="team.ready ? 'text-success' : 'text-muted'">
                        <u-icon :name="team.ready ? 'i-lucide-check' : 'i-lucide-clock'" class="size-3.5 shrink-0" />
                        {{ $t(team.ready ? 'battleship.fleet_ready' : 'battleship.fleet_waiting') }}
                    </span>
                </div>
                <span v-if="battle.dealtAt" class="sr-only">{{ $t('battleship.afloat', { count: afloat(team), total: team.ships.length }) }}</span>
            </div>
            <p v-else class="text-sm text-muted" :class="i ? 'text-right' : ''">{{ $t(i ? 'battleship.waiting_for_team' : 'battleship.waiting_for_first') }}</p>
        </template>
    </section>
</template>

<script setup>
import { computed } from 'vue';
import StartBattleButton from '@/Components/Battleship/StartBattleButton.vue';
import EventTime from '@/Components/EventTime.vue';
import PixelArt from '@/Components/Battleship/PixelArt.vue';

const props = defineProps({
    battle: { type: Object, required: true },
    myTeamId: { type: String, default: null },
    flagOf: { type: Function, required: true },
    startsAt: { type: String, default: null },
    // The event to start by hand, for its hosts only.
    startsEvent: { type: String, default: null },
});

const afloat = (team) => team?.ships.filter((ship) => !ship.sunk).length ?? 0;

// Your own team first, and always two places.
const sides = computed(() => {
    const teams = [...props.battle.teams].sort((a, b) => (b.id === props.myTeamId) - (a.id === props.myTeamId));

    return [teams[0] ?? null, teams[1] ?? null];
});
</script>
