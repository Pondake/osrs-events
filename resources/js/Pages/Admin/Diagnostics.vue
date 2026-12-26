<template>
    <Head :title="$t('diagnostics.title')" />

    <admin-layout current="diagnostics" :title="$t('diagnostics.title')" :description="$t('diagnostics.description')">
        <nav :ref="showCurrent" class="flex gap-1 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-1 border-b border-default" :aria-label="$t('diagnostics.title')">
            <Link
                v-for="tab in tabs"
                :key="tab.href"
                :href="tab.href"
                :aria-current="tab.active ? 'page' : undefined"
                class="flex min-h-11 items-center gap-2 px-3 py-2 rounded-t-md text-sm shrink-0 whitespace-nowrap border-b-2 -mb-px transition-colors sm:min-h-0"
                :class="tab.active
                    ? 'border-primary text-highlighted font-medium'
                    : 'border-transparent text-muted hover:text-highlighted'"
            >
                <u-icon :name="tab.icon" class="size-4 shrink-0" />
                {{ tab.label }}
            </Link>
        </nav>

        <template v-if="! group">
            <div class="flex items-center gap-3 flex-wrap">
                <u-badge
                    :color="badgeColor[overall]"
                    variant="subtle"
                    size="lg"
                    :icon="toneIcon[overall]"
                    :label="overallLabel"
                />

                <u-button
                    color="neutral"
                    variant="outline"
                    size="sm"
                    icon="i-lucide-refresh-cw"
                    :loading="refreshing"
                    :label="$t('diagnostics.refresh')"
                    @click="refresh"
                />
            </div>

            <u-card :ui="{ body: 'p-0 sm:p-0' }">
                <div class="divide-y divide-default">
                    <Link
                        v-for="item in groups"
                        :key="item.key"
                        :href="`/admin/diagnostics/${item.key}`"
                        class="flex items-center gap-3 px-4 py-4 sm:px-6 transition-colors hover:bg-elevated/50"
                    >
                        <u-icon :name="item.icon" class="size-5 shrink-0" :class="toneText[item.status]" />

                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-highlighted">{{ item.label }}</p>
                            <p v-if="problems(item)" class="text-sm text-muted">{{ problems(item) }}</p>
                        </div>

                        <u-badge
                            :color="badgeColor[item.status]"
                            variant="subtle"
                            size="sm"
                            class="shrink-0"
                            :label="$t(`diagnostics.status_${item.status}`)"
                        />
                        <u-icon name="i-lucide-chevron-right" class="size-4 shrink-0 text-dimmed" />
                    </Link>
                </div>
            </u-card>
        </template>

        <template v-else>
            <u-card>
                <template #header>
                    <div class="flex items-start justify-between gap-4 flex-wrap">
                        <div class="min-w-0">
                            <p class="font-semibold text-highlighted">{{ $t('diagnostics.checks') }}</p>
                            <p class="text-sm text-muted">{{ group.description }}</p>
                        </div>

                        <u-button
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-refresh-cw"
                            :loading="refreshing"
                            :label="$t('diagnostics.refresh')"
                            @click="refresh"
                        />
                    </div>
                </template>

                <div class="divide-y divide-default -my-2">
                    <div v-for="(check, index) in group.checks" :key="index" class="py-3 flex items-start gap-3">
                        <u-icon :name="toneIcon[check.status]" class="size-4 shrink-0 mt-0.5" :class="toneText[check.status]" />

                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-highlighted">{{ check.label }}</p>
                            <p class="text-sm text-muted break-words">{{ check.detail }}</p>
                            <p v-if="check.fix" class="text-sm mt-1" :class="toneText[check.status]">
                                {{ check.fix }}
                            </p>
                            <u-button
                                v-if="check.key === 'wom_standings'"
                                size="xs"
                                color="warning"
                                variant="outline"
                                class="mt-2"
                                :label="$t('diagnostics.standings_details')"
                                @click="showStandingsModal = true"
                            />
                        </div>
                    </div>
                </div>
            </u-card>

            <u-card v-if="group.key !== 'rendering'">
                <template #header>
                    <p class="font-semibold text-highlighted">{{ $t('diagnostics.try_it') }}</p>
                </template>

                <template v-if="group.key === 'push'">
                    <div class="space-y-3">
                        <p class="text-sm text-muted">{{ $t('diagnostics.test_push_desc') }}</p>

                        <div class="flex items-end gap-2 flex-wrap">
                            <client-only>
                                <u-form-field :label="$t('diagnostics.test_push_category')" class="min-w-56">
                                    <u-select v-model="pushCategory" :items="categoryOptions" class="w-full" />
                                </u-form-field>
                            </client-only>

                            <u-button
                                color="primary"
                                size="sm"
                                icon="i-lucide-send"
                                :loading="sending === 'push'"
                                :label="$t('diagnostics.test_push')"
                                @click="testPush"
                            />
                        </div>

                        <p v-if="! myDevices.length" class="text-sm text-warning">
                            {{ $t('diagnostics.test_push_no_devices') }}
                        </p>
                        <p v-else class="text-sm text-muted">
                            {{ $t('diagnostics.test_push_targets', { devices: deviceSummary }) }}
                        </p>
                    </div>
                </template>

                <template v-if="group.key === 'mail'">
                    <div class="space-y-3">
                        <p class="text-sm text-muted">{{ $t('diagnostics.test_mail_desc') }}</p>

                        <u-button
                            color="primary"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-mail"
                            :loading="sending === 'mail'"
                            :label="$t('diagnostics.test_mail')"
                            @click="testMail"
                        />
                    </div>

                    <div class="mt-6 pt-6 border-t border-default space-y-3">
                        <p class="text-sm text-muted">{{ $t('diagnostics.example_mail_desc') }}</p>

                        <div class="flex items-end gap-2 flex-wrap">
                            <client-only>
                                <u-form-field :label="$t('diagnostics.example_mail_which')" class="min-w-56">
                                    <u-select v-model="exampleMail" :items="exampleMailOptions" class="w-full" />
                                </u-form-field>
                            </client-only>

                            <u-button
                                color="primary"
                                variant="outline"
                                size="sm"
                                icon="i-lucide-mails"
                                :loading="sending === 'example-mail'"
                                :label="$t('diagnostics.example_mail_send')"
                                @click="sendExampleMail"
                            />
                        </div>
                    </div>
                </template>

                <template v-if="group.key === 'wom'">
                    <div class="space-y-3">
                        <p class="text-sm text-muted">{{ $t('diagnostics.wom_check_desc') }}</p>

                        <form class="flex items-end gap-2 flex-wrap" @submit.prevent="checkWom">
                            <u-form-field :label="$t('diagnostics.wom_check_username')" :error="womForm.errors.username">
                                <u-input v-model="womForm.username" :placeholder="$t('diagnostics.wom_check_placeholder')" class="w-56" />
                            </u-form-field>

                            <u-button
                                type="submit"
                                color="primary"
                                variant="outline"
                                size="sm"
                                icon="i-lucide-search"
                                :loading="womForm.processing"
                                :label="$t('diagnostics.wom_check')"
                            />
                        </form>
                    </div>
                </template>

                <template v-if="group.key === 'schedule'">
                    <div class="space-y-3">
                        <p class="text-sm text-muted">{{ $t('diagnostics.sweep_desc') }}</p>

                        <u-button
                            color="neutral"
                            variant="outline"
                            size="sm"
                            icon="i-lucide-play"
                            :loading="sending === 'sweep'"
                            :label="$t('diagnostics.sweep_run')"
                            @click="runSweep"
                        />
                        <pre
                            v-if="sweepOutput"
                            class="text-xs bg-elevated rounded-md p-3 overflow-x-auto max-h-72 overflow-y-auto whitespace-pre"
                        >{{ sweepOutput }}</pre>
                    </div>
                </template>
            </u-card>
        </template>

        <client-only>
            <standings-failures-modal v-model:open="showStandingsModal" />
        </client-only>
    </admin-layout>
