<template>
    <!-- Dismissible until there is something to lose. This dialog is mostly
         a read, and trapping a reader behind a Cancel button to protect a form
         they never touched is the wrong trade — but a typed screenshot link is
         worth one deliberate click. -->
    <detail-dialog v-model:open="isOpen" :title="modalTitle" :dismissible="!hasTypedInput">
        <template #body>
            <!-- Where this tile sends you. The tile itself keeps a coloured
                 ring and a corner arrow and nothing else, and on a phone the
                 connector net is not drawn at all — so this is where "down to
                 81" is actually written. -->
            <u-alert
                v-if="jumpTarget !== null"
                class="mb-3"
                variant="subtle"
                :color="tile.type === 'SNAKE' ? 'error' : 'success'"
                :icon="tile.type === 'SNAKE' ? 'i-lucide-move-down' : 'i-lucide-move-up'"
                :description="$t(tile.type === 'SNAKE' ? 'board.detail_snake_to' : 'board.detail_ladder_to', { n: jumpTarget })"
            />

            <u-alert
                v-if="isReroll"
                class="mb-3"
                variant="subtle"
                color="info"
                icon="i-lucide-dices"
                :description="$t('board.detail_reroll')"
            />

            <!-- What the tile is asking for. The desktop sidebar has carried
                 this card all along and the dialog had none of it, so on a
                 phone — where the sidebar sits far below the board — tapping
                 a tile opened an action with no statement of the task. Same
                 block BingoClaimModal shows, for the same reason. -->
            <div v-if="tile?.task" class="flex items-start gap-3 pb-4 mb-3 border-b border-default">
                <img
                    v-if="tile.task.icon_url"
                    :src="tile.task.icon_url"
                    alt=""
                    class="size-10 object-contain shrink-0"
                />
                <u-icon v-else name="i-lucide-scroll-text" class="size-10 text-muted shrink-0" />
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-sm">{{ tile.task.title }}</p>
                    <p v-if="tile.task.description" class="text-xs text-muted mt-1 leading-relaxed">
                        {{ tile.task.description }}
                    </p>
                </div>
                <u-button
                    v-if="tile.task.wiki_url"
                    :href="tile.task.wiki_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    size="xs"
                    color="neutral"
                    variant="outline"
                    trailing-icon="i-lucide-external-link"
                    :label="$t('tile_editor.open_wiki_page')"
                    class="shrink-0"
                />
            </div>

            <!-- The bar this tile sets, stated where the claim is made — a
                 MANUAL claim is judged by the same one the plugin is. -->
            <p v-if="obtainNotice(tile?.obtain)" class="flex items-center gap-1.5 text-xs text-muted mb-3">
                <u-icon name="i-lucide-hand" class="size-3.5 shrink-0" />
                {{ $t(obtainNotice(tile.obtain, requiredCount), { n: requiredCount }) }}
            </p>
            <p v-if="minQuantity > 1" class="flex items-center gap-1.5 text-xs text-muted mb-3">
                <u-icon name="i-lucide-layers" class="size-3.5 shrink-0" />
                {{ $t('common.min_quantity_notice', { n: minQuantity }) }}
            </p>

            <!-- "2 of 5 done" — see BingoClaimModal for why it is here. -->
            <p v-if="requiredCount > 1 && tile?.obtain !== 'gather'" class="flex items-center gap-1.5 text-xs text-muted mb-3">
                <u-icon name="i-lucide-repeat" class="size-3.5 shrink-0" />
                {{ $t('common.progress_notice', { done: progress, total: requiredCount }) }}
            </p>

            <!-- Who has it and who is on the way — see TargetHolderList. -->
            <target-holder-list
                v-if="!isReroll"
                class="py-4 border-b border-default"
                :holders="detail?.holders ?? []"
                :in-progress="detail?.inProgress ?? []"
                :required-count="requiredCount"
                :loading="detailLoading"
            />

            <standing-here-list
                class="py-4 border-b border-default"
                :players="standingHere"
                :named="namesArePublic"
            />

            <!-- Already claimed: what you submitted, what the host said, and
                 the one destructive action — same shape as BingoClaimModal,
                 the same trust problem solved a second time on this board
                 type. -->
            <div v-if="claim" class="space-y-4 py-2">
                <div class="flex items-center gap-2">
                    <u-icon :name="statusIcon" class="size-5 shrink-0" :class="statusClass" />
                    <span class="font-medium" :class="statusClass">{{ $t(`board.status_${claim.status.toLowerCase()}`) }}</span>
                    <span v-if="claim.reviewedAt" class="text-xs text-muted">{{ reviewedAt }}</span>
                    <claim-source-badge v-if="claim.completedVia === 'RUNELITE'" :via="claim.completedVia" class="ms-auto" />
                </div>

                <p v-if="claim.rsn" class="text-sm text-muted flex items-center gap-1.5">
                    <u-icon name="i-lucide-user-round" class="size-4 shrink-0" />
                    {{ $t('bingo.claimed_as', { name: claim.rsn }) }}
                </p>

                <div v-if="claim.reviewNote" class="rounded-lg ring ring-default px-3 py-2">
                    <p class="text-xs font-medium text-muted uppercase tracking-wide mb-1">{{ $t('board.host_said') }}</p>
                    <p class="text-sm">{{ claim.reviewNote }}</p>
                </div>

                <div v-if="claim.note" class="rounded-lg ring ring-default px-3 py-2">
                    <p class="text-xs font-medium text-muted uppercase tracking-wide mb-1">{{ $t('board.your_note') }}</p>
                    <p class="text-sm">{{ claim.note }}</p>
                </div>

                <u-button
                    v-if="claim.proofUrl"
                    :href="claim.proofUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    size="sm"
                    color="neutral"
                    variant="outline"
                    icon="i-lucide-image"
                    :label="$t('board.view_proof')"
                />

                <div v-else-if="claim.completedVia === 'RUNELITE'" class="space-y-2">
                    <u-alert
                        color="neutral"
                        variant="subtle"
                        icon="i-lucide-puzzle"
                        :description="$t('board.runelite_no_proof_desc')"
                    />
                    <runelite-context-card :context="claim.runeliteContext" />
                </div>

                <osrs-proof-notice v-if="claim.status === 'PENDING'" pending />

                <u-alert
                    :color="canWithdraw ? 'warning' : 'neutral'"
                    variant="subtle"
                    :icon="canWithdraw ? 'i-lucide-triangle-alert' : 'i-lucide-lock'"
                    :description="withdrawNotice"
                />
            </div>

            <!-- A tile that is not yours to claim right now still opens:
                 the board is readable by anyone who can see the event, and
                 on a phone this dialog is the only place the task is
                 written out. What it does not get is a form the server
                 would refuse. -->
            <template v-else-if="isReroll" />

            <p v-else-if="cannotActReason" class="text-sm text-muted py-2">{{ cannotActReason }}</p>

            <div v-else class="space-y-4 py-2">
                <osrs-proof-notice />
                <p class="text-sm text-muted">{{ $t(tile?.obtain === 'gather' ? 'bingo.claim_intro_gathered' : 'board.claim_intro') }}</p>

                <claim-character-field v-model="form.rsn" :allow-alts="allowAlts" :error="form.errors.rsn" />

                <u-form-field :label="$t('board.proof_url')" :description="$t('board.proof_url_desc')" :error="form.errors.proof_url" required>
                    <u-input v-model="form.proof_url" class="w-full" placeholder="https://" />
                </u-form-field>

                <u-form-field :label="$t('board.claim_note')" :error="form.errors.note">
                    <u-input v-model="form.note" class="w-full" />
                </u-form-field>
                <div v-if="pluginOff" class="rounded-lg ring ring-default/60 px-3 py-2.5 opacity-60">
                    <div class="flex items-center gap-2 mb-1.5">
                        <u-icon name="i-lucide-puzzle" class="size-4 text-muted shrink-0" />
                        <span class="text-xs font-medium text-muted">{{ $t('board.runelite_teaser_title') }}</span>
                        <u-badge color="neutral" variant="subtle" size="xs">{{ $t('board.runelite_teaser_badge') }}</u-badge>
                    </div>
                    <u-input disabled size="sm" class="w-full pointer-events-none" :placeholder="$t('board.runelite_teaser_placeholder')" />
                </div>
            </div>
        </template>

        <template #footer>
            <div class="flex items-center justify-end gap-2 w-full">
                <u-button
                    v-if="canEdit"
                    icon="i-lucide-pencil"
                    color="neutral"
                    variant="ghost"
                    class="me-auto"
                    :label="$t('common.edit')"
                    @click="emit('edit')"
                />
                <u-button
                    color="neutral"
                    variant="ghost"
                    :label="$t((claim ? !canWithdraw : cannotActReason || isReroll) ? 'common.close' : 'common.cancel')"
                    @click="isOpen = false"
                />

                <u-button
                    v-if="claim && canWithdraw"
                    :color="isRetry ? 'primary' : 'error'"
                    :loading="withdrawing"
                    :icon="isRetry ? 'i-lucide-rotate-ccw' : 'i-lucide-undo-2'"
                    :label="$t(isRetry ? 'board.try_again_claim' : 'board.withdraw_claim')"
                    @click="withdraw"
                />

                <u-button
                    v-if="!claim && !cannotActReason && !isReroll"
                    color="primary"
                    :disabled="!form.proof_url.trim()"
                    :loading="form.processing"
                    :label="$t('board.submit_claim')"
                    @click="submit"
                />
            </div>
        </template>
    </detail-dialog>
