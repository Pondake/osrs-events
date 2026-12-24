<template>
    <Head :title="$t('participants.title', { event: event.title })">
        <!-- Never indexed. Whether or not names render for a given viewer,
             a page called "who is playing this" has no business in search
             results. -->
        <meta name="robots" content="noindex, nofollow" />
    </Head>

    <u-main>
        <u-page>
            <u-container class="py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <deleted-event-notice v-if="event.deleted_at" :event="event" class="mb-6" />

                <div class="flex items-start justify-between gap-4 flex-wrap mb-8">
                    <div class="min-w-0">
                        <a :href="`/events/${event.id}`" class="text-sm text-muted hover:text-primary transition-colors inline-flex items-center gap-1.5 max-sm:min-h-11">
                            <u-icon name="i-lucide-arrow-left" class="size-4" />
                            {{ event.title }}
                        </a>
                        <h1 class="text-3xl font-bold text-highlighted mt-1">{{ $t('participants.heading') }}</h1>
                        <p class="text-sm text-muted mt-1">
                            {{ $t('participants.count', { count: participantCount }) }}
                        </p>
                    </div>

                    <u-button
                        v-if="canEdit"
                        :href="`/events/${event.id}?settings=basics`"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-settings"
                        :label="$t('board.event_settings')"
                    />
                </div>

                <!-- The reason a stranger sees a number and no names. Said
                     out loud rather than left as an empty list, which would
                     read as "nobody is playing". -->
                <u-alert
                    v-if="!named"
                    class="mb-8"
                    color="neutral"
                    variant="subtle"
                    icon="i-lucide-eye-off"
                    :title="$t('participants.private_title')"
                    :description="$t('participants.private_desc')"
                />

                <div class="grid grid-cols-1 gap-6 items-start" :class="columns">
                    <u-card v-if="event.mode === 'TEAM'" :ui="{ body: 'p-0 sm:p-0' }">
                        <template #header>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">{{ $t('participants.teams') }}</span>
                                <u-badge :label="String(teams.length)" color="neutral" variant="subtle" size="sm" />
                            </div>
                        </template>

                        <ul v-if="teams.length" class="divide-y divide-default">
                            <li v-for="team in teams" :key="team.id">
                                <button
                                    type="button"
                                    class="w-full flex items-center gap-3 px-4 py-3 hover:bg-elevated transition-colors text-left"
                                    @click="expanded = expanded === team.id ? null : team.id"
                                >
                                    <team-avatar :name="team.name" :icon-url="team.iconUrl" :guild-icon-url="team.guildIconUrl" size="sm" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-medium truncate">{{ team.name }}</span>
                                        <span class="block text-xs text-muted truncate">
                                            <template v-if="!team.forEvent">{{ team.guildName || $t('teams.private_team') }} ·</template>
                                            {{ $tChoice('participants.member_count', team.memberCount, { count: team.memberCount }) }}
                                        </span>
                                    </span>
                                    <u-icon
                                        :name="expanded === team.id ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
                                        class="size-4 text-muted shrink-0"
                                    />
                                </button>

                                <div v-if="expanded === team.id" class="pl-14 pr-4 pt-3 pb-5 space-y-3">
                                    <div v-for="member in team.members" :key="member.id" class="flex items-center gap-2 text-sm">
                                        <u-avatar :src="member.avatarUrl ?? undefined" :alt="member.name" size="xs" />
                                        <span class="truncate">{{ member.name }}</span>
                                        <u-badge
                                            v-if="member.role !== 'MEMBER' && !team.forEvent"
                                            :label="$t(`teams.role_${member.role.toLowerCase()}`)"
                                            :color="member.role === 'OWNER' ? 'warning' : 'info'"
                                            variant="subtle"
                                            size="sm"
                                        />
                                    </div>

                                    <p v-if="!team.members.length" class="text-xs text-muted italic">
                                        {{ named ? $t('teams.no_members') : $t('participants.members_hidden') }}
                                    </p>

                                    <!-- Where you hand somebody the right to
                                         run this team — the one page where
                                         you are already looking at who is in
                                         it. -->
                                    <u-button
                                        v-if="team.canManage && team.forEvent"
                                        size="xs"
                                        color="neutral"
                                        variant="outline"
                                        icon="i-lucide-pencil"
                                        :label="$t('teams.edit_team')"
                                        class="mt-2"
                                        @click="editTeam(team)"
                                    />
                                    <u-button
                                        v-else-if="team.canManage"
                                        href="/teams"
                                        size="xs"
                                        color="neutral"
                                        variant="outline"
                                        icon="i-lucide-users-round"
                                        :label="$t('participants.manage_team')"
                                        class="mt-2"
                                    />
                                </div>
                            </li>
                        </ul>

                        <div v-else class="px-4 py-8 text-center">
                            <p class="text-sm text-muted mb-3">{{ $t('participants.no_teams') }}</p>
                            <u-button
                                v-if="canEdit"
                                :href="`/events/${event.id}?settings=teams`"
                                size="sm"
                                color="primary"
                                icon="i-lucide-plus"
                                :label="$t('participants.assign_teams')"
                            />
                        </div>
                    </u-card>

                    <u-card :ui="{ body: 'p-0 sm:p-0' }">
                        <template #header>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">{{ $t('participants.people') }}</span>
                                <u-badge v-if="canEdit && withoutTeam" :label="$t('participants.without_team', { count: withoutTeam })" color="warning" variant="subtle" size="sm" />
                            </div>
                        </template>

                        <ul v-if="participants.length" class="divide-y divide-default">
                            <li v-for="person in participants" :key="person.id" class="flex items-center gap-3 px-4 py-2.5">
                                <u-avatar :src="person.avatarUrl ?? undefined" :alt="person.name" size="sm" />
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate">{{ person.name }}</span>
                                    <span v-if="person.osrsUsername" class="block text-xs text-muted truncate">{{ person.osrsUsername }}</span>
                                </span>
                                <u-select
                                    v-if="canPlace(person)"
                                    :model-value="teamOf(person)?.id ?? NO_TEAM"
                                    :items="teamChoicesFor(person)"
                                    :color="lacksTeam(person) ? 'warning' : 'neutral'"
                                    :highlight="lacksTeam(person)"
                                    :disabled="assigning !== null || Boolean(event.deleted_at)"
                                    :loading="assigning === person.id"
                                    :aria-label="$t('participants.team_of', { name: person.name })"
                                    size="sm"
                                    class="w-32 sm:w-40 shrink-0 max-sm:min-h-11"
                                    @update:model-value="(id) => assign(person, id)"
                                />
                                <u-badge v-if="person.isHost" :label="$t('participants.host')" color="warning" variant="subtle" size="sm" />
                                <u-button
                                    v-else-if="canEdit"
                                    size="xs"
                                    color="error"
                                    variant="ghost"
                                    icon="i-lucide-user-minus"
                                    class="max-sm:min-h-11 max-sm:min-w-11 justify-center"
                                    :label="canPlace(person) ? undefined : $t('participants.remove')"
                                    :title="$t('participants.remove')"
                                    :aria-label="$t('participants.remove_aria', { name: person.name })"
                                    @click="removing = person"
                                />
                            </li>
                        </ul>

                        <p v-else class="px-4 py-8 text-center text-sm text-muted">
                            {{ named ? $t('participants.nobody_yet') : $t('participants.members_hidden') }}
                        </p>
                    </u-card>

                    <!-- Last in the source so it sits beside the names on a
                         wide screen, first on a phone: under forty names
                         nobody would find it, and it is what most people
                         open this page for. -->
                    <u-card v-if="leaderboard" id="leaderboard" class="order-first lg:order-none scroll-mt-24" :ui="{ body: 'p-0 sm:p-0' }">
                        <template #header>
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-semibold">{{ $t('leaderboard.title') }}</span>
                                <u-badge :label="String(leaderboard.entries.length)" color="neutral" variant="subtle" size="sm" />
                            </div>
                        </template>

                        <board-leaderboard :entries="leaderboard.entries" :total-tiles="leaderboard.totalTiles" :named="named" />
                    </u-card>
                </div>
            </u-container>
        </u-page>
    </u-main>

    <client-only>
        <team-settings-modal v-if="editing" v-model:open="editOpen" :team="editing" for-event />

        <u-modal
            :open="removing !== null"
            :title="$t('participants.remove_title', { name: removing?.name ?? '' })"
            @update:open="(open) => { if (!open) removing = null; }"
        >
            <template #body>
                <p class="text-sm">{{ $t('participants.remove_confirm', { name: removing?.name ?? '' }) }}</p>
            </template>
            <template #footer>
                <div class="flex justify-end gap-2 w-full">
                    <u-button color="neutral" variant="ghost" :label="$t('common.cancel')" @click="removing = null" />
                    <u-button color="error" icon="i-lucide-user-minus" :loading="removeBusy" :label="$t('participants.remove')" @click="remove" />
                </div>
            </template>
        </u-modal>
    </client-only>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import BoardLeaderboard from '@/Components/BoardLeaderboard.vue';
