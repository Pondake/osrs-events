<template>
    <!-- Dismissible until there is something to lose — see TileClaimModal
         for the reasoning; the same dialog, the same one form in it. -->
    <detail-dialog v-model:open="isOpen" :title="modalTitle" :dismissible="!hasTypedInput">
        <template #body>
            <!-- What the square is asking for — the same icon/description a
                 tile carries elsewhere (see BoardShow's task card), plus a
                 link straight to the wiki page it came from. Shown above
                 both the claim form and the already-claimed state: whichever
                 one a player sees, they still need to know what satisfies
                 the square before they act on it. -->
            <div v-if="square?.task" class="flex items-start gap-3 pb-4 border-b border-default">
                <img
                    v-if="square.task.icon_url"
                    :src="square.task.icon_url"
                    alt=""
                    class="size-10 object-contain shrink-0"
                />
                <u-icon v-else name="i-lucide-scroll-text" class="size-10 text-muted shrink-0" />
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-sm">{{ square.task.title }}</p>
                    <p v-if="square.task.description" class="text-xs text-muted mt-1 leading-relaxed">
                        {{ square.task.description }}
                    </p>
                </div>
                <!-- A proper button, not a small icon tucked beside the
                     title — same fix as BoardShow's task card. -->
                <u-button
                    v-if="square.task.wiki_url"
                    :href="square.task.wiki_url"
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

            <!-- The bar this square sets, stated in the dialog where the
                 claim is made — including for a MANUAL claim, which is
                 judged by the same rule the plugin is. Outside the task
                 block above on purpose: a square can carry a threshold and
                 a written title with no task behind it at all. -->
            <p v-if="obtainNotice(square?.obtain)" class="flex items-center gap-1.5 text-xs text-muted mt-3">
                <u-icon name="i-lucide-hand" class="size-3.5 shrink-0" />
                {{ $t(obtainNotice(square.obtain, square.requiredCount), { n: square.requiredCount }) }}
            </p>
            <p v-if="square?.minQuantity > 1" class="flex items-center gap-1.5 text-xs text-muted mt-3">
                <u-icon name="i-lucide-layers" class="size-3.5 shrink-0" />
                {{ $t('common.min_quantity_notice', { n: square.minQuantity }) }}
            </p>

            <!-- "2 of 5 done." The whole point of the repetition mode: a
                 square that is a third of the way there has to say so, or
                 the only feedback anyone gets is silence until the last
                 report lands. -->
            <p v-if="square?.requiredCount > 1 && square.obtain !== 'gather'" class="flex items-center gap-1.5 text-xs text-muted mt-3">
                <u-icon name="i-lucide-repeat" class="size-3.5 shrink-0" />
                {{ $t('common.progress_notice', { done: progress, total: square.requiredCount }) }}
            </p>

            <!-- Who has it and who is on the way. Above the claim form
                 rather than below it: the dialog is a detail screen that
                 happens to carry an action, and "four people are on 4 / 5"
                 is the part a reader came for. -->
            <target-holder-list
                class="py-4 border-b border-default"
                :holders="detail?.holders ?? []"
                :in-progress="detail?.inProgress ?? []"
                :required-count="square?.requiredCount ?? 1"
                :loading="detailLoading"
            />

            <!-- Already claimed: what you submitted, what the host said, and
                 the one destructive action, behind a button rather than
                 behind a second click on the square.

                 Clicking a claimed square used to withdraw it outright —
                 no hover state saying so, no confirmation, so a stray click
                 quietly undid a claim and (on a reviewed card) sent its
                 place in the queue with it. -->
            <div v-if="claim" class="space-y-4 py-2">
                <!-- Lockout: your claim is waiting behind a team that
                     already has the square. -->
                <u-alert
                    v-if="lockedBy && claim.status === 'PENDING'"
                    color="neutral"
                    variant="subtle"
                    icon="i-lucide-lock"
                    :title="lockedBy"
                    :description="$t('bingo.lockout_claim_blocked')"
                />

                <div class="flex items-center gap-2">
                    <u-icon :name="statusIcon" class="size-5 shrink-0" :class="statusClass" />
                    <span class="font-medium" :class="statusClass">{{ $t(`bingo.status_${claim.status.toLowerCase()}`) }}</span>
                    <span v-if="claim.reviewedAt" class="text-xs text-muted">{{ reviewedAt }}</span>
                    <claim-source-badge v-if="claim.completedVia === 'RUNELITE'" :via="claim.completedVia" class="ms-auto" />
                </div>

                <p v-if="claim.rsn" class="text-sm text-muted flex items-center gap-1.5">
                    <u-icon name="i-lucide-user-round" class="size-4 shrink-0" />
                    {{ $t('bingo.claimed_as', { name: claim.rsn }) }}
                </p>

                <!-- Shown whatever the verdict. The note field is offered to
                     a host on an approval too, and only rejections ever
                     surfaced it — so a "nice one, that was quick" was
                     written and then discarded. -->
                <div v-if="claim.reviewNote" class="rounded-lg ring ring-default px-3 py-2">
                    <p class="text-xs font-medium text-muted uppercase tracking-wide mb-1">{{ $t('bingo.host_said') }}</p>
                    <p class="text-sm">{{ claim.reviewNote }}</p>
                </div>

                <div v-if="claim.note" class="rounded-lg ring ring-default px-3 py-2">
                    <p class="text-xs font-medium text-muted uppercase tracking-wide mb-1">{{ $t('bingo.your_note') }}</p>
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
                    :label="$t('bingo.view_proof')"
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

                <!-- Says what withdrawing costs before it costs it — or,
                     once a host has ruled, why it is no longer on offer. A
                     red button that silently does nothing reads as broken,
                     and a reason that lives only in a title attribute is a
                     reason nobody on a touchscreen ever sees. -->
                <u-alert
                    :color="canWithdraw ? 'warning' : 'neutral'"
                    variant="subtle"
                    :icon="canWithdraw ? 'i-lucide-triangle-alert' : 'i-lucide-lock'"
                    :description="withdrawNotice"
                />
            </div>

            <!-- A reader who is not in this event still gets everything
                 above; what they do not get is a form that would be refused.
                 Same answer for a paused or not-yet-started card. -->
            <!-- Lockout: another team has it, so there is nothing to
                 claim — said before the join notice, because joining would
                 not change it. -->
            <u-alert
                v-else-if="lockedBy"
                color="neutral"
                variant="subtle"
                icon="i-lucide-lock"
                :title="lockedBy"
                :description="$t('bingo.lockout_closed_desc')"
                class="my-2"
            />

            <p v-else-if="!canClaim" class="text-sm text-muted py-2">{{ $t('board.detail_join_to_claim') }}</p>

            <!-- A card that trusts its players asks for nothing: the button
                 in the footer is the whole claim. The form below is what a
                 reviewed card needs, and asking for a screenshot on a card
                 that never looks at one is the kind of friction that gets a
                 setting turned back off. -->
            <!-- An unproven name overrules the card's own setting, so the
                 "this is instant" line would be a straight lie here. -->
            <div v-else-if="!requiresApproval" class="space-y-4 py-2">
                <osrs-proof-notice />
                <p v-if="! needsProof" class="text-sm text-muted">{{ $t('bingo.claim_instant_intro') }}</p>
                <claim-character-field v-model="form.rsn" :allow-alts="allowAlts" :error="form.errors.rsn" />
            </div>

            <div v-else class="space-y-4 py-2">
                <osrs-proof-notice />
                <p class="text-sm text-muted">{{ $t(square?.obtain === 'gather' ? 'bingo.claim_intro_gathered' : 'bingo.claim_intro') }}</p>

                <claim-character-field v-model="form.rsn" :allow-alts="allowAlts" :error="form.errors.rsn" />

                <u-form-field :label="$t('bingo.proof_url')" :description="$t('bingo.proof_url_desc')" :error="form.errors.proof_url" required>
                    <u-input v-model="form.proof_url" class="w-full" placeholder="https://" />
                </u-form-field>

                <u-form-field :label="$t('bingo.claim_note')" :error="form.errors.note">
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
                <!-- Nothing left to do but read it, so the way out stops
                     being a "cancel". -->
                <u-button
                    color="neutral"
                    variant="ghost"
                    :label="$t((claim ? !canWithdraw : lockedBy || !canClaim) ? 'common.close' : 'common.cancel')"
                    @click="isOpen = false"
                />

                <u-button
                    v-if="claim && canWithdraw"
                    color="error"
                    :loading="withdrawing"
                    icon="i-lucide-undo-2"
                    :label="$t('bingo.withdraw_claim')"
                    @click="withdraw"
                />

                <!-- v-if, not v-else: the withdraw button next to it is
                     conditional on more than "is there a claim", and an
                     else-branch would have offered "Submit claim" on a square
                     that already has one. -->
                <u-button
                    v-if="!claim && canClaim && !lockedBy"
                    color="primary"
                    :disabled="requiresApproval && !form.proof_url.trim()"
                    :loading="form.processing"
                    :label="$t(requiresApproval ? 'bingo.submit_claim' : 'bingo.mark_done')"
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
import OsrsProofNotice from '@/Components/OsrsProofNotice.vue';
import RuneliteContextCard from '@/Components/RuneliteContextCard.vue';
import TargetHolderList from '@/Components/TargetHolderList.vue';
import { computed, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { useAuth } from '@/Composables/useAuth';

const page = usePage();
// The "coming soon" teaser, only while the plugin really isn't out.
const pluginOff = computed(() => (page.props.site?.runelitePluginMode ?? 'off') === 'off');

/**
 * One square's claim: making it, or looking at the one that is already there.
 *
 * A dialog rather than a bare click, in both directions. Claiming on a card
 * that requires approval is a submission to a queue, and the thing that makes
 * it reviewable is the screenshot — asked for at the only moment the player
 * still has it to hand. Withdrawing is destructive, and used to happen on an
 * unannounced second click.
 */
const props = defineProps({
    open: { type: Boolean, default: false },
    eventId: { type: String, required: true },
    square: { type: Object, default: null },
    // The existing claim for this square, or null to make a new one.
    claim: { type: Object, default: null },
    // Whether the card reviews claims at all. The server only refuses a
    // withdrawal when the card requires approval (BingoController::claim) —
    // on one that doesn't, every claim lands APPROVED immediately and stays
    // withdrawable regardless.
    requiresApproval: { type: Boolean, default: true },
    // How many qualifying reports this competitor has on a "do this N times"
    // square — see BoardController::showBingo.
    progress: { type: Number, default: 0 },
    // Who has this square and who is on the way, fetched when the dialog
    // opens — see BoardController::squareDetail().
    detail: { type: Object, default: null },
    detailLoading: { type: Boolean, default: false },
    // Whether this reader may claim at all. False for someone reading a
    // public event they have not joined, and while the card is paused or
    // has not started — they still get the detail, which is the point.
    canClaim: { type: Boolean, default: true },
    // Lockout: "Taken by <team>" when another team holds this square.
    lockedBy: { type: String, default: null },
    // Whether the event counts alts — see ClaimCharacterField.
    allowAlts: { type: Boolean, default: true },
    canEdit: { type: Boolean, default: false },
});

const emit = defineEmits(['update:open', 'edit']);

const isOpen = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const { user } = useAuth();

// Only to drop the "approved straight away" line, which an unproven name
// makes untrue. The notice itself decides its own visibility.
const needsProof = computed(() => user.value?.needsOsrsProof ?? false);

const form = useForm({ proof_url: '', note: '', rsn: '' });

const hasTypedInput = computed(() => form.proof_url.trim() !== '' || form.note.trim() !== '');
const withdrawing = ref(false);

// Reset on every OPENING, not only when the square changes.
//
// Watching the square alone left the previous note in the field when the
// dialog was reopened — reported after filling one square and opening the
// next. A note belongs to the claim being made, and carrying it over is how
// somebody submits the wrong one without noticing.
watch(() => [props.open, props.square], () => form.reset());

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

/**
 * "Soaked page ×25" — the requirement is part of the square's name here,
 * not a detail further down the dialog, because it is the thing that decides
 * whether what you are about to claim counts at all.
 */
const modalTitle = computed(() => {
    const label = props.square?.label || trans('bingo.empty_square');

    const badges = [
        props.square?.minQuantity > 1 ? trans('common.min_quantity_badge', { n: props.square.minQuantity }) : null,
        props.square?.requiredCount > 1
            ? trans('common.progress_badge', { done: props.progress, total: props.square.requiredCount })
            : null,
    ].filter(Boolean);

    return badges.length ? `${label} ${badges.join(' ')}` : label;
});

const statusIcon = computed(() => STATUS_ICON[props.claim?.status] ?? 'i-lucide-circle-dot');
const statusClass = computed(() => STATUS_CLASS[props.claim?.status] ?? 'text-muted');

const reviewedAt = computed(() => (
    props.claim?.reviewedAt ? new Date(props.claim.reviewedAt).toLocaleString() : null
));

/**
 * Undoing a host's decision is the host's call, not the claimant's — the
 * server refuses it too (BingoController::claim). Mirrors the server's own
 * condition exactly: `reviewedAt` is NOT a stand-in for "already decided" —
 * an auto-approved RuneLite claim is APPROVED and locked despite never
 * having been reviewed by anyone, so it has no reviewedAt either.
 */
const canWithdraw = computed(() => props.claim?.status === 'PENDING' || !props.requiresApproval);

/**
 * Either what withdrawing will cost, or why it is not on offer. The second
 * case is the one worth spelling out: the button is simply gone, and without
 * this the dialog would show a verdict and no account of why it is final.
 */
const withdrawNotice = computed(() => {
    if (!canWithdraw.value) {
        return props.claim?.reviewedByName
            ? trans('bingo.already_reviewed_by', { name: props.claim.reviewedByName })
            : trans('bingo.already_reviewed');
    }

    return trans(props.claim?.status === 'PENDING' ? 'bingo.withdraw_pending_warning' : 'bingo.withdraw_warning');
});

function submit() {
    form.transform((data) => ({ ...data, claim: true })).post(`/events/${props.eventId}/bingo/squares/${props.square.id}/claim`, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    });
}

function withdraw() {
    withdrawing.value = true;

    // The same endpoint: posting a claim that already exists withdraws it.
    router.post(`/events/${props.eventId}/bingo/squares/${props.square.id}/claim`, { withdraw: true }, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
        onError: (errors) => console.error(errors),
        onFinish: () => (withdrawing.value = false),
    });
}
</script>
