<template>
    <event-seo-head :event="liveEvent" />

    <u-main>
        <u-page>
            <u-container class="py-8 sm:py-12">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <deleted-event-notice v-if="liveEvent.deleted_at" :deleted-at="liveEvent.deleted_at" class="mb-6" />

                <event-page-header>
                    <event-type-heading
                        :event="liveEvent"
                        :streaming="streaming"
                        :stale="stale"
                        :share-visits="shareVisits"
                    >
                        <template #meta>
                            <!-- The skill's own icon, beside the line that
                                 names it. A race is chosen by its skill and
                                 then never showed one anywhere — and this is
                                 the one line already saying "ranked by
                                 Mining", so the icon belongs to it rather
                                 than needing a place of its own.
                                 A boss race falls back to the trophy: the
                                 icon set is built from wiki item images and
                                 there is no Zulrah icon (see
                                 Support/metrics.js). -->
                            <span
                                class="inline-flex items-center gap-1.5"
                                :title="isBossRace ? $t('events.meta_ranked_by_boss_hint') : $t('events.meta_ranked_by_skill_hint')"
                            >
                                <img
                                    v-if="metricIcon"
                                    :src="metricIcon"
                                    alt=""
                                    class="size-4 shrink-0 object-contain"
                                >
                                <u-icon v-else name="i-lucide-trophy" class="size-4 shrink-0" />
                                {{ rankedBy }}
                            </span>
                        </template>
                    </event-type-heading>

                    <template #actions>
                        <!-- Only worth a button while the standings are not
                             already the whole list. A race ranks every
                             entrant on the page, so "who is playing" was a
                             link to the same names one scroll down. It comes
                             back once the table is long enough to be a
                             sample rather than the roster. -->
                        <u-button
                            v-if="rows.length > PARTICIPANTS_WORTH_A_LINK"
                            :href="`/events/${liveEvent.id}/participants`"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-users-round"
                            :label="$t('participants.open')"
                        />

                        <!-- Entering is a decision, so it's a button. Looking
                             at a public leaderboard must not enrol anyone.
                             The same component every other type uses, with the
                             race's own words on it. -->
                        <join-event-button
                            v-if="isParticipant || (!needsInvite && !['ended', 'paused', 'deleted'].includes(status))"
                            :event-id="liveEvent.id"
                            :joined="isParticipant"
                            size="sm"
                            icon="i-lucide-swords"
                            :join-label="$t('events.enter')"
                            :leave-label="$t('events.leave')"
                        />

                        <share-event-button v-if="status !== 'deleted'" :event="liveEvent" :visits="shareVisits" class="hidden lg:inline-flex" />

                        <!-- The page has always been handed `canEdit` and
                             never rendered anything with it, so an owner had
                             no way into their own race's settings — the same
                             account can edit a snakes & ladders board from
                             its page, which is where the inconsistency shows.
                             -->
                        <!-- The answer to "is what I am looking at true?".
                             A host who has just moved the dates or changed
                             the metric is reading a table measured against
                             the old ones, and the scheduled sync runs on its
                             own clock. Hosts only: one press is one outbound
                             request per entrant. -->
                        <u-button
                            v-if="canEdit"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-refresh-cw"
                            :label="$t('events.sync_standings')"
                            :loading="syncing"
                            @click="syncStandings"
                        />

                        <!-- `sm`, like every other control in this bar and on
                             the other two event pages. Left at the default it
                             stood 32px tall beside 28px siblings — the same
                             mismatch the Manage badge caused. -->
                        <u-button
                            v-if="launchpadHidden"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-rocket"
                            :label="$t('launchpad.show')"
                            @click="saveLaunchpad({ hidden: false })"
                        />
                        <u-button
                            v-if="canEdit"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-settings"
                            :label="$t('board.event_settings')"
                            @click="openSettingsTab('basics')"
                        />
                    </template>
                </event-page-header>

                <!-- Full page width, not the heading's half: these are
                     page-wide news and used to stop where the action bar
                     began. -->
                <event-notices
                    :event="liveEvent"
                    :can-edit="canEdit"
                    :viewing-as-admin="viewingAsAdmin"
                    :admin-edit-url="adminEditUrl"
                    :webhook-failed-at="webhookFailedAt"
                    class="mb-6"
                />

                <client-only>
                    <event-launchpad v-if="launchpad" :event="liveEvent" :launchpad="launchpad" class="mb-6" @settings="openSettingsTab" />
                </client-only>

                <!-- The way in, for a listed invite-only event. Since
                     2026-08-31 such an event opens for everyone, so it no
                     longer renders Boards/AccessGate — and the code field
                     lived there. Directly under the header, because it is the
                     first thing a reader without access needs. -->
                <invite-code-card v-if="needsInvite && status !== 'ended'" :event-id="event.id" class="mb-6" />

                <!-- Only once the numbers are final; the confetti plays once,
                     on the first visit that sees your own podium place. -->
                <event-winner-card
                    v-if="racePodium.length"
                    :places="racePodium"
                    :team="liveEvent.mode === 'TEAM'"
                    :event-title="liveEvent.title"
                    :note="$t('events.winner_race_final')"
                    class="mb-6"
                />

                <!-- Without an RSN there is nothing to look up on the hiscores, so
                     this person is not in the race no matter that they joined. Said
                     plainly, at the top, with the fix one click away. -->
                <u-alert
                    v-if="$page.props.auth?.user && !osrsUsername"
                    icon="i-lucide-user-round-search"
                    color="warning"
                    variant="subtle"
                    class="mb-6"
                    :title="$t('events.no_rsn_title')"
                    :description="$t('events.no_rsn_body')"
                    :actions="[{ label: $t('events.no_rsn_action'), color: 'warning', variant: 'solid', onClick: goToProfile }]"
                />

                <!-- The dates or the metric moved after these numbers were
                     read, so every row is measured against a window that no
                     longer exists. Said before the table rather than inside
                     it: it is true of all of them at once, and a host who
                     just changed the dates is the person most likely to
                     believe what they are looking at. -->
                <u-alert
                    v-if="standingsStale"
                    color="warning"
                    variant="subtle"
                    icon="i-lucide-triangle-alert"
                    class="mb-6"
                    :title="$t('events.stale_title')"
                    :description="canEdit ? $t('events.stale_desc_host') : $t('events.stale_desc_player')"
                >
                    <template v-if="canEdit" #actions>
                        <u-button
                            color="warning"
                            variant="solid"
                            size="xs"
                            icon="i-lucide-refresh-cw"
                            :label="$t('events.sync_standings')"
                            :loading="syncing"
                            @click="syncStandings"
                        />
                    </template>
                </u-alert>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                    <div class="lg:col-span-2">
                        <u-card :ui="{ body: 'p-0 sm:p-0' }">
                            <template #header>
                                <div class="flex items-center justify-between gap-3 flex-wrap">
                                    <span class="font-semibold">{{ $t('events.standings') }}</span>
                                    <div class="flex items-center gap-3 text-xs text-muted">
                                        <!-- How old the numbers are, said where
                                             the numbers are. A table that reads
                                             as live is worth doubting only when
                                             it is not, and the only way to know
                                             was to trust it. -->
                                        <span :title="lastSynced ?? undefined">
                                            {{ lastSynced ? $t('events.sync_last', { when: syncedLabel }) : $t('events.sync_never') }}
                                        </span>
                                    </div>
                                </div>
                            </template>

                            <!-- Rows slide to their new place when a sync reorders
                                 them, so an overtake reads as one instead of the
                                 table silently reshuffling. -->
                            <transition-group
                                v-if="rows.length"
                                tag="ul"
                                move-class="transition-transform duration-700 ease-out motion-reduce:transition-none"
                                class="divide-y divide-default"
                            >
                                <li
                                    v-for="entry in rows"
                                    :key="entry.id"
                                    class="relative bg-default"
                                    :class="isMine(entry) ? 'z-10 bg-linear-to-r from-primary/5 to-primary/5' : ''"
                                >
                                    <div class="flex items-center gap-3 px-4 py-3">
                                        <!-- No rank for anyone we have no
                                             measurement for — they are listed as
                                             entrants, not placed. -->
                                        <span
                                            class="w-7 text-sm font-semibold tabular-nums shrink-0"
                                            :class="entry.rank !== null && entry.rank <= 3 && entry.gained > 0 ? 'text-primary' : 'text-muted'"
                                        >{{ entry.rank ?? '—' }}</span>

                                        <!-- An icon rather than initials when there is
                                             nobody to initial: UAvatar derives them from
                                             `alt`, so the anonymous label came back as a
                                             monogram of itself ("Ap"). -->
                                        <u-avatar
                                            :src="entry.avatarUrl ?? undefined"
                                            :alt="entry.name ?? undefined"
                                            :icon="entry.name === null ? 'i-lucide-user' : undefined"
                                            size="sm"
                                            class="shrink-0"
                                        />

                                        <div class="flex-1 min-w-0">
                                            <!-- Faceless on purpose when the roster is
                                                 not public — see Bingo.vue for the rule. -->
                                            <p class="flex items-center gap-1.5 min-w-0 font-medium" :class="entry.name === null ? 'text-muted italic font-normal' : ''">
                                                <span class="truncate">{{ entry.name ?? $t('events.anonymous_player') }}</span>
                                                <!-- The account's best character
                                                     carries its line, and that is
                                                     not always the main. -->
                                                <u-badge v-if="entry.alt && entry.name" color="neutral" variant="subtle" size="sm" :label="$t('events.standing_alt')" class="shrink-0" />
                                            </p>
                                            <p v-if="entry.displayName" class="truncate text-xs text-muted">{{ entry.displayName }}</p>
                                        </div>

                                        <!-- Three states, not two: a real gain, a genuine
                                             zero, and "we have never managed to look this
                                             name up" — which is not a score at all.
                                             A native title rather than u-tooltip: this
                                             page renders server-side and Nuxt UI's
                                             interactive components are the SSR hazard the
                                             backlog lists. -->
                                        <span
                                            v-if="entry.error"
                                            class="text-sm text-muted inline-flex items-center gap-1 shrink-0"
                                            :title="$t(`events.error_${entry.error}_hint`)"
                                        >
                                            <u-icon name="i-lucide-circle-help" class="size-4" />
                                            {{ $t(`events.error_${entry.error}`) }}
                                        </span>
                                        <!-- The number says what it is. "+412K"
                                             alone is a quantity of nothing in
                                             particular; the skill's own icon
                                             beside it keeps the race's subject in
                                             view on every row, and the unit is
                                             there for a boss race that has no
                                             icon to lean on. -->
                                        <span v-else-if="entry.syncedAt || entry.live > 0" class="text-sm font-medium text-highlighted tabular-nums inline-flex items-center gap-1.5 shrink-0">
                                            <!-- Kills the RuneLite plugin counted
                                                 are ahead of the hiscores by
                                                 design — they arrive in a second
                                                 and Wise Old Man takes hours — so
                                                 a number carrying them says so
                                                 instead of looking like it
                                                 disagrees with the source below. -->
                                            <u-icon
                                                v-if="entry.live > 0 && entry.live >= entry.gained"
                                                name="i-lucide-zap"
                                                class="size-3.5 text-primary"
                                                :title="$t('events.live_from_plugin')"
                                            />
                                            +{{ formatMetricValue(entry.gained) }}
                                            <img v-if="metricIcon" :src="metricIcon" alt="" class="size-4 object-contain">
                                            <span v-else class="text-xs text-muted">{{ $t(isBossRace ? 'events.unit_kills' : 'events.unit_xp') }}</span>
                                        </span>
                                        <!-- An unstarted race has nothing to
                                             measure yet, which is a different
                                             thing from a sync that hasn't
                                             happened — and showing both as
                                             "waiting" makes a working event look
                                             stuck. -->
                                        <span v-else class="text-sm text-muted">
                                            {{ status === 'upcoming' ? $t('events.not_started') : $t('events.pending_sync') }}
                                        </span>

                                        <!-- The account's other characters,
                                             folded away: they never add to the
                                             line, they are only there to see. -->
                                        <u-button
                                            v-if="entry.characters?.length"
                                            size="xs"
                                            color="neutral"
                                            variant="ghost"
                                            :trailing-icon="expanded[entry.id] ? 'i-lucide-chevron-up' : 'i-lucide-chevron-down'"
                                            :label="$t('events.standing_more_characters', { count: entry.characters.length })"
                                            :aria-expanded="expanded[entry.id] ? 'true' : 'false'"
                                            class="shrink-0"
                                            @click="expanded[entry.id] = !expanded[entry.id]"
                                        />
                                    </div>

                                    <ul v-if="entry.characters?.length && expanded[entry.id]" class="pb-2">
                                        <li
                                            v-for="character in entry.characters"
                                            :key="character.id ?? character.name"
                                            class="flex items-center gap-3 pl-14 sm:pl-[4.25rem] pr-4 py-1.5 text-sm"
                                        >
                                            <span class="flex-1 min-w-0 truncate text-muted">
                                                {{ character.name ?? $t('events.anonymous_player') }}
                                            </span>
                                            <span v-if="character.error" class="text-xs text-muted shrink-0" :title="$t(`events.error_${character.error}_hint`)">
                                                {{ $t(`events.error_${character.error}`) }}
                                            </span>
                                            <span v-else-if="character.syncedAt || character.live > 0" class="tabular-nums text-muted shrink-0">
                                                +{{ formatMetricValue(character.gained) }}
                                            </span>
                                            <span v-else class="text-xs text-muted shrink-0">
                                                {{ status === 'upcoming' ? $t('events.not_started') : $t('events.pending_sync') }}
                                            </span>
                                        </li>
                                    </ul>
                                </li>
                            </transition-group>

                            <div v-else class="text-center py-14 px-6">
                                <u-icon name="i-lucide-trophy" class="size-10 text-dimmed mx-auto mb-3" />
                                <p class="text-sm font-medium">{{ $t('events.no_standings') }}</p>
                                <p class="text-sm text-muted mt-1 max-w-sm mx-auto">{{ $t('events.no_standings_desc') }}</p>
                            </div>
                        </u-card>
                    </div>

                    <div class="space-y-6">
                        <u-card>
                            <template #header>
                                <span class="font-semibold">{{ $t('board.information') }}</span>
                            </template>

                            <div class="space-y-2 text-sm">
                                <div class="flex items-center gap-2">
                                    <u-icon name="i-lucide-users" class="size-4 text-muted shrink-0" />
                                    <span>{{ $t('events.participants', { count: rows.length }) }}</span>
                                </div>
                            </div>
                        </u-card>

                        <!-- Not decoration. The competition model, the metric names
                             and the start/end/gained shape are all Wise Old Man's. -->
                        <u-card>
                            <template #header>
                                <span class="font-semibold">{{ $t('events.data_source') }}</span>
                            </template>
                            <p class="text-sm text-muted">
                                <rich-text :text="$t('events.wom_credit')" />
                            </p>
                        </u-card>

                        <!-- Handing out a link is running the event, not
                             configuring it. Renders itself away for anyone
                             but a host of an invite-only event. -->
                        <host-invite-card
                            :event-id="liveEvent.id"
                            :access-mode="liveEvent.access_mode"
                            :can-edit="canEdit"
                        />
                    </div>
                </div>
            </u-container>
        </u-page>
    </u-main>

        <!-- Async + client-only for the same reason BoardShow does it: the
             modal reaches @nuxt/ui composables that break the SSR build. -->
        <client-only>
            <board-settings-modal
                v-if="canEdit"
                v-model:open="showSettingsModal"
                :board="liveEvent"
                :webhook-url="webhookUrl"
                :announcements="announcements"
                :initial-tab="settingsTab"
            />
        </client-only>
