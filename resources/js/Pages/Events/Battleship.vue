<template>
    <event-seo-head :event="liveEvent" />

    <u-main>
        <u-page>
            <u-container class="py-6 sm:py-8">
                <u-breadcrumb :items="breadcrumbs" class="mb-4" />

                <event-page-header>
                    <event-type-heading :event="liveEvent" :streaming="streaming" :stale="stale" :share-visits="shareVisits">
                        <template #meta>
                            <span class="inline-flex items-center gap-1.5">
                                <u-icon name="i-lucide-grid-3x3" class="size-4 shrink-0" />
                                {{ $t('battleship.size_meta', { size }) }}
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <u-icon name="i-lucide-trophy" class="size-4 shrink-0" />
                                {{ $t('battleship.rule_meta') }}
                            </span>
                        </template>
                    </event-type-heading>

                    <template #actions>
                        <u-button
                            :href="`/events/${liveEvent.id}/participants`"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-users-round"
                            :label="$t('participants.open')"
                        />
                        <join-event-button
                            v-if="!joined && !needsInvite && !isPaused && status !== 'ended' && !isFull"
                            :event-id="liveEvent.id"
                            :needs-team="needsTeam"
                            :teams="teamOptions" :entry="teamEntry"
                            :quiet="canEdit || isCaptain"
                            size="sm"
                        />
                        <u-button
                            v-if="summarised && !hasSettledWinner(liveFinishes)"
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-scroll-text"
                            :label="$t('events.summary_title')"
                            :loading="summaryLoading"
                            @click="showSummary"
                        />
                        <share-event-button :event="liveEvent" :visits="shareVisits" class="hidden lg:inline-flex" />
                        <event-manage-menu v-if="canEdit" :items="manageItems" @select="onManage" />
                        <event-more-menu v-if="joined" :items="moreItems" @select="onMore" />
                    </template>
                </event-page-header>

                <event-notices
                    :event="liveEvent"
                    :finishes="liveFinishes"
                    :winner-note="winnerNote"
                    :winner-score="winnerScore"
                    :can-edit="canEdit"
                    :viewing-as-admin="viewingAsAdmin"
                    :admin-edit-url="adminEditUrl"
                    :webhook-failed-at="webhookFailedAt"
                    :summarised="summarised"
                    :summary-loading="summaryLoading"
                    :load-summary="loadSummary"
                    @summary="showSummary"
                    class="mb-6"
                />

                <client-only>
                    <event-summary-modal v-if="summary" v-model:open="summaryOpen" :summary="summary" />
                </client-only>

                <client-only>
                    <event-launchpad v-if="launchpad" :event="liveEvent" :launchpad="launchpad" class="mb-6" @settings="openSettings" />
                </client-only>

                <div v-if="pending.length" class="hidden sm:block mb-6">
                    <review-queue-bar :claims="pending" @open="reviewAll" />
                </div>

                <invite-code-card v-if="needsInvite && status !== 'ended'" :event-id="event.id" class="mb-6" />

                <u-alert
                    v-if="notice"
                    :color="notice.color"
                    variant="subtle"
                    :icon="notice.icon"
                    :title="$t(`battleship.${notice.key}`)"
                    :description="notice.desc ? $t(`battleship.${notice.desc}`) : undefined"
                    :actions="canEdit && notice.key === 'blocked_teams' ? [{ label: $t('battleship.pick_teams'), color: 'neutral', variant: 'outline', onClick: () => openSettings('teams') }] : notice.key === 'no_team' && teamEntry.choices.length ? [{ label: $t('events.choose_team'), color: 'neutral', variant: 'outline', onClick: () => (showTeamEntry = true) }] : undefined"
                    orientation="horizontal"
                    class="mb-6"
                />

                <u-alert
                    v-if="randomShips.length"
                    color="warning"
                    variant="subtle"
                    icon="i-lucide-dices"
                    :title="$t('battleship.random_title')"
                    :description="$t('battleship.random_desc', { ships: shipNames(randomShips) })"
                    :close="true"
                    class="mb-6"
                    data-random-fleet
                    @update:open="closeRandom"
                />

                <section class="space-y-4 sm:space-y-6" data-battle>
                    <battle-score :battle="battle" :my-team-id="myTeamId" :flag-of="flagOf" :starts-at="startsAt" :starts-event="canEdit ? liveEvent.id : null" />
                    <fleet-peek v-if="isAdmin && !battle.revealed && battle.teams.length" :event-id="liveEvent.id" :battle="battle" :is-playing="Boolean(myTeamId)" :flag-of="flagOf" />

                    <client-only v-if="!battle.dealtAt">
                        <div v-if="setsUp && fleet" class="grid grid-cols-2 gap-2 sm:inline-grid" role="group" :aria-label="$t('battleship.setup_tabs')">
                            <u-button
                                v-for="side in ['tasks', 'fleet']"
                                :key="side"
                                class="justify-center"
                                color="neutral"
                                :icon="side === 'tasks' ? 'i-lucide-list-checks' : 'i-lucide-ship'"
                                :variant="setupTab === side ? 'solid' : 'outline'"
                                :aria-pressed="setupTab === side"
                                :label="$t(side === 'tasks' ? 'battleship.tasks_title' : 'battleship.your_fleet')"
                                @click="setupTab = side"
                            />
                        </div>
                        <task-board
                            v-if="setsUp && (!fleet || setupTab === 'tasks')"
                            :size="size"
                            :squares="squares"
                            :quick="quick"
                            :filling="filling"
                            :hosting="canEdit"
                            @select="openTask"
                            @fill="fillTasks"
                            @list="showTasks = true"
                        />
                        <fleet-placer
                            v-else-if="fleet && status !== 'ended'"
                            :task-icons="taskIcons"
                            :event-id="liveEvent.id"
                            :size="size"
                            :saved="fleet"
                            :starts-at="startsAt"
                            :locked="myTeam?.ready ?? false"
                            :is-captain="isCaptain"
                        />
                    </client-only>

                    <div v-else class="grid grid-cols-[minmax(0,1fr)] gap-4 lg:grid-cols-[minmax(0,min(58%,max(30rem,100svh-12.5rem)))_minmax(0,1fr)] lg:gap-8">
                        <div class="min-w-0">
                            <div class="mb-3 grid grid-cols-2 gap-2 lg:hidden" role="group" :aria-label="$t('battleship.teams_playing')">
                                <u-button
                                    v-for="side in seas"
                                    :key="side.key"
                                    class="min-w-0 justify-center"
                                    color="neutral"
                                    :variant="tab === side.key ? 'solid' : 'outline'"
                                    :aria-pressed="tab === side.key"
                                    :label="side.tab"
                                    @click="tab = side.key"
                                />
                            </div>

                            <div ref="farSea" class="scroll-mt-18" :class="tab === 'far' ? '' : 'max-lg:hidden'" data-sea="far">
                                <div class="mb-2 flex h-6 items-center gap-3 max-lg:hidden">
                                    <h2 class="shrink-0 text-base! font-semibold text-highlighted">{{ seas[0].title }}</h2>
                                    <p class="ml-auto truncate text-sm text-muted">{{ pointed ?? $t('battleship.sea_hint') }}</p>
                                </div>
                                <battle-sea
                                    class="max-sm:-mx-4 max-sm:border-x-0"
                                    :size="size"
                                    :ships="seas[0].ships"
                                    :shots="seas[0].shots"
                                    :flag="seas[0].flag"
                                    :squares="squares"
                                    :selected="quick.position ?? picked?.position ?? null"
                                    :hovered="hoveredTask"
                                    :near="near"
                                    @select="select"
                                    @menu="onSquareMenu"
                                    @hover="hoveredSquare = $event"
                                />
                            </div>
                            <battle-sea v-if="tab === 'near'" class="max-sm:-mx-4 max-sm:border-x-0 lg:hidden" data-sea="near-tab" :size="size" :ships="seas[1].ships" :shots="seas[1].shots" :flag="seas[1].flag" />
                        </div>

                        <!-- As tall as the sea on a wide screen: the task on top, your own waters and the log under it. -->
                        <div class="lg:relative">
                            <div class="flex flex-col gap-6 lg:absolute lg:inset-0">
                                <square-panel
                                    v-if="picked"
                                    class="lg:flex-1"
                                    :class="tab === 'far' ? '' : 'max-lg:hidden'"
                                    :event-id="liveEvent.id"
                                    :battle="battle"
                                    :square="picked"
                                    :my-team-id="myTeamId"
                                    :my-claim="claims[picked.position] ?? null"
                                    :progress="progress[picked.position] ?? 0"
                                    :can-fire="canFire"
                                    :can-edit="offersEdit(picked.position)"
                                    :is-captain="isCaptain"
                                    :allow-alts="liveEvent.allow_alts ?? true"
                                    :reviewable="judged.filter((claim) => claim.position === picked.position)"
                                    @close="selected = null"
                                    @edit="editTask(picked.position)"
                                    @review="reviewOne"
                                />
                                <task-list
                                    v-show="!picked"
                                    class="lg:flex-1"
                                    :class="tab === 'far' ? '' : 'max-lg:hidden'"
                                    :squares="openSquares"
                                    :size="size"
                                    :near="near"
                                    :progress="progress"
                                    :can-fire="canFire"
                                    @select="select"
                                    @hover="hoveredTask = $event"
                                />

                                <div class="flex shrink-0 gap-4 lg:h-52 xl:h-64">
                                    <div class="flex min-w-0 flex-col max-lg:hidden" data-sea="near">
                                        <h2 class="mb-2 text-sm! font-semibold text-highlighted">{{ seas[1].title }}</h2>
                                        <battle-sea class="lg:size-44 xl:size-56" :size="size" :ships="seas[1].ships" :shots="seas[1].shots" :flag="seas[1].flag" />
                                    </div>
                                    <ship-log class="min-w-0 flex-1" :battle="battle" :my-team-id="myTeamId" :flag-of="flagOf" />
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <p v-if="!battle.dealtAt && status !== 'ended' && !notice && !fleet && !setsUp" class="mt-4 text-sm text-muted">{{ $t('battleship.starts_when') }}</p>
                <ul v-else-if="battle.dealtAt && status !== 'ended'" class="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm text-muted" :aria-label="$t('board.information')">
                    <li v-for="fact in facts" :key="fact.icon" class="flex items-start gap-2">
                        <u-icon :name="fact.icon" class="mt-0.5 size-4 shrink-0" />
                        <span>{{ fact.text }}</span>
                    </li>
                </ul>

                <host-invite-card :event-id="liveEvent.id" :access-mode="liveEvent.access_mode" :can-edit="canEdit" class="mt-6" />

                <review-queue-bar placement="sticky" :claims="pending" @open="reviewAll" />
            </u-container>
        </u-page>

        <client-only>
            <template v-if="canEdit">
                <board-settings-modal
                    v-model:open="showSettings"
                    :board="liveEvent"
                    :webhook-url="webhookUrl"
                    :announcements="announcements"
                    :initial-tab="settingsTab"
                    :finishes="liveFinishes"
                />
                <tile-list-editor
                    v-model:open="showTasks"
                    :event-id="liveEvent.id"
                    type="BATTLESHIP"
                    :items="squares"
                    :total="size * size"
                    :reviewing="reviewingFill"
                    :locked="status === 'ended'"
                />
                <bingo-review-modal v-model:open="showReview" :event-id="liveEvent.id" path="battleship/shots" :claims="reviewing ? [reviewing] : pending" />
            </template>
            <task-dialog
                v-if="openedTask"
                v-model:open="showTask"
                :square="openedTask"
                :title="taskName(openedTask.position)"
                :can-edit="offersEdit(openedTask.position)"
                @edit="editOpenedTask"
            />
            <quick-fill-panel v-if="mayEdit" :quick="quick" />
            <admin-edit-warning v-if="adminQuickFill" :warning="adminWarning" />
        </client-only>
    </u-main>

    <client-only>
        <team-entry-modal v-model:open="showTeamEntry" :event-id="liveEvent.id" :teams="teamOptions" :entry="teamEntry" />
    </client-only>