import DeletedEventNotice from '@/Components/DeletedEventNotice.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import TeamAvatar from '@/Components/TeamAvatar.vue';
import TeamSettingsModal from '@/Components/TeamSettingsModal.vue';

const props = defineProps({
    event: { type: Object, required: true },
    teams: { type: Array, default: () => [] },
    participants: { type: Array, default: () => [] },
    participantCount: { type: Number, default: 0 },
    // False for a stranger looking at a public event: counts render, names
    // do not. See ParticipantController for why.
    named: { type: Boolean, default: false },
    canEdit: { type: Boolean, default: false },
    // { totalTiles, entries } on an event with a board, null on a type whose
    // standings live on the event page. See BoardLeaderboardService.
    leaderboard: { type: Object, default: null },
});

// One card is a column, two share the width, three only fit from xl up.
const columns = computed(() => {
    const cards = 1 + (props.event.mode === 'TEAM' ? 1 : 0) + (props.leaderboard ? 1 : 0);

    return ['max-w-2xl', 'lg:grid-cols-2', 'lg:grid-cols-2 xl:grid-cols-3'][cards - 1];
});

const expanded = ref(null);

// Reka's SelectItem refuses an empty value.
const NO_TEAM = 'none';

const eventTeams = computed(() => props.teams.filter((team) => team.forEvent));
const teamChoicesFor = (person) => [
    { label: trans(person.isHost ? 'participants.not_playing' : 'participants.no_team'), value: NO_TEAM },
    ...eventTeams.value.map((team) => ({ label: team.name, value: team.id })),
];

