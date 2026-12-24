<template>
    <u-modal v-model:open="isOpen" :title="title">
        <template #body>
            <div v-if="canPick" class="space-y-4">
                <p class="text-sm text-muted leading-relaxed">{{ $t(entry.choices.length ? 'events.team_choose_body' : 'events.team_pick_body') }}</p>

                <u-radio-group v-model="teamId" :items="options" :legend="$t('events.team_pick_label')" variant="table" :ui="{ legend: 'sr-only', wrapper: 'min-w-0 flex-1' }">
                    <template #label="{ item }">
                        <span class="flex items-center gap-2 min-w-0">
                            <team-avatar :name="item.name" :icon-url="item.iconUrl" :guild-icon-url="item.guildIconUrl" size="xs" />
                            <span class="truncate">{{ item.name }}</span>
                            <span v-if="item.memberCount !== undefined" class="ml-auto shrink-0 text-xs font-normal text-muted">
                                {{ $tChoice('events.team_players', item.memberCount, { count: item.memberCount }) }}
                            </span>
                        </span>
                    </template>
                </u-radio-group>
            </div>

            <p v-else class="text-sm text-muted leading-relaxed">{{ $t('events.team_required_body') }}</p>
        </template>

        <template #footer>
            <div class="flex justify-end gap-2 w-full">
                <u-button color="neutral" variant="ghost" :label="$t('common.cancel')" @click="isOpen = false" />
                <u-button
                    v-if="canPick"
                    color="primary"
                    icon="i-lucide-users"
                    :label="$t(entry.current ? 'events.team_change' : 'events.team_pick_confirm')"
                    :loading="busy"
                    :disabled="!teamId || teamId === entry.current"
                    @click="confirm"
                />
                <u-button v-else color="primary" icon="i-lucide-users" :label="$t('board.go_to_teams')" href="/teams" />
            </div>
        </template>
    </u-modal>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import TeamAvatar from '@/Components/TeamAvatar.vue';
import { NO_TEAM_ENTRY } from '@/Support/teamSelect';

/**
 * Picking the team to play in: one of the event's own teams, or a team this
 * account runs and brings along. Posts the ordinary join with a `team_id`, so
 * joining and picking cannot half-succeed.
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    eventId: { type: String, required: true },
    /** @type {{id: string, name: string, iconUrl: ?string, guildIconUrl: ?string}[]} */
    teams: { type: Array, default: () => [] },
    /** See EventParticipationService::teamEntry(). */
    entry: { type: Object, default: () => NO_TEAM_ENTRY },
});

const emit = defineEmits(['update:open']);

const isOpen = computed({
    get: () => props.open,
    set: (value) => emit('update:open', value),
});

const options = computed(() => [
    ...props.entry.choices.map((team) => ({ ...team, value: team.id, label: team.name, description: team.members.join(', ') || undefined })),
    ...(props.entry.current ? [] : props.teams).map((team) => ({
        ...team,
        value: team.id,
        label: team.name,
        description: props.entry.choices.length ? trans('events.team_bring_own') : undefined,
    })),
]);

const canPick = computed(() => options.value.length > 0);

const title = computed(() => {
    if (props.entry.current) return trans('events.team_change');

    return trans(canPick.value ? 'events.team_pick_title' : 'events.team_required_title');
});

// Nothing is preselected when there is a real choice to make.
const initial = () => props.entry.current ?? (options.value.length === 1 ? options.value[0].value : undefined);

const teamId = ref(initial());

watch(() => props.open, (open) => {
    if (open) teamId.value = initial();
});

watch(options, (list) => {
    if (!list.some((team) => team.value === teamId.value)) teamId.value = initial();
});

const busy = ref(false);

function confirm() {
    if (!teamId.value) return;

    busy.value = true;
    router.post(`/events/${props.eventId}/join`, { team_id: teamId.value }, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
        onError: (errors) => console.error(errors),
        onFinish: () => (busy.value = false),
    });
}
</script>
