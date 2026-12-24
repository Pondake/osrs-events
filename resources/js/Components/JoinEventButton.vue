<template>
    <u-button
        v-if="!user"
        :color="quiet ? 'neutral' : 'primary'"
        :variant="quiet ? 'outline' : 'solid'"
        :icon="icon"
        :size="size"
        :label="joinLabel || $t('events.join')"
        :href="loginHref(withJoinIntent(page.url))"
    />
    <u-button
        v-else-if="!joined"
        :color="quiet ? 'neutral' : 'primary'"
        :variant="quiet ? 'outline' : 'solid'"
        :icon="icon"
        :size="size"
        :label="joinLabel || $t('events.join')"
        :loading="busy"
        @click="join"
    />
    <u-button
        v-else
        color="neutral"
        variant="outline"
        icon="i-lucide-log-out"
        :size="size"
        :label="leaveLabel || $t('events.leave_event')"
        :loading="busy"
        @click="leave"
    />

    <!-- Said here, at the moment of joining, rather than by the page — a
         team event stays fully readable to somebody with no team, and the
         missing team only matters once they have decided they want in.
         Where the host assigns players there is nothing to ask. -->
    <client-only>
        <team-entry-modal v-model:open="teamPromptOpen" :event-id="eventId" :teams="teams" :entry="entry" />
    </client-only>
</template>

<script>
let joinIntentClaimed = false;
</script>

<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import TeamEntryModal from '@/Components/TeamEntryModal.vue';
import { useAuth } from '@/Composables/useAuth';
import { loginHref } from '@/Support/login';
import { NO_TEAM_ENTRY } from '@/Support/teamSelect';

/**
 * Join or leave, on any event.
 *
 * One component because it is one decision. A race used to be the only type
 * you could join at all, which left bingo and snakes & ladders with no way to
 * say you were playing — so nothing could answer "which events am I in", and
 * on a board merely looking at it enrolled you.
 *
 * The endpoint is the same for every type; what joining means for a race
 * (entering the standings and baselining them) is decided on the server, in
 * EventParticipationService. Nothing here knows what type it is looking at,
 * beyond the label a page may want to phrase its own way.
 */
const props = defineProps({
    eventId: { type: String, required: true },
    joined: { type: Boolean, default: false },
    /** Pages that call it something else — "Enter the race", not "Join". */
    joinLabel: { type: String, default: '' },
    leaveLabel: { type: String, default: '' },
    icon: { type: String, default: 'i-lucide-user-plus' },
    size: { type: String, default: undefined },
    /** Not the page's main action — a host who is not playing their own event. */
    quiet: { type: Boolean, default: false },
    /** A team event this account is on no team in — asks before joining. */
    needsTeam: { type: Boolean, default: false },
    /** Teams this account runs that could be brought in — see TeamEntryModal. */
    teams: { type: Array, default: () => [] },
    /** The event's own teams, see EventParticipationService::teamEntry(). */
    entry: { type: Object, default: () => NO_TEAM_ENTRY },
});

const { user } = useAuth();
const page = usePage();
const busy = ref(false);
const teamPromptOpen = ref(false);

onMounted(resumeJoinIntent);

function withJoinIntent(url) {
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);
    params.set('join', '1');

    return `${path}?${params}`;
}

/**
 * `?join=1` means Join was already clicked before a login or the OSRS-name
 * page got in between, so the click is finished here. A page can render this
 * button twice (header and sidebar), hence the shared flag.
 */
function resumeJoinIntent() {
    const url = new URL(window.location.href);
    if (url.searchParams.get('join') !== '1' || joinIntentClaimed) return;

    joinIntentClaimed = true;
    url.searchParams.delete('join');
    router.replace({
        url: url.pathname + url.search + url.hash,
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            joinIntentClaimed = false;
            if (user.value && !props.joined) join();
        },
    });
}

function join() {
    if (props.needsTeam && !props.entry.hostAssigns) {
        teamPromptOpen.value = true;

        return;
    }

    post();
}

function post() {
    busy.value = true;
    router.post(`/events/${props.eventId}/join`, {}, {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
        onError: (errors) => console.error(errors),
    });
}

function leave() {
    busy.value = true;
    router.delete(`/events/${props.eventId}/join`, {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
        onError: (errors) => console.error(errors),
    });
}
</script>