const isIn = (team, person) => team.members.some((member) => member.id === person.id);
const teamOf = (person) => eventTeams.value.find((team) => isIn(team, person)) ?? null;
const clanTeamOf = (person) => props.teams.find((team) => !team.forEvent && isIn(team, person)) ?? null;
const canPlace = (person) => props.canEdit && eventTeams.value.length > 0 && person.canAssign && !clanTeamOf(person);
// A host without a team is running the event, not waiting for a place in it.
const lacksTeam = (person) => person.canAssign && !person.isHost && !teamOf(person) && !clanTeamOf(person);
const withoutTeam = computed(() => (props.event.mode === 'TEAM' ? props.participants.filter(lacksTeam).length : 0));

const assigning = ref(null);

function assign(person, id) {
    assigning.value = person.id;
    router.put(`/events/${props.event.id}/participants/${person.id}/team`, { team_id: id === NO_TEAM ? null : id }, {
        preserveScroll: true,
        onError: (error) => console.error(error),
        onFinish: () => { assigning.value = null; },
    });
}

const editing = ref(null);
const editOpen = ref(false);

function editTeam(team) {
    editing.value = { id: team.id, name: team.name, icon_url: team.iconUrl };
    editOpen.value = true;
}

const removing = ref(null);
const removeBusy = ref(false);

function remove() {
    if (!removing.value || removeBusy.value) {
        return;
    }

    removeBusy.value = true;
    router.delete(`/events/${props.event.id}/participants/${removing.value.id}`, {
        preserveScroll: true,
        onSuccess: () => { removing.value = null; },
        onError: (error) => console.error(error),
        onFinish: () => { removeBusy.value = false; },
    });
}

const breadcrumbs = computed(() => [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: props.event.title, href: `/events/${props.event.id}` },
    { label: trans('participants.heading') },
]);
</script>