</template>

<script setup>
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import { takeQueryParam } from '@/Support/queryParam';
import { router, usePage } from '@inertiajs/vue3';
import EventSeoHead from '@/Components/EventSeoHead.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import EventTypeHeading from '@/Components/EventTypeHeading.vue';
import DeletedEventNotice from '@/Components/DeletedEventNotice.vue';
import EventPageHeader from '@/Components/EventPageHeader.vue';
import ShareEventButton from '@/Components/ShareEventButton.vue';
import EventNotices from '@/Components/EventNotices.vue';
import EventWinnerCard from '@/Components/EventWinnerCard.vue';
import InviteCodeCard from '@/Components/InviteCodeCard.vue';
import HostInviteCard from '@/Components/HostInviteCard.vue';
import JoinEventButton from '@/Components/JoinEventButton.vue';
import { trans } from 'laravel-vue-i18n';
import RichText from '@/Components/RichText.vue';
import { eventStatus } from '@/Support/board';
import { celebrate } from '@/Support/celebrate';
import { formatMetricValue, metricLabel, rankedByLabel } from '@/Support/metrics';
import { useMetricIcon } from '@/Composables/useMetricIcon';
import { useLaunchpadState } from '@/Composables/useLaunchpadState';
import { useEventStream } from '@/Composables/useEventStream';

