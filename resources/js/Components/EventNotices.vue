<template>
    <div v-if="hasNotice" class="space-y-3">
        <!-- An admin looking at an event they do not host. The public side
             gives them no controls at all — deliberately — and said nothing
             about where the power went, so it read as buttons going missing.
             This is the only place the two sides are joined up. -->
        <u-alert v-if="adminEditUrl" color="neutral" variant="subtle" icon="i-lucide-shield" :description="$t('events.open_in_admin_hint')">
            <template #actions>
                <u-button
                    :href="adminEditUrl"
                    color="neutral"
                    variant="outline"
                    size="xs"
                    icon="i-lucide-external-link"
                    :label="$t('events.open_in_admin')"
                />
            </template>
        </u-alert>

        <!-- Reading somebody else's private event on an admin's pass.
             The power is deliberate (BoardAccessService::canBypass) and
             moderating is what it is for, but exercising it silently is a
             different thing from having it. /teams has said this out loud
             since it was built; an invite-only clan event is at least as
             good a place to say it. -->
        <u-alert
            v-if="viewingAsAdmin && !adminEditUrl"
            color="neutral"
            variant="subtle"
            icon="i-lucide-eye"
            :description="$t('events.viewing_as_admin')"
        />

        <!-- The channel link is dead, and only the host can fix it.
             Discord answers a deleted webhook with a 404 and the app
             swallows it by design — the pause still pauses — so without
             this the event just stops announcing and nobody finds out.
             Measured against a real server on 2026-09-07; before that it was
             not even a log line.

             Host-only, and the prop is null for everybody else: the field it
             is about lives in a settings tab a player cannot open, so to
             them it would be a warning about something they cannot act on.
             Above the paused banner on purpose — a dead webhook is the
             reason the clan never heard about that pause. -->
        <u-alert
            v-if="canEdit && webhookFailedAt"
            color="error"
            variant="subtle"
            icon="i-lucide-webhook"
            :title="$t('events.webhook_broken_title')"
            :description="$t('events.webhook_broken_body')"
        />

        <!-- On hold, said once and where everybody looks.
             Here rather than on each event page for the same reason the
             save-as-template prompt is: this component is the one thing all
             three types share, and a pause means the same thing on a race as
             on a bingo card. The status dot already says "paused"; this says
             what that costs, because "can I still claim this?" is the next
             question and a coloured word does not answer it. -->
        <u-alert
            v-if="status === 'paused'"
            color="warning"
            variant="subtle"
            icon="i-lucide-pause"
            :description="pausedDescription"
        >
            <!-- The host who paused it gets the way back on the banner
                 itself. Resuming lived four clicks deep in a settings tab
                 called "Danger zone", which is where you go to end an
                 event, not to un-pause one you paused ten minutes ago. -->
            <template v-if="canEdit" #actions>
                <u-button
                    color="warning"
                    variant="solid"
                    size="xs"
                    icon="i-lucide-play"
                    :label="$t('events.danger_resume_cta')"
                    :loading="resuming"
                    @click="resume"
                />
            </template>
        </u-alert>

        <!-- Everyone sees this, not only the person it happened to. -->
        <div
            v-if="winnerPlaces"
            ref="winner"
            class="winner-room scroll-mt-20"
            :class="entrance && `winner-room--${entrance}`"
            @animationend="onAnimationEnd"
        >
            <event-winner-card
                class="min-h-0"
                :places="winnerPlaces"
                :team="event.mode === 'TEAM'"
                :event-title="event.title"
                :finished-at="winnerPlaces[0].finishedAt"
                :note="winnerNote ?? (event.closed_at ? null : $t('events.winner_board_open', { count: winnerPlaces.length }))"
                :score="winnerScore"
                :replayable="replayable"
                :summarised="summarised"
                :summary-loading="summaryLoading"
                :load-summary="loadSummary"
                @replay="$emit('replay')"
                @summary="$emit('summary')"
            />
        </div>

        <!-- The moment a host knows whether the format was worth keeping.
             Here rather than on each event page because this component is
             the one thing all three of them share, and it already works out
             whether the event has ended. -->
        <u-alert v-if="canEdit && status === 'ended'" color="neutral" variant="subtle" icon="i-lucide-layout-template">
            <template #description>
                <div class="flex items-center justify-between gap-3 flex-wrap">
                    <span class="text-sm">{{ $t('blueprints.finished_prompt') }}</span>
                    <client-only>
                        <blueprint-save-modal :event-id="event.id" :event-title="event.title" />
                    </client-only>
                </div>
            </template>
        </u-alert>
    </div>
</template>

