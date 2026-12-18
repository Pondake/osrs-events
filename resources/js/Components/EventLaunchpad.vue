<template>
    <section v-if="visible" class="space-y-3 rounded-lg ring ring-default bg-elevated p-3 sm:p-4" aria-labelledby="launchpad-title">
        <div class="flex flex-wrap items-center justify-between gap-x-4">
            <div class="flex flex-wrap items-center gap-x-3">
                <h2 id="launchpad-title" class="text-sm font-semibold">{{ $t('launchpad.title') }}</h2>
                <div class="flex items-center">
                    <button
                        v-for="(step, index) in steps"
                        :key="step.key"
                        type="button"
                        class="group flex h-11 items-center px-0.5"
                        :aria-label="$t('launchpad.go_to_step', { n: index + 1, title: $t(`launchpad.${step.key}_title`) })"
                        :aria-current="index === shown ? 'step' : undefined"
                        @click="goTo(index)"
                    >
                        <span
                            class="block h-1.5 rounded-full transition-all group-hover:bg-primary/70"
                            :class="[
                                step.state === 'done' ? 'bg-primary' : 'bg-accented',
                                index === shown ? 'w-8' : 'w-4',
                            ]"
                        />
                    </button>
                </div>
                <span class="text-xs text-muted">{{ $t('launchpad.progress', { done: doneCount, total: steps.length }) }}</span>
            </div>
            <u-button color="neutral" variant="ghost" size="sm" :label="$t('launchpad.hide')" @click="hide" />
        </div>

        <!-- Every step stays in the row; it scrolls to the open one. -->
        <div class="-mx-1 px-1 py-1 overflow-x-auto snap-x snap-mandatory scroll-px-1 overscroll-x-contain">
            <div ref="track" class="flex items-stretch gap-3">
                <div
                    v-for="(step, index) in steps"
                    :key="step.key"
                    class="flex-none snap-start flex flex-col gap-2 rounded-lg p-3 ring transition-opacity"
                    :class="[
                        index === shown ? 'ring-primary/60 bg-primary/5' : 'ring-default bg-default',
                        step.state && index !== shown ? 'opacity-60' : '',
                    ]"
                    :style="{ width: CARD_WIDTH }"
                >
                    <div class="flex items-center justify-between gap-2 min-h-7">
                        <span
                            class="text-xs font-semibold"
                            :class="step.state === 'done' ? 'text-success' : index === shown ? 'text-primary' : 'text-muted'"
                        >
                            {{ stepLabel(step, index) }}
                        </span>
                        <u-button
                            v-if="step.skippable && !step.state"
                            color="neutral"
                            variant="link"
                            size="xs"
                            :label="$t('launchpad.skip')"
                            @click="mark(step.key, 'skipped')"
                        />
                    </div>

                    <p class="font-semibold leading-tight">{{ $t(`launchpad.${step.key}_title`) }}</p>

                    <template v-if="step.key === 'created'">
                        <p class="text-sm text-muted">{{ $t('launchpad.created_desc') }}</p>
                    </template>

                    <template v-else-if="step.key === 'share'">
                        <div v-if="shareUrl" class="flex gap-2">
                            <u-input :model-value="shareUrl" readonly size="sm" class="flex-1 min-w-0" :aria-label="$t('launchpad.share_link_label')" :ui="{ base: 'font-mono text-xs' }" />
                            <u-button size="sm" icon="i-lucide-copy" :label="$t('launchpad.copy')" @click="copy(shareUrl, 'share-link')" />
                        </div>
                        <u-button
                            v-else
                            size="sm"
                            icon="i-lucide-link"
                            class="self-start"
                            :loading="creating"
                            :label="$t('launchpad.make_invite')"
                            @click="createInvite"
                        />
                        <p v-if="inviteCode" class="text-xs text-muted">
                            {{ $t('launchpad.share_code', { code: inviteCode }) }}
                        </p>
                        <div v-if="shareUrl" class="flex flex-wrap gap-2">
                            <u-button size="sm" color="neutral" variant="outline" icon="i-simple-icons-discord" :label="$t('launchpad.copy_post')" @click="copy(discordPost, 'share-post')" />
                            <u-button v-if="canShare" size="sm" color="neutral" variant="outline" icon="i-lucide-share-2" :label="$t('launchpad.share')" @click="share" />
                        </div>
                    </template>

                    <template v-else-if="step.key === 'webhook'">
                        <p v-if="step.state === 'done'" class="text-sm text-muted">
                            {{ $t('launchpad.webhook_done') }}
                            <u-button variant="link" size="xs" class="p-0" :label="$t('launchpad.webhook_change')" @click="emit('settings', 'announcements')" />
                        </p>
                        <template v-else>
                            <form class="flex gap-2" @submit.prevent="testWebhook">
                                <u-input
                                    v-model="webhookUrl"
                                    type="url"
                                    size="sm"
                                    class="flex-1 min-w-0"
                                    :placeholder="$t('launchpad.webhook_placeholder')"
                                    :aria-label="$t('announcements.webhook_label')"
                                />
                                <u-button type="submit" size="sm" :loading="testing" :disabled="!webhookUrl" :label="$t('launchpad.webhook_test')" />
                            </form>
                            <p v-if="webhookError" class="text-xs text-error">{{ webhookError }}</p>
                            <u-popover :content="{ side: 'bottom', align: 'start' }">
                                <u-button variant="link" size="xs" icon="i-lucide-circle-help" class="self-start p-0" :label="$t('launchpad.webhook_help')" />
                                <template #content>
                                    <div class="w-72 p-3 space-y-2 text-sm">
                                        <p class="font-semibold">{{ $t('launchpad.webhook_help_title') }}</p>
                                        <ol class="list-decimal ps-4 space-y-1 text-muted">
                                            <li>{{ $t('launchpad.webhook_help_1') }}</li>
                                            <li>{{ $t('launchpad.webhook_help_2') }}</li>
                                            <li>{{ $t('launchpad.webhook_help_3') }}</li>
                                        </ol>
                                        <p class="text-xs text-muted">{{ $t('launchpad.webhook_help_note') }}</p>
                                    </div>
                                </template>
                            </u-popover>
                        </template>
                    </template>

                    <template v-else-if="step.key === 'plugin'">
                        <p class="text-sm text-muted">
                            {{ step.state === 'done' ? $t('launchpad.plugin_done') : $t('launchpad.plugin_desc') }}
                        </p>
                        <u-button
                            v-if="step.state !== 'done'"
                            href="/settings/runelite"
                            size="sm"
                            icon="i-lucide-puzzle"
                            class="self-start mt-auto"
                            :label="$t('launchpad.plugin_cta')"
                        />
                    </template>
                </div>

                <div
                    class="flex-none snap-start flex flex-col justify-center gap-2 rounded-lg p-3 border border-dashed border-default"
                    :style="{ width: CARD_WIDTH }"
                >
                    <p class="font-semibold">{{ allDone ? $t('launchpad.end_done_title') : $t('launchpad.end_title') }}</p>
                    <p class="text-sm text-muted">{{ allDone ? $t('launchpad.end_done_desc') : $t('launchpad.end_desc') }}</p>
                    <div class="flex flex-wrap gap-2">
                        <u-button size="sm" color="neutral" variant="outline" :label="$t('common.close')" @click="hide" />
                        <u-button v-if="anySkipped" size="sm" variant="ghost" :label="$t('launchpad.back_to_skipped')" @click="unskip" />
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup>
/**
 * The host's "Get ready" strip on a new event: share it, wire up Discord,
 * connect RuneLite.
 *
 * Shared, skipped and hidden live in this browser only. Whether the webhook
 * and the plugin are done comes from the server, so those steps tick
 * themselves however the host got there.
 */
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { formatEventMoment, toMoment } from '@/Support/eventTime';
import { useInvites } from '@/Composables/useInvites';
import { useLaunchpadState } from '@/Composables/useLaunchpadState';

