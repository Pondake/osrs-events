<template>
    <div class="flex min-h-0 flex-col rounded-lg bg-default ring ring-default" data-square-panel>
        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-default py-1.5 pl-2 pr-4">
            <u-button icon="i-lucide-arrow-left" color="neutral" variant="ghost" size="sm" :label="$t('battleship.all_tasks')" @click="emit('close')" />
            <div class="flex items-center gap-3">
                <u-button v-if="canEdit" icon="i-lucide-pencil" color="neutral" variant="outline" size="sm" :label="$t('common.edit')" @click="emit('edit')" />
                <b class="text-sm tabular-nums text-muted">{{ name }}</b>
            </div>
        </div>

        <div class="min-h-0 flex-1 p-4 lg:overflow-y-auto">
            <div class="flex items-center gap-4">
                <div class="grid size-14 shrink-0 place-items-center rounded-lg bg-elevated">
                    <img v-if="square.iconUrl" :src="square.iconUrl" alt="" class="size-10 object-contain [image-rendering:pixelated]" />
                    <u-icon v-else name="i-lucide-scroll-text" class="size-7 text-muted" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-highlighted break-words">{{ square.label ?? $t('battleship.square_empty') }}</p>
                    <p v-if="square.task?.description && !claiming" class="mt-0.5 text-sm text-muted">{{ square.task.description }}</p>
                </div>
            </div>
            <p v-if="obtainNotice(square.obtain)" class="mt-3 text-sm text-muted">
                {{ $t(obtainNotice(square.obtain, square.requiredCount), { n: square.requiredCount }) }}
            </p>
            <p v-if="square.minQuantity > 1" class="mt-3 text-sm text-muted">{{ $t('common.min_quantity_notice', { n: square.minQuantity }) }}</p>
            <p v-if="square.requiredCount > 1 && square.obtain !== 'gather'" class="mt-3 text-sm text-muted">
                {{ canFire ? $t('common.progress_notice', { done: progress, total: square.requiredCount }) : $t('common.required_count_notice', { n: square.requiredCount }) }}
            </p>

            <div v-for="shot in landed" :key="shot.teamId" class="mt-4">
                <p class="flex items-center gap-2">
                    <span class="font-semibold" :class="shot.result === 'HIT' ? 'text-success' : shot.result ? '' : 'text-warning'">
                        {{ $t(shot.result ? `battleship.square_taken_${shot.result.toLowerCase()}` : 'battleship.square_pending') }}
                    </span>
                    <span v-if="!myTeamId" class="text-sm text-muted truncate">{{ shot.team }}</span>
                    <u-badge v-if="shot.free" color="neutral" variant="subtle" size="sm" :label="$t('battleship.free_shot')" />
                </p>
                <p v-if="shot.by" class="text-sm text-muted">{{ $t('battleship.fired_by', { name: shot.by }) }}</p>
            </div>

            <template v-if="myShot && myClaim">
                <p v-if="myClaim.status === 'PENDING'" class="mt-1 text-sm text-muted">{{ $t('battleship.square_pending_desc') }}</p>
                <p v-if="myClaim.reviewNote" class="mt-3 text-sm"><span class="text-muted">{{ $t('bingo.host_said') }}:</span> {{ myClaim.reviewNote }}</p>
                <p v-if="myClaim.note" class="mt-3 text-sm"><span class="text-muted">{{ $t('bingo.your_note') }}:</span> {{ myClaim.note }}</p>
                <div v-if="myClaim.proofUrl || myClaim.status === 'PENDING'" class="mt-3 flex flex-wrap gap-2">
                    <u-button v-if="myClaim.proofUrl" :href="myClaim.proofUrl" target="_blank" rel="noopener noreferrer" size="sm" color="neutral" variant="outline" icon="i-lucide-image" :label="$t('bingo.view_proof')" />
                    <u-button v-if="myClaim.status === 'PENDING' && canFire" size="sm" color="error" variant="soft" icon="i-lucide-undo-2" :label="$t('battleship.withdraw')" :loading="sending" @click="post('claim', { withdraw: true })" />
                </div>
            </template>

            <template v-else-if="canFire">
                <div v-if="myClaim?.status === 'REJECTED'" class="mt-4 text-sm" role="status">
                    <p class="font-semibold text-error">{{ $t('battleship.square_rejected') }}</p>
                    <p v-if="myClaim.reviewNote">{{ myClaim.reviewNote }}</p>
                </div>

                <div v-if="confirmingFree" class="mt-4 space-y-3">
                    <p class="text-sm">{{ $t('battleship.free_shot_confirm_desc', { coordinate: name }) }}</p>
                    <div class="flex flex-wrap gap-2">
                        <u-button icon="i-lucide-bomb" :label="$t('battleship.free_shot_confirm', { coordinate: name })" :loading="sending" @click="post('free-shot')" />
                        <u-button color="neutral" variant="ghost" :label="$t('common.cancel')" @click="confirmingFree = false" />
                    </div>
                </div>

                <form v-else-if="claiming" class="mt-3 space-y-3" novalidate @submit.prevent="submit">
                    <osrs-proof-notice />
                    <p class="text-sm text-muted">{{ $t(needsProof ? (square.obtain === 'gather' ? 'bingo.claim_intro_gathered' : 'bingo.claim_intro') : 'bingo.claim_instant_intro') }}</p>
                    <claim-character-field v-model="form.rsn" :allow-alts="allowAlts" :error="form.errors.rsn" />
                    <template v-if="needsProof">
                        <u-form-field :label="$t('bingo.proof_url')" :description="$t('bingo.proof_url_desc')" :error="form.errors.proof_url" required>
                            <u-input ref="proof" v-model="form.proof_url" type="url" inputmode="url" autocomplete="off" class="w-full" placeholder="https://" @update:model-value="form.clearErrors('proof_url')" />
                        </u-form-field>
                        <u-form-field :label="$t('bingo.claim_note')" :error="form.errors.note">
                            <u-input v-model="form.note" maxlength="255" class="w-full" />
                        </u-form-field>
                    </template>
                    <div class="flex flex-wrap gap-2 bg-default py-2 lg:sticky lg:bottom-0">
                        <u-button type="submit" icon="i-lucide-crosshair" :label="$t('battleship.claim_fire')" :loading="form.processing" />
                        <u-button color="neutral" variant="ghost" :label="$t('common.cancel')" @click="claiming = false" />
                    </div>
                </form>

                <template v-else>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <u-button v-if="square.label" size="lg" icon="i-lucide-crosshair" :label="$t('battleship.claim_task')" @click="startClaim" />
                        <u-button v-if="freeShots > 0 && isCaptain" size="lg" color="neutral" variant="outline" icon="i-lucide-bomb" :label="$t('battleship.free_shot_fire')" @click="confirmingFree = true" />
                        <u-button v-if="square.task?.wiki_url" size="lg" color="neutral" variant="ghost" trailing-icon="i-lucide-external-link" :href="square.task.wiki_url" target="_blank" rel="noopener noreferrer" :label="$t('battleship.wiki')" />
                    </div>
                    <p v-if="freeShots > 0" class="mt-3 text-sm text-muted">
                        {{ $tChoice('battleship.free_shots_left', freeShots, { count: freeShots }) }}<template v-if="!isCaptain">. {{ $t('battleship.free_shot_captain') }}</template>
                    </p>
                </template>
            </template>

            <u-button v-if="square.task?.wiki_url && (!canFire || (myShot && myClaim))" class="mt-4" size="sm" color="neutral" variant="outline" trailing-icon="i-lucide-external-link" :href="square.task.wiki_url" target="_blank" rel="noopener noreferrer" :label="$t('battleship.wiki')" />

            <u-button v-for="claim in reviewable" :key="claim.id" class="mt-4" size="sm" color="neutral" variant="outline" icon="i-lucide-gavel" :label="$t('battleship.review_shot', { team: claim.competitor })" @click="emit('review', claim)" />
        </div>
    </div>