<script setup>
/**
 * The banners an event page puts under its header.
 *
 * Split out of EventTypeHeading on 2026-09-02: the heading is the `flex-1`
 * half of a row whose other half is the action bar, so everything inside it
 * — a full-width alert included — stopped where the buttons began. A notice
 * about admin powers or a paused event is page-wide news and now gets the
 * page's width, while the heading keeps only what belongs beside the
 * buttons.
 */
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { eventStatus, hasSettledWinner } from '@/Support/board';
import ClientOnly from '@/Components/ClientOnly.vue';
import BlueprintSaveModal from '@/Components/BlueprintSaveModal.vue';
import EventWinnerCard from '@/Components/EventWinnerCard.vue';

const props = defineProps({
    event: { type: Object, required: true },
    // Whether this viewer runs the event. Only a host is offered the
    // save-as-template prompt, and the resume button on the paused banner.
    canEdit: { type: Boolean, default: false },
    // Set when the only reason this page opened is a site-admin pass.
    viewingAsAdmin: { type: Boolean, default: false },
    // Where an admin who does not host this event goes to change it. Null
    // for everybody else, including an admin who does host it.
    adminEditUrl: { type: String, default: null },
    // The podium as it stands — see EventFinishService::places(). Empty
    // until somebody finishes, which is most of an event's life.
    finishes: { type: Array, default: () => [] },
    // This viewer's own settled place, marked on the winner banner.
    myRank: { type: Number, default: null },
    // Why the winner won, where the format has more to say than who finished.
    winnerNote: { type: String, default: null },
    // `[{ label, score: [winner, other], decided }]`, see EventWinnerCard.
    winnerScore: { type: Array, default: () => [] },
    // When Discord last refused a post from this event's webhook. Null for
    // a healthy webhook, for an event that never had one, and for every
    // viewer who cannot edit — the controller withholds it the same way it
    // withholds the URL itself.
    webhookFailedAt: { type: String, default: null },
    // What the winner panel offers once the event is over.
    replayable: { type: Boolean, default: false },
    summarised: { type: Boolean, default: false },
    summaryLoading: { type: Boolean, default: false },
    loadSummary: { type: Function, default: null },
});

defineEmits(['replay', 'summary']);

const status = computed(() => eventStatus(props.event));

/**
 * Nothing while the top of the podium can still change: a host approving the
 * second submission first would otherwise crown the wrong team while the real
 * winning claim sits in the review queue.
 */
const winnerPlaces = computed(() => {
    if (!hasSettledWinner(props.finishes)) return null;

    return props.finishes.map((place) => ({ ...place, anonymous: !place.userId && !place.teamId, mine: place.rank === props.myRank }));
});

/** How the banner is coming in: 'open' makes room for a new one, 'again' springs the one already there. */
const entrance = ref(null);
const winner = useTemplateRef('winner');

// Not immediate: a page opened after the finish shows the banner standing still.
watch(() => winnerPlaces.value !== null, (shown) => {
    entrance.value = shown ? 'open' : null;
});

function onAnimationEnd(event) {
    if (event.animationName === 'winner-spring') entrance.value = null;
}

/** For the viewer's own finish: brings the banner into view and springs it. */
async function celebrate() {
    if (!winner.value) return;

    if (entrance.value !== 'open') {
        entrance.value = null;
        await nextTick();
        void winner.value?.offsetWidth;
        entrance.value = 'again';
    }

    const { top } = winner.value.getBoundingClientRect();

    if (top < 80 || top > window.innerHeight * 0.5) {
        const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        winner.value.scrollIntoView({ block: 'start', behavior: still ? 'auto' : 'smooth' });
    }
}

defineExpose({ celebrate });

// Nothing to say is nothing to render — an empty wrapper would still hand
// the page its own margin.
const hasNotice = computed(() => Boolean(props.adminEditUrl)
    || props.viewingAsAdmin
    || (props.canEdit && Boolean(props.webhookFailedAt))
    || status.value === 'paused'
    || winnerPlaces.value !== null
    || (props.canEdit && status.value === 'ended'));

/**
 * The banner carries the host's reason when there is one. "Paused" answers
 * "can I still claim this?"; only the host can answer "for how long, and
 * why", and that is the question the clan actually asks in Discord.
 */
const pausedDescription = computed(() => (props.event.pause_reason
    ? trans('events.paused_banner_reason', { reason: props.event.pause_reason })
    : trans('events.paused_banner')));

const resuming = ref(false);

function resume() {
    resuming.value = true;

    router.patch(`/events/${props.event.id}/pause`, { paused: false, notify: true }, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
        onFinish: () => { resuming.value = false; },
    });
}
</script>