const props = defineProps({
    event: { type: Object, required: true },
    launchpad: { type: Object, required: true },
});

const emit = defineEmits(['settings']);

const CARD_WIDTH = 'min(20rem, calc(100vw - 5.5rem))';

const { local, load, save } = useLaunchpadState(props.event.id);

let toast;
onMounted(async () => {
    load();

    nextTick(() => scrollToShown('auto'));

    if (isInvite.value) fetchInvites();

    const { useToast } = await import('@nuxt/ui/composables/useToast');
    toast = useToast();
});

function mark(key, state) {
    focus.value = null;
    save({ [key]: state });
}
const hide = () => save({ hidden: true });
function unskip() {
    focus.value = null;
    save(Object.fromEntries(Object.entries(local.value).filter(([, v]) => v !== 'skipped')), { replace: true });
}

const visible = computed(() => !local.value.hidden);

watch(visible, (shownNow) => {
    if (shownNow) nextTick(() => scrollToShown('auto'));
});

const steps = computed(() => {
    const list = [
        { key: 'created', state: 'done' },
        { key: 'share', state: local.value.share ?? null, skippable: true },
    ];

    if (props.launchpad.webhooksEnabled) {
        list.push({ key: 'webhook', state: props.launchpad.hasWebhook ? 'done' : (local.value.webhook ?? null), skippable: true });
    }

    if (props.launchpad.plugin) {
        list.push({ key: 'plugin', state: props.launchpad.plugin.connected ? 'done' : (local.value.plugin ?? null), skippable: true });
    }

    return list;
});