</template>

<script setup>
import { computed, defineAsyncComponent, onMounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { dropQueryParam, takeQueryParam } from '@/Support/queryParam';
import { eventStatus, hasSettledWinner } from '@/Support/board';
import { celebrate } from '@/Support/celebrate';
import { DETAIL_CLOSES_IN } from '@/Support/quickFill';
import { cellsOf, coordinate, squaresNearHits } from '@/Support/battleship';
import { useAuth } from '@/Composables/useAuth';
import { shipNames } from '@/Composables/useFleet';
import { useAdminWarning } from '@/Composables/useAdminWarning';
import { useQuickFill } from '@/Composables/useQuickFill';
import { useEventSummary } from '@/Composables/useEventSummary';
import { useEventStream } from '@/Composables/useEventStream';
import { versionWatch } from '@/Support/versionWatch';
import { useLaunchpadState } from '@/Composables/useLaunchpadState';
import BattleScore from '@/Components/Battleship/BattleScore.vue';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import FleetPeek from '@/Components/Battleship/FleetPeek.vue';
import FleetPlacer from '@/Components/Battleship/FleetPlacer.vue';
import ShipLog from '@/Components/Battleship/ShipLog.vue';
import SquarePanel from '@/Components/Battleship/SquarePanel.vue';
import TaskBoard from '@/Components/Battleship/TaskBoard.vue';
import TaskList from '@/Components/Battleship/TaskList.vue';
import ClientOnly from '@/Components/ClientOnly.vue';
import EventManageMenu from '@/Components/EventManageMenu.vue';
import EventMoreMenu from '@/Components/EventMoreMenu.vue';
import EventNotices from '@/Components/EventNotices.vue';
import EventPageHeader from '@/Components/EventPageHeader.vue';
import EventSeoHead from '@/Components/EventSeoHead.vue';
import EventTypeHeading from '@/Components/EventTypeHeading.vue';
import HostInviteCard from '@/Components/HostInviteCard.vue';
import InviteCodeCard from '@/Components/InviteCodeCard.vue';
import JoinEventButton from '@/Components/JoinEventButton.vue';
import TeamEntryModal from '@/Components/TeamEntryModal.vue';
import { NO_TEAM_ENTRY } from '@/Support/teamSelect';
import ReviewQueueBar from '@/Components/ReviewQueueBar.vue';
import ShareEventButton from '@/Components/ShareEventButton.vue';

const EventSummaryModal = defineAsyncComponent(() => import('@/Components/EventSummaryModal.vue'));
const EventLaunchpad = defineAsyncComponent(() => import('@/Components/EventLaunchpad.vue'));
const BoardSettingsModal = defineAsyncComponent(() => import('@/Components/BoardSettingsModal.vue'));
const BingoReviewModal = defineAsyncComponent(() => import('@/Components/BingoReviewModal.vue'));
const QuickFillPanel = defineAsyncComponent(() => import('@/Components/QuickFillPanel.vue'));
const AdminEditWarning = defineAsyncComponent(() => import('@/Components/AdminEditWarning.vue'));
const TaskDialog = defineAsyncComponent(() => import('@/Components/Battleship/TaskDialog.vue'));
const TileListEditor = defineAsyncComponent(() => import('@/Components/TileListEditor.vue'));

const props = defineProps({
    event: { type: Object, required: true },
    // Public: the shots, and the ships that have been sunk. See BattleshipService::state().
    battle: { type: Object, required: true },
    // Who did what, once the event is over. See EventSummaryService.
    summary: { type: Object, default: null },
    squares: { type: Array, default: () => [] },
    myTeamId: { type: String, default: null },
    isCaptain: { type: Boolean, default: false },
    // This viewer's own ships, and what their team claimed by position.
    fleet: { type: Array, default: null },
    taskIcons: { type: Array, default: () => [] },
    claims: { type: Object, default: () => ({}) },
    progress: { type: Object, default: () => ({}) },
    finishes: { type: Array, default: () => [] },
    pending: { type: Array, default: () => [] },
    settled: { type: Array, default: () => [] },
    needsInvite: { type: Boolean, default: false },
    canStream: { type: Boolean, default: true },
    needsTeam: { type: Boolean, default: false },
    teamOptions: { type: Array, default: () => [] },
    // The event's own teams and whether this reader may still pick, see EventParticipationService::teamEntry().
    teamEntry: { type: Object, default: () => NO_TEAM_ENTRY },
    joined: { type: Boolean, default: false },
    canEdit: { type: Boolean, default: false },
    // An admin who does not host this: edits a task in place, through the admin routes.
    adminQuickFill: { type: Boolean, default: false },
    shareVisits: { type: Number, default: null },
    webhookUrl: { type: String, default: null },
    webhookFailedAt: { type: String, default: null },
    announcements: { type: Object, default: null },
    launchpad: { type: Object, default: null },
    viewingAsAdmin: { type: Boolean, default: false },
    adminEditUrl: { type: String, default: null },
});

// The props for the first paint and after every visit, the live channel in between.
function live(source, copy) {
    const value = ref(copy(source()));
    watch(source, (next) => (value.value = copy(next)));

    return value;
}

const liveEvent = live(() => props.event, (value) => ({ ...value }));
const battle = live(() => props.battle, (value) => value);
const squares = live(() => props.squares, (value) => value);
const liveFinishes = live(() => props.finishes, (value) => [...value]);

const page = usePage();
const { isAdmin } = useAuth();
const status = computed(() => eventStatus(liveEvent.value));
const summarised = computed(() => status.value === 'ended');
const { summary, isOpen: summaryOpen, loading: summaryLoading, load: loadSummary, show: showSummary } = useEventSummary(props);
// Only while it is still to come: a battle that waits for a team or a task has no known start.
const startsAt = computed(() => (status.value === 'upcoming' ? liveEvent.value.start_date : null));
const isPaused = computed(() => Boolean(liveEvent.value.paused_at));
const size = computed(() => battle.value.size);
// Both places are taken by teams this viewer is not on and cannot join.
const isFull = computed(() => (props.needsTeam || !page.props.auth?.user) && battle.value.teams.length >= 2 && !props.teamEntry.hostAssigns && !props.teamEntry.playersPick);

const breadcrumbs = computed(() => [
    { label: trans('nav.home'), icon: 'i-lucide-house', href: '/' },
    { label: trans('nav.events'), href: '/events' },
    { label: liveEvent.value.title },
]);

// -------------------------------------------------------------- the seas

const myTeam = computed(() => battle.value.teams.find((team) => team.id === props.myTeamId) ?? null);
// The waters on the right, or in the second tab: your own, or the first team's for a spectator.
const nearTeam = computed(() => myTeam.value ?? battle.value.teams[0]);
const farTeam = computed(() => battle.value.teams.find((team) => team.id !== nearTeam.value?.id) ?? null);

const flagOf = (teamId) => (teamId === nearTeam.value?.id ? '#c0392b' : '#2d6cc0');

function sea(key, team) {
    const own = new Map((team?.id === props.myTeamId ? props.fleet ?? [] : []).map((ship) => [ship.name, ship]));

    return {
        key,
        title: props.myTeamId
            ? trans(key === 'near' ? 'battleship.your_waters' : 'battleship.enemy_waters')
            : trans('battleship.waters_of', { team: team?.name ?? '' }),
        // Two spectator tabs side by side: only the name tells them apart on a phone.
        tab: props.myTeamId ? trans(key === 'near' ? 'battleship.your_waters' : 'battleship.enemy_waters') : team?.name ?? '',
        flag: flagOf(team?.id),
        ships: (team?.ships ?? []).map((ship) => ({
            ...ship,
            ...(ship.position === null ? own.get(ship.name) : null),
            shown: own.size > 0 || battle.value.revealed,
        })),
        shots: battle.value.shots.filter((shot) => shot.teamId !== team?.id),
    };
}

const seas = computed(() => [sea('far', farTeam.value), sea('near', nearTeam.value)]);
const tab = ref('far');

const canFire = computed(() => Boolean(props.myTeamId && battle.value.dealtAt && !isPaused.value && status.value === 'live'));

const near = computed(() => {
    if (!canFire.value) return new Set();

    const { shots, ships } = seas.value[0];
    const sunk = new Set(ships.filter((ship) => ship.sunk).flatMap((ship) => cellsOf(ship, size.value)));

    return squaresNearHits(
        shots.filter((shot) => shot.result === 'HIT').map((shot) => shot.position),
        sunk,
        new Set(shots.map((shot) => shot.position)),
        size.value,
    );
});

const selected = ref(null);
const picked = computed(() => squares.value.find((square) => square.position === selected.value) ?? null);

const hoveredSquare = ref(null);
const hoveredTask = ref(null);
const pointed = computed(() => {
    const square = squares.value.find((s) => s.position === hoveredSquare.value);

    return square ? `${coordinate(square.position, size.value)}: ${square.label ?? trans('battleship.square_empty')}` : null;
});

const openSquares = computed(() => {
    if (!props.myTeamId) return squares.value;

    const fired = new Set(seas.value[0].shots.map((shot) => shot.position));

    return squares.value.filter((square) => !fired.has(square.position));
});

const farSea = ref(null);

function select(position) {
    selected.value = position;
    hoveredTask.value = null;

    // On a phone the task opens under the sea; bring both into view.
    if (!window.matchMedia('(min-width: 1024px)').matches) farSea.value?.scrollIntoView({ block: 'start', behavior: 'smooth' });
}

const facts = computed(() => [
    { icon: 'i-lucide-crosshair', text: trans('battleship.info_finish') },
    { icon: 'i-lucide-equal', text: trans('battleship.info_same_tasks') },
    { icon: battle.value.requiresApproval ? 'i-lucide-gavel' : 'i-lucide-zap', text: trans(battle.value.requiresApproval ? 'bingo.info_reviewed' : 'bingo.info_instant') },
    ...(battle.value.freeShotEvery ? [{ icon: 'i-lucide-bomb', text: trans('battleship.free_shot_rule', { count: battle.value.freeShotEvery }) }] : []),
]);

// The last ship going down speaks for itself; a win on the score does not.
const winnerScore = computed(() => {
    const { teams } = battle.value;
    const sunk = (team) => team.ships.filter((ship) => ship.sunk).length;
    if (status.value !== 'ended' || teams.length !== 2 || teams.some((team) => sunk(team) === team.ships.length)) return [];

    // Each team's score lies in the other one's waters.
    const [first, second] = teams.map((team, i) => ({ sunk: sunk(teams[1 - i]), hits: team.hits })).sort((a, b) => b.sunk - a.sunk || b.hits - a.hits);
    const onSunk = first.sunk !== second.sunk;

    return [
        { label: trans('battleship.score_sunk'), score: [first.sunk, second.sunk], decided: onSunk },
        { label: trans('battleship.score_hits'), score: [first.hits, second.hits], decided: !onSunk },
    ];
});
const winnerNote = computed(() => (winnerScore.value.length && !liveEvent.value.closed_at ? trans('battleship.time_up') : null));

/** The one thing about this battle a reader has to know before anything else. */
const notice = computed(() => {
    if (status.value === 'ended') {
        if (!battle.value.dealtAt) return { key: 'never_started', color: 'neutral', icon: 'i-lucide-anchor' };

        return liveFinishes.value.length ? null : { key: 'draw', desc: 'draw_desc', color: 'neutral', icon: 'i-lucide-equal' };
    }

    if (battle.value.dealtAt) return null;
    if ((status.value === 'live' || (props.canEdit && battle.value.blocker === 'teams')) && battle.value.blocker) return { key: `blocked_${battle.value.blocker}`, color: 'warning', icon: 'i-lucide-triangle-alert' };
    if (status.value === 'live') return { key: 'starting', color: 'primary', icon: 'i-lucide-hourglass' };

    return props.joined && !props.myTeamId && !props.canEdit ? { key: props.teamEntry.hostAssigns ? 'team_waiting' : 'no_team', color: 'warning', icon: 'i-lucide-users' } : null;
});

// ------------------------------------------------------------------ live

const claimsChanged = versionWatch();
const progressChanged = versionWatch();

const { streaming, stale } = useEventStream({
    url: () => (status.value === 'ended' || !props.canStream ? null : `/events/${liveEvent.value.id}/stream`),
    event: 'battleship',
    onMessage: (payload) => {
        if (payload.event) liveEvent.value = { ...liveEvent.value, ...payload.event };
        if (payload.battle) battle.value = payload.battle;
        // Empty until the start, while a host already has the list.
        if (payload.squares?.length) squares.value = payload.squares;
        if (payload.finishes) liveFinishes.value = payload.finishes;

        // The channel is the same for everybody; what your own team claimed or counted is not on it.
        const claims = claimsChanged(payload.claims_version);
        const progress = progressChanged(payload.progress_version);
        if (claims) router.reload({ only: ['claims', 'progress', 'pending', 'settled'] });
        else if (progress && props.myTeamId) router.reload({ only: ['progress'] });
    },
});

// Told to a captain who was late, until they close it. Kept in this browser.
const randomKey = `battleship-random:${props.event.id}`;
const randomSeen = ref(true);
const randomShips = computed(() => (props.isCaptain && !randomSeen.value && battle.value.dealtAt && status.value !== 'ended'
    ? (props.fleet ?? []).filter((ship) => ship.random)
    : []));

onMounted(() => {
    try {
        randomSeen.value = localStorage.getItem(randomKey) !== null;
    } catch (error) {
        console.error(error);
        randomSeen.value = false;
    }
});

function closeRandom() {
    randomSeen.value = true;
    try {
        localStorage.setItem(randomKey, '1');
    } catch (error) {
        console.error(error);
    }
}

// A fleet that was not finished has just been completed at random.
watch(() => battle.value.dealtAt, (now, before) => {
    if (now && !before) router.reload({ only: ['fleet', 'launchpad'] });
});

// The fleets are shown once it is over, and the channel stops there.
watch(status, (now) => {
    if (now === 'ended' && !battle.value.revealed) router.reload();
});

watch(() => liveFinishes.value[0], (now, before) => {
    if (now && !before && !now.provisional && now.teamId === props.myTeamId) celebrate(page.props.auth?.user?.display, 'BATTLESHIP');
});

// ------------------------------------------------------------- host side

const emptySquares = computed(() => squares.value.filter((square) => !square.label).length);
const mayEdit = computed(() => props.canEdit || props.adminQuickFill);
const setsUp = computed(() => mayEdit.value && !battle.value.dealtAt && status.value !== 'ended');
const setupTab = ref(props.canEdit && emptySquares.value ? 'tasks' : 'fleet');

// Before the start a task has no square of its own yet, only a number.
const taskName = (at) => (battle.value.dealtAt ? coordinate(at, size.value) : trans('battleship.task_n', { n: at + 1 }));

const quick = useQuickFill({
    kind: 'battleship',
    eventId: () => liveEvent.value.id,
    records: squares,
    total: () => squares.value.length,
    reload: ['battle', 'squares', 'taskIcons', 'launchpad'],
    base: () => `${props.adminQuickFill ? '/admin' : ''}/events/${liveEvent.value.id}`,
    name: (at) => taskName(at),
    locked: (square) => isFiredAt(square.position),
});

const adminWarning = useAdminWarning({ applies: () => props.adminQuickFill, eventId: () => liveEvent.value.id });

const isFiredAt = (position) => battle.value.shots.some((shot) => shot.position === position);
const offersEdit = (position) => mayEdit.value && status.value !== 'ended' && !isFiredAt(position);

function editTask(position) {
    adminWarning.guard(() => quick.open(position));
}

const openedAt = ref(null);
const showTask = ref(false);
const openedTask = computed(() => squares.value.find((square) => square.position === openedAt.value) ?? null);

/** An empty square has nothing to read, so it goes straight to the editor. */
function openTask(position) {
    if (!squares.value.find((square) => square.position === position)?.label) {
        editTask(position);

        return;
    }

    openedAt.value = position;
    showTask.value = true;
}

function editOpenedTask() {
    showTask.value = false;
    setTimeout(() => editTask(openedAt.value), DETAIL_CLOSES_IN);
}

function onSquareMenu(event, position) {
    if (!offersEdit(position)) return;

    event.preventDefault();
    editTask(position);
}

const filling = ref(false);
const reviewingFill = ref(false);
const showTasks = ref(false);

function fillTasks() {
    router.post(`/events/${liveEvent.value.id}/battleship/fill`, {}, {
        preserveScroll: true,
        onStart: () => (filling.value = true),
        onSuccess: () => {
            reviewingFill.value = true;
            showTasks.value = true;
        },
        onError: (errors) => console.error(errors),
        onFinish: () => (filling.value = false),
    });
}

const settingsTab = ref('basics');
const showSettings = ref(false);

function openSettings(tabName) {
    settingsTab.value = tabName;
    showSettings.value = true;
}

const { local: launchpadState, load: loadLaunchpad, save: saveLaunchpad } = useLaunchpadState(props.event.id);

onMounted(() => {
    loadLaunchpad();

    if (!props.canEdit) return;

    const settings = takeQueryParam('settings');
    if (settings) openSettings(settings);
    if (new URLSearchParams(window.location.search).get('setup') === 'tiles') showTasks.value = true;
});

watch(showTasks, (open) => {
    if (open) return;
    dropQueryParam('setup');
    reviewingFill.value = false;
});

const showReview = ref(false);
const reviewingId = ref(null);
const judged = computed(() => [...props.pending, ...props.settled]);
const reviewing = computed(() => judged.value.find((claim) => claim.id === reviewingId.value) ?? null);

function reviewAll() {
    reviewingId.value = null;
    showReview.value = true;
}

function reviewOne(claim) {
    reviewingId.value = claim.id;
    showReview.value = true;
}

const manageItems = computed(() => [
    ...(props.launchpad && launchpadState.value.hidden ? [{ key: 'launchpad', label: trans('launchpad.show'), icon: 'i-lucide-rocket' }] : []),
    { key: 'tasks', label: trans('battleship.tasks_open'), icon: 'i-lucide-list-ordered' },
    { key: 'settings', label: trans('board.event_settings'), icon: 'i-lucide-settings' },
    { key: 'status', label: trans('events.status_menu'), icon: 'i-lucide-circle-play' },
    { key: 'review', label: trans('bingo.review_queue'), icon: 'i-lucide-gavel', badge: props.pending.length },
]);

function onManage(key) {
    if (key === 'launchpad') saveLaunchpad({ hidden: false });
    if (key === 'tasks') showTasks.value = true;
    if (key === 'settings') openSettings('basics');
    if (key === 'status') openSettings('danger');
    if (key === 'review') reviewAll();
}

const showTeamEntry = ref(false);

const moreItems = computed(() => [
    ...(props.teamEntry.canChange ? [{ key: 'team', label: trans('events.team_change'), icon: 'i-lucide-users' }] : []),
    { key: 'leave', label: trans('events.leave_event'), icon: 'i-lucide-log-out', color: 'error' },
]);

function onMore(key) {
    if (key === 'team') showTeamEntry.value = true;
    if (key !== 'leave') return;

    router.delete(`/events/${liveEvent.value.id}/join`, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
    });
}
</script>