// Async, exactly as BoardShow loads it: the modal reaches @nuxt/ui
// composables that break the SSR build if they enter the module graph.
const BoardSettingsModal = defineAsyncComponent(() => import('@/Components/BoardSettingsModal.vue'));
const EventLaunchpad = defineAsyncComponent(() => import('@/Components/EventLaunchpad.vue'));

const showSettingsModal = ref(false);
const settingsTab = ref('basics');

function openSettingsTab(tab) {
    settingsTab.value = tab;
    showSettingsModal.value = true;
}

// "Event settings" on the participants page links here with ?settings=<tab>.
onMounted(() => {
    const tab = takeQueryParam('settings');

    if (tab && props.canEdit) openSettingsTab(tab);
});

const syncing = ref(false);

/**
 * Read from the live event, so a host changing the dates in one tab turns
 * this on in every other tab watching the race — the fingerprint carries it
 * (see SignalsEventEdits).
 */
const standingsStale = computed(() => Boolean(liveEvent.value.standings_stale_since));

/**
 * Runs the same refresh the scheduled command does, for this race only.
 *
 * `preserveScroll` because the answer arrives as a toast and a re-rendered
 * table, and a host who pressed this while looking at row twelve should still
 * be looking at row twelve.
 */
function syncStandings() {
    syncing.value = true;

    router.post(`/events/${liveEvent.value.id}/standings/sync`, {}, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
        onFinish: () => { syncing.value = false; },
    });
}