</template>

<script setup>
import { computed, defineAsyncComponent, nextTick, ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AdminLayout from '@/Components/AdminLayout.vue';
import ClientOnly from '@/Components/ClientOnly.vue';

const StandingsFailuresModal = defineAsyncComponent(() => import('@/Components/StandingsFailuresModal.vue'));

const showStandingsModal = ref(false);

const props = defineProps({
    groups: { type: Array, required: true },
    section: { type: String, default: null },
    categories: { type: Array, default: () => [] },
    exampleMails: { type: Array, default: () => [] },
    myDevices: { type: Array, default: () => [] },
});

const page = usePage();

const toneIcon = {
    ok: 'i-lucide-circle-check',
    warn: 'i-lucide-triangle-alert',
    fail: 'i-lucide-circle-x',
    info: 'i-lucide-info',
};

const toneText = {
    ok: 'text-success',
    warn: 'text-warning',
    fail: 'text-error',
    info: 'text-muted',
};

const badgeColor = {
    ok: 'success',
    warn: 'warning',
    fail: 'error',
    info: 'neutral',
};

const group = computed(() => props.groups.find((item) => item.key === props.section) ?? null);

const tabs = computed(() => [
    { label: trans('diagnostics.overview'), icon: 'i-lucide-stethoscope', href: '/admin/diagnostics', active: ! group.value },
    ...props.groups.map((item) => ({
        label: item.label,
        icon: item.icon,
        href: `/admin/diagnostics/${item.key}`,
        active: item.key === props.section,
    })),
]);

/** On a phone the tabs scroll sideways, and the current one can start out of view. */
function showCurrent(nav) {
    nextTick(() => nav?.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest', inline: 'center' }));
}

const problems = (item) => item.checks
    .filter((check) => ['fail', 'warn'].includes(check.status))
    .map((check) => check.label)
    .join(', ');

/**
 * The page's own verdict, which is the worst verdict any group reached.
 * `info` never counts — a page of facts with nothing checked is not passing.
 */
const overall = computed(() => {
    const statuses = props.groups.map((group) => group.status);

    if (statuses.includes('fail')) return 'fail';
    if (statuses.includes('warn')) return 'warn';

    return 'ok';
});

const overallLabel = computed(() => {
    const failing = props.groups.filter((group) => group.status === 'fail').length;
    const warning = props.groups.filter((group) => group.status === 'warn').length;

    if (failing > 0) return trans('diagnostics.overall_fail', { count: failing });
    if (warning > 0) return trans('diagnostics.overall_warn', { count: warning });

    return trans('diagnostics.overall_ok');
});

const categoryOptions = computed(() =>
    props.categories.map((category) => ({ label: category.label, value: category.key })),
);

const pushCategory = ref(props.categories[0]?.key ?? 'claim_reviewed');

const exampleMail = ref('all');

const exampleMailOptions = computed(() =>
    ['all', ...props.exampleMails].map((key) => ({ label: trans(`diagnostics.example_mail_${key}`), value: key })),
);

const deviceSummary = computed(() =>
    props.myDevices
        .filter((device) => ! device.expired)
        .map((device) => `${device.label} (${device.fingerprint})`)
        .join(', '),
);

const refreshing = ref(false);
const sending = ref(null);

function refresh() {
    refreshing.value = true;
    router.reload({
        only: ['groups', 'myDevices'],
        onError: (errors) => console.error(errors),
        onFinish: () => (refreshing.value = false),
    });
}

function post(url, data, key) {
    sending.value = key;

    router.post(url, data, {
        preserveScroll: true,
        // The checks are read from the same request that ran the action, so a
        // test that fixes nothing still shows the state it left behind.
        onError: (errors) => console.error(errors),
        onFinish: () => (sending.value = null),
    });
}

function testPush() {
    post('/admin/diagnostics/push', { category: pushCategory.value }, 'push');
}

function testMail() {
    post('/admin/diagnostics/mail', {}, 'mail');
}

function sendExampleMail() {
    post('/admin/diagnostics/example-mail', { mail: exampleMail.value }, 'example-mail');
}

function runSweep() {
    post('/admin/diagnostics/sweep', {}, 'sweep');
}

const womForm = useForm({ username: '' });

function checkWom() {
    womForm.post('/admin/diagnostics/wom', {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
    });
}

// Flashed by the sweep action rather than returned as a page prop — it is a
// one-off payload from one action to one page, the same shape as lastRoll.
const sweepOutput = computed(() => page.props?.flash?.sweepOutput ?? null);
</script>