</template>

<script setup>
import { obtainNotice } from '@/Support/taskKind';
import { computed, nextTick, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClaimCharacterField from '@/Components/ClaimCharacterField.vue';
import OsrsProofNotice from '@/Components/OsrsProofNotice.vue';
import { coordinate, proofProblem } from '@/Support/battleship';

const props = defineProps({
    eventId: { type: String, required: true },
    battle: { type: Object, required: true },
    square: { type: Object, required: true },
    myTeamId: { type: String, default: null },
    // What this team claimed here, rejected claims included.
    myClaim: { type: Object, default: null },
    progress: { type: Number, default: 0 },
    canFire: { type: Boolean, default: false },
    // Whoever may change what this square asks for, while no team has fired at it.
    canEdit: { type: Boolean, default: false },
    isCaptain: { type: Boolean, default: false },
    allowAlts: { type: Boolean, default: true },
    // A host's rows for this square: waiting and already judged.
    reviewable: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'edit', 'review']);

const name = computed(() => coordinate(props.square.position, props.battle.size));
const needsProof = computed(() => props.battle.requiresApproval);

const here = computed(() => props.battle.shots
    .filter((shot) => shot.position === props.square.position)
    .map((shot) => ({ ...shot, team: props.battle.teams.find((team) => team.id === shot.teamId)?.name })));
const myShot = computed(() => here.value.find((shot) => shot.teamId === props.myTeamId) ?? null);
const landed = computed(() => (props.myTeamId ? here.value.filter((shot) => shot === myShot.value) : here.value));
const freeShots = computed(() => props.battle.teams.find((team) => team.id === props.myTeamId)?.freeShots ?? 0);

const claiming = ref(false);
const confirmingFree = ref(false);
const sending = ref(false);
const proof = ref(null);
const form = useForm({ proof_url: '', note: '', rsn: '' });

watch(() => props.square.position, () => {
    claiming.value = false;
    confirmingFree.value = false;
    form.reset();
    form.clearErrors();
});

async function startClaim() {
    claiming.value = true;
    await nextTick();
    proof.value?.inputRef?.focus();
}

const path = (action) => `/events/${props.eventId}/battleship/squares/${props.square.id}/${action}`;

function submit() {
    const issue = needsProof.value ? proofProblem(form.proof_url) : null;

    if (issue) {
        form.setError('proof_url', trans(issue));
        proof.value?.inputRef?.focus();

        return;
    }

    form.post(path('claim'), {
        preserveScroll: true,
        onSuccess: () => {
            claiming.value = false;
            form.reset();
        },
        onError: (errors) => console.error(errors),
    });
}

function post(action, data = {}) {
    sending.value = true;
    router.post(path(action), data, {
        preserveScroll: true,
        onSuccess: () => (confirmingFree.value = false),
        onError: (errors) => console.error(errors),
        onFinish: () => (sending.value = false),
    });
}
</script>
