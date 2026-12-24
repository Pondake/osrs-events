<template>
    <div class="py-2 space-y-4">
        <p class="text-sm text-muted">{{ $t(isPair ? 'battleship.teams_step_desc' : 'admin.team_assignment_desc') }}</p>

        <team-pair
            v-if="isPair"
            :assigned="assigned"
            :available="available"
            :loading="loading"
            :adding="adding"
            :locked="locked"
            @pick="(id) => emit('add', id)"
            @remove="(team) => emit('remove', team)"
            @create="emit('create')"
        />

        <template v-else>
            <div class="flex flex-col sm:flex-row gap-2">
                <u-button icon="i-lucide-plus" class="shrink-0 justify-center" :label="$t('admin.new_team')" :loading="adding" @click="emit('create')" />
                <u-select
                    v-if="available.length"
                    :model-value="null"
                    :items="teamItems(available, false)"
                    :placeholder="$t('admin.select_team_placeholder')"
                    :aria-label="$t('admin.select_team_placeholder')"
                    :loading="loading"
                    :disabled="adding"
                    class="w-full"
                    @update:model-value="(id) => emit('add', id)"
                />
            </div>

            <!-- Headed and counted. The list was an unlabelled box under a
                 dropdown, so "which teams did I actually pick" had no answer
                 on screen — reported as not being able to see what was
                 chosen or loaded. -->
            <div>
                <p class="text-xs font-medium text-muted uppercase tracking-wide mb-2">
                    {{ $t('admin.teams_assigned_count', { count: assigned.length }) }}
                </p>

                <div class="divide-y divide-default rounded-md ring ring-default">
                    <div v-for="team in assigned" :key="team.id" class="flex items-center gap-3 px-3 py-2">
                        <u-icon name="i-lucide-users" class="size-4 text-primary shrink-0" />
                        <span class="text-sm min-w-0 flex-1 truncate">{{ team.name }}</span>
                        <u-badge
                            :label="team.event_id ? $tChoice('events.team_players', team.members_count ?? 0, { count: team.members_count ?? 0 }) : team.guild_name || $t('teams.private_team')"
                            :color="team.guild_name ? 'info' : 'neutral'"
                            variant="subtle"
                            size="sm"
                            class="shrink-0"
                        />
                        <u-button icon="i-lucide-x" size="xs" color="error" variant="ghost" :aria-label="$t('common.remove')" @click="emit('remove', team)" />
                    </div>
                    <p v-if="!assigned.length" class="px-3 py-4 text-center text-sm text-muted">{{ $t('admin.no_teams_assigned') }}</p>
                </div>
            </div>

        </template>

        <u-switch
            v-model="form.players_pick_team"
            :label="$t('admin.players_pick_team')"
            :description="$t(form.players_pick_team ? 'admin.players_pick_team_on' : 'admin.players_pick_team_off')"
        />
    </div>
</template>

<script setup>
import TeamPair from '@/Components/BoardSettings/TeamPair.vue';
import { teamItems } from '@/Support/teamSelect';

defineProps({
    form: { type: Object, required: true },
    assigned: { type: Array, default: () => [] },
    available: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    adding: { type: Boolean, default: false },
    // A battle: exactly two places.
    isPair: { type: Boolean, default: false },
    locked: { type: Boolean, default: false },
});

const emit = defineEmits(['add', 'remove', 'create']);
</script>