const props = defineProps({
    // True when this reader is looking at an invite-only event they are
    // not in yet — the code field lives on the page now, not on a gate.
    needsInvite: { type: Boolean, default: false },
    canStream: { type: Boolean, default: true },
    event: { type: Object, required: true },
    standings: { type: Array, default: () => [] },
    osrsUsername: { type: String, default: null },
    isParticipant: { type: Boolean, default: false },
    canEdit: { type: Boolean, default: false },
    shareVisits: { type: Number, default: null },
    // True only when a site admin is reading a private event they were never
    // invited to — the heading says so rather than letting it be silent.
    viewingAsAdmin: { type: Boolean, default: false },
    adminEditUrl: { type: String, default: null },
    // Editors only — see BoardSettingsModal's own note on why this is not
    // part of the event payload.
    webhookUrl: { type: String, default: null },
    // Withheld from a non-editor for the same reason the URL is: it is
    // about a field only a host can reach. See EventNotices.
    webhookFailedAt: { type: String, default: null },
    launchpad: { type: Object, default: null },
    // The announcements tab's contents, server-resolved. Null for anyone
    // who cannot edit 2014 see BoardController::announcementSettings().
    announcements: { type: Object, default: null },
});

const { local: launchpadState, load: loadLaunchpad, save: saveLaunchpad } = useLaunchpadState(props.event.id);
onMounted(loadLaunchpad);
const launchpadHidden = computed(() => Boolean(props.launchpad && launchpadState.value.hidden));