const lead = computed(() => {
    const index = steps.value.findIndex((step) => !step.state);

    return index === -1 ? steps.value.length : index;
});

// A pill picks a step to look at; finishing or skipping one moves on again.
const focus = ref(null);
const shown = computed(() => focus.value ?? lead.value);

const track = ref(null);

function scrollToShown(behavior) {
    const row = track.value;
    const card = row?.children[shown.value];

    if (!row || !card) return;

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    row.parentElement.scrollTo({ left: card.offsetLeft - row.firstElementChild.offsetLeft, behavior: reduced ? 'auto' : behavior });
}

watch(shown, () => nextTick(() => scrollToShown('smooth')));

function goTo(index) {
    focus.value = index;
    nextTick(() => scrollToShown('smooth'));
}

const doneCount = computed(() => steps.value.filter((step) => step.state === 'done').length);
const allDone = computed(() => doneCount.value === steps.value.length);
const anySkipped = computed(() => steps.value.some((step) => step.state === 'skipped'));

function stepLabel(step, index) {
    if (step.state === 'done') return trans('launchpad.state_done');
    if (step.state === 'skipped') return trans('launchpad.state_skipped');

    return trans('launchpad.step_of', { n: index + 1, total: steps.value.length });
}

// An invite-only event is shared by its invite link; anything else by its own page.
const isInvite = computed(() => props.event.access_mode === 'INVITE');
const { invites, creating, fetchInvites, createInvite } = useInvites(computed(() => `/events/${props.event.id}`));

const openInvite = computed(() => invites.value.find((invite) => {
    const expired = invite.expires_at && new Date(invite.expires_at) <= new Date();
    const usedUp = invite.max_uses !== null && invite.max_uses !== undefined && invite.use_count >= invite.max_uses;

    return !expired && !usedUp;
}) ?? null);

const origin = ref('');
onMounted(() => { origin.value = window.location.origin; });

const shareUrl = computed(() => {
    if (!origin.value) return '';
    if (!isInvite.value) return `${origin.value}/events/${props.event.id}`;

    return openInvite.value ? `${origin.value}/events/${props.event.id}/join/${openInvite.value.token}` : '';
});

const inviteCode = computed(() => (isInvite.value ? openInvite.value?.short_code ?? null : null));

// Discord renders <t:unix:f> in each reader's own timezone; other apps get plain text.
function discordStamp(value) {
    const moment = toMoment(value);

    return moment ? `<t:${moment.getTime() / 1000}:f>` : '—';
}

const discordPost = computed(() => trans('launchpad.discord_post', {
    title: props.event.title,
    start: discordStamp(props.event.start_date),
    end: discordStamp(props.event.end_date),
    url: shareUrl.value,
}));

const sharePost = computed(() => trans('launchpad.discord_post', {
    title: props.event.title,
    start: formatEventMoment(props.event.start_date),
    end: formatEventMoment(props.event.end_date),
    url: shareUrl.value,
}));

const canShare = ref(false);
onMounted(() => { canShare.value = typeof navigator.share === 'function'; });

async function copy(text, id) {
    try {
        await navigator.clipboard.writeText(text);
        toast?.add({ id, title: trans(id === 'share-post' ? 'launchpad.copied_post' : 'launchpad.copied_link'), color: 'success' });
        mark('share', 'done');
    } catch (error) {
        console.error(error);
        toast?.add({ id: `${id}-error`, title: trans('errors.copy_failed'), color: 'error' });
    }
}

async function share() {
    try {
        await navigator.share({ title: props.event.title, text: sharePost.value, url: shareUrl.value });
        mark('share', 'done');
    } catch (error) {
        // Closing the share sheet rejects with AbortError; that is not a failure.
        if (error?.name !== 'AbortError') console.error(error);
    }
}

const webhookUrl = ref('');
const webhookError = ref('');
const testing = ref(false);

watch(webhookUrl, () => { webhookError.value = ''; });

function testWebhook() {
    router.post(`/events/${props.event.id}/webhook-test`, { discord_webhook_url: webhookUrl.value }, {
        preserveScroll: true,
        onStart: () => { testing.value = true; },
        onFinish: () => { testing.value = false; },
        onError: (errors) => { webhookError.value = errors.discord_webhook_url ?? trans('launchpad.webhook_test_failed'); },
    });
}
</script>
