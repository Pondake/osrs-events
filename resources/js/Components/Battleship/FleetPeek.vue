<template>
    <div class="flex justify-end">
        <u-button color="neutral" variant="ghost" size="xs" class="max-sm:min-h-11" icon="i-lucide-eye" :label="$t('battleship.peek')" @click="open = true" />
        <client-only>
            <u-modal v-model:open="open" :title="$t('battleship.peek_title')" :ui="{ content: teams ? 'sm:max-w-3xl' : '' }">
                <template #body>
                    <div v-if="teams" class="grid gap-6 sm:grid-cols-2" data-fleets>
                        <div v-for="team in teams" :key="team.id">
                            <h3 class="mb-2 truncate text-base! font-semibold text-highlighted">{{ team.name }}</h3>
                            <battle-sea :size="battle.size" :ships="team.ships" :shots="battle.shots.filter((shot) => shot.teamId !== team.id)" :flag="flagOf(team.id)" />
                        </div>
                    </div>
                    <div v-else class="space-y-3 text-sm">
                        <p>{{ $t('battleship.peek_desc') }}</p>
                        <u-alert v-if="isPlaying" color="warning" variant="subtle" icon="i-lucide-triangle-alert" :title="$t('battleship.peek_playing')" />
                    </div>
                </template>
                <template #footer>
                    <div class="flex w-full justify-end gap-2">
                        <u-button color="neutral" variant="outline" :label="$t(teams ? 'common.close' : 'common.cancel')" @click="open = false" />
                        <u-button v-if="!teams" color="warning" icon="i-lucide-eye" :label="$t('battleship.peek_confirm')" :loading="loading" @click="peek" />
                    </div>
                </template>
            </u-modal>
        </client-only>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue';
import { trans } from 'laravel-vue-i18n';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import { xsrfHeader } from '@/Support/csrf';

const props = defineProps({
    eventId: { type: String, required: true },
    battle: { type: Object, required: true },
    isPlaying: { type: Boolean, default: false },
    flagOf: { type: Function, required: true },
});

const toast = useToast();
const open = ref(false);
const loading = ref(false);
const teams = ref(null);

// The warning comes back every time.
watch(open, (now) => {
    if (now) teams.value = null;
});

async function peek() {
    loading.value = true;
    try {
        const response = await fetch(`/events/${props.eventId}/battleship/fleets`, {
            method: 'POST',
            headers: { Accept: 'application/json', ...xsrfHeader() },
        });
        if (!response.ok) throw new Error(`Fleets answered ${response.status}`);

        const data = await response.json();
        teams.value = data.teams.map((team) => ({ ...team, ships: team.ships.map((ship) => ({ ...ship, shown: true })) }));
    } catch (error) {
        console.error(error);
        toast.add({ id: 'battle-peek-error', title: trans('battleship.peek_error'), color: 'error' });
    } finally {
        loading.value = false;
    }
}
</script>