/**
 * The event as it is now.
 *
 * The prop for the first paint, then whatever the channel sends. The server
 * builds both from one place (App\Support\EventCard) so the page cannot tell
 * which one it is looking at — which is the point: a host moving the end date
 * has to reach everyone watching, and it reached nobody.
 */
const liveEvent = ref({ ...props.event });
watch(() => props.event, (value) => (liveEvent.value = { ...value }));

// Seeded from the server render so the table is complete before any
// JavaScript runs; the stream takes over from here.
const rows = ref([...props.standings]);

// Which lines have their other characters unfolded, by line id.
const expanded = ref({});

const myCharacters = computed(() => (usePage().props?.auth?.user?.osrsCharacters ?? []).map((name) => name.toLowerCase()));

function isMine(entry) {
    return [entry, ...(entry.characters ?? [])].some((line) => line.name && myCharacters.value.includes(line.name.toLowerCase()));
}

/**
 * When the numbers on screen were last read from Wise Old Man.
 *
 * The newest of the rows, not the oldest: the question a host is asking is
 * "has this been looked at since I changed it", and one entrant nobody has
 * been able to measure for a week should not make the whole table read as
 * stale.
 */
const lastSynced = computed(() => {
    const stamps = rows.value.map((row) => row.syncedAt).filter(Boolean).sort();

    return stamps.length ? stamps[stamps.length - 1] : null;
});