</template>

<script setup>
import { obtainNotice } from '@/Support/taskKind';
import ClaimCharacterField from '@/Components/ClaimCharacterField.vue';
import ClaimSourceBadge from '@/Components/ClaimSourceBadge.vue';
import DetailDialog from '@/Components/DetailDialog.vue';
import RuneliteContextCard from '@/Components/RuneliteContextCard.vue';
import TargetHolderList from '@/Components/TargetHolderList.vue';
import StandingHereList from '@/Components/StandingHereList.vue';
import OsrsProofNotice from '@/Components/OsrsProofNotice.vue';
import { computed, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const page = usePage();
// The "coming soon" teaser, only while the plugin really isn't out.
const pluginOff = computed(() => (page.props.site?.runelitePluginMode ?? 'off') === 'off');

/**
 * One tile's claim: making it, or looking at the one that is already there.
 *
 * Mirrors BingoClaimModal.vue — same trust problem (a self-reported
 * completion needs proof and a host's sign-off), same shape of dialog, on
 * the other board type. See docs/backlog.md, "Snakes & Ladders task tiles
 * have no claim/approve flow".
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    eventId: { type: String, required: true },
    tile: { type: Object, default: null },
    tileTitle: { type: String, default: '' },
    // The existing claim for this tile, or null to make a new one.
    claim: { type: Object, default: null },
    // Whether the event still takes moves. Reading a claim outlives the
    // event; withdrawing one or trying again does not, and every endpoint
    // behind those buttons refuses once it is over — so they go, rather than
    // waiting to fail. Defaults to true so a caller that has already decided
    // not to render this modal at all needs to say nothing.
    canAct: { type: Boolean, default: true },
    // How many qualifying reports this player board has on a "do this N
    // times" tile — see BoardController::show.
    progress: { type: Number, default: 0 },
    // Who has this tile and who is on the way, fetched when the dialog opens
    // — see BoardController::tileDetail().
    detail: { type: Object, default: null },
    detailLoading: { type: Boolean, default: false },
    // Why claiming is not on offer, when it is not. A tile you are not
    // standing on is readable and not claimable, and saying which is the
    // difference between a dialog that is quiet and one that looks broken.
    cannotActReason: { type: String, default: null },
    // Whether the event counts alts — see ClaimCharacterField.
    allowAlts: { type: Boolean, default: true },
    canEdit: { type: Boolean, default: false },
    standingHere: { type: Array, default: () => [] },
    namesArePublic: { type: Boolean, default: true },
});

const emit = defineEmits(['update:open', 'edit']);

// A snake or a ladder, as a tile number rather than an index.
const jumpTarget = computed(() => (
    props.tile?.target_position === null || props.tile?.target_position === undefined
        ? null
        : props.tile.target_position + 1
));

const isReroll = computed(() => props.tile?.type === 'REROLL');

const isOpen = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const form = useForm({ proof_url: '', note: '', rsn: '' });

const hasTypedInput = computed(() => form.proof_url.trim() !== '' || form.note.trim() !== '');
const withdrawing = ref(false);

// Reset on every OPENING, not only when the tile changes — same fix
// BingoClaimModal needed for the same reason.
watch(() => [props.open, props.tile], () => form.reset());

const STATUS_ICON = {
    PENDING: 'i-lucide-clock',
    APPROVED: 'i-lucide-circle-check',
    REJECTED: 'i-lucide-circle-x',
};

const STATUS_CLASS = {
    PENDING: 'text-warning',
    APPROVED: 'text-success',
    REJECTED: 'text-error',
};

/** 1 on a tile row that predates the column, which is "any amount counts". */
const minQuantity = computed(() => props.tile?.min_quantity ?? 1);

/** 1 is "claim it on the first one" — every tile set before the column. */
const requiredCount = computed(() => props.tile?.required_count ?? 1);

/** "Soaked page ×25" — see BingoClaimModal for why it belongs in the title. */
const modalTitle = computed(() => {
    const badges = [
        minQuantity.value > 1 ? trans('common.min_quantity_badge', { n: minQuantity.value }) : null,
        requiredCount.value > 1
            ? trans('common.progress_badge', { done: props.progress, total: requiredCount.value })
            : null,
    ].filter(Boolean);

    return badges.length ? `${props.tileTitle} ${badges.join(' ')}` : props.tileTitle;
});

const statusIcon = computed(() => STATUS_ICON[props.claim?.status] ?? 'i-lucide-circle-dot');
const statusClass = computed(() => STATUS_CLASS[props.claim?.status] ?? 'text-muted');

const reviewedAt = computed(() => (
    props.claim?.reviewedAt ? new Date(props.claim.reviewedAt).toLocaleString() : null
));

/**
 * Undoing an APPROVAL is the host's call — the server refuses it too.
 *
 * A REJECTION is deliberately not locked the same way BingoClaimModal locks
 * one: a bingo square is optional, so a stuck one still lets the card
 * finish, but this tile is the one the player is standing on — refusing a
 * retry here would brick the whole board, forever, since nothing past it is
 * reachable without completing it first.
 */
const canWithdraw = computed(() => props.canAct && props.claim?.status !== 'APPROVED');

/** "Withdraw" undoes a pending claim; a rejected one is cleared to try again with better proof. */
const isRetry = computed(() => props.claim?.status === 'REJECTED');

const withdrawNotice = computed(() => {
    // Two different reasons the buttons are gone, and they must not borrow
    // each other's words: a host has ruled on this, or the event itself has
    // stopped. "Only a host can change the result now" is untrue of an event
    // that is over — nobody is going to change it.
    if (!props.canAct) return trans('board.claim_locked_event_over');
    if (!canWithdraw.value) {
        return props.claim?.reviewedByName
            ? trans('board.already_reviewed_by', { name: props.claim.reviewedByName })
            : trans('board.already_reviewed');
    }
    if (isRetry.value) return trans('board.try_again_notice');

    return trans(props.claim?.status === 'PENDING' ? 'board.withdraw_pending_warning' : 'board.withdraw_warning');
});

function submit() {
    form.transform((data) => ({ ...data, claim: true })).post(`/events/${props.eventId}/tiles/${props.tile.id}/toggle`, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    });
}

function withdraw() {
    withdrawing.value = true;

    // The same endpoint: posting a claim that already exists clears it —
    // withdraws a pending one, or opens the way to retry a rejected one.
    // Left open on a retry rather than closed: the claim prop goes null on
    // the next render and this same dialog turns straight into the
    // submission form, so trying again is one continuous flow instead of
    // closing and reopening.
    router.post(`/events/${props.eventId}/tiles/${props.tile.id}/toggle`, { withdraw: true }, {
        preserveScroll: true,
        onSuccess: () => {
            if (!isRetry.value) isOpen.value = false;
        },
        onError: (errors) => console.error(errors),
        onFinish: () => (withdrawing.value = false),
    });
}
</script>