/**
 * The top three once the race is over and the numbers are the final ones.
 * Standings keep syncing for a day after the end, so a place read before a
 * sync that postdates the end date could still move.
 */
const racePodium = computed(() => {
    if (status.value !== 'ended' || !lastSynced.value || !liveEvent.value.end_date) return [];
    if (new Date(lastSynced.value) < new Date(liveEvent.value.end_date)) return [];

    return rows.value
        .filter((entry) => entry.rank !== null && entry.rank <= 3 && entry.gained > 0)
        .sort((x, y) => x.rank - y.rank)
        .map((entry) => ({
            rank: entry.rank,
            label: entry.name ?? trans('events.anonymous_player'),
            avatarUrl: entry.avatarUrl,
            anonymous: entry.name === null,
            mine: isMine(entry),
        }));
});

const podiumPlace = computed(() => racePodium.value.find((place) => place.mine)?.rank ?? null);

onMounted(() => {
    watch(podiumPlace, (place) => {
        if (!place) return;
        const key = `osrs-events:celebrated:${liveEvent.value.id}`;
        try {
            if (localStorage.getItem(key)) return;
            localStorage.setItem(key, '1');
        } catch (error) {
            console.error(error);
            return;
        }
        celebrate(usePage().props?.auth?.user?.display, liveEvent.value.type);
    }, { immediate: true });
});

/** "12:04" today, a date once it is older than that. */
const syncedLabel = computed(() => {
    if (! lastSynced.value) return '';

    const when = new Date(lastSynced.value);
    const sameDay = when.toDateString() === new Date().toDateString();

    return sameDay
        ? when.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })
        : when.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
});



/**
 * A copy of a prop only stays right if something copies it again.
 *
 * The channel was the only thing that did, which made your OWN actions the
 * slowest ones on the page: the server sends fresh props straight back, and
 * this list kept the numbers from before until the stream got round to
 * saying so. Found on the bingo card — approving a claim left the standings
 * reading "nobody has marked a square yet" next to a counter saying 1 of 16.
 */
watch(() => props.standings, (value) => (rows.value = [...value]));

// A drop race counts boss kills, a skill race counts XP. Same table, same
// ranking, different noun — so the copy is chosen from the kind rather than
// the page assuming everything is a skill.
const isBossRace = computed(() => liveEvent.value.metricKind === 'boss');


const metricName = computed(() => metricLabel(liveEvent.value.metric, liveEvent.value.metricKind));

// Above this many entrants the standings stop being the roster and the
// participants page earns its link back.
const PARTICIPANTS_WORTH_A_LINK = 10;

const rankedBy = computed(() => rankedByLabel(liveEvent.value.metric, liveEvent.value.metricKind));

// Null for a boss race, which has no icon to draw — see Support/metrics.js.
// Through the composable, not the bare helper: an admin can override a
// boss icon and that override is a prop, not a committed file.
const iconFor = useMetricIcon();
const metricIcon = computed(() => iconFor(liveEvent.value.metric, liveEvent.value.metricKind));

const status = computed(() => eventStatus(liveEvent.value));

const breadcrumbs = computed(() => [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: liveEvent.value.title },
]);

function goToProfile() {
    router.visit('/settings/connections');
}

// One shared channel per event; this page listens for 'standings'. The
// connection handling lives in the composable because bingo and the board
// need exactly the same thing.
const { streaming, stale } = useEventStream({
    // A finished race's numbers cannot change. Holding a PHP worker open to
    // watch them not change is the one cost this feature has, so don't.
    url: () => (status.value === 'ended' || !props.canStream ? null : `/events/${liveEvent.value.id}/stream`),
    event: 'standings',
    onMessage: (payload) => {
        rows.value = payload.standings;

        // Merged, not replaced, so a field the channel does not know about
        // survives the first push.
        if (payload.event) liveEvent.value = { ...liveEvent.value, ...payload.event };
    },
});

</script>
