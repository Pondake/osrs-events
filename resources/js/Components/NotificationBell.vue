<template>
    <u-popover v-model:open="open" :content="{ align: 'end', sideOffset: 8 }" :ui="{ content: 'z-[60] w-[min(24rem,calc(100vw-1rem))]' }">
        <span class="relative inline-flex">
            <u-button
                icon="i-lucide-bell"
                color="neutral"
                variant="ghost"
                :aria-label="unseen > 0 ? $t('notifications.bell_label_unseen', { count: unseen }) : $t('notifications.bell_label')"
            />
            <span
                v-if="unseen > 0"
                class="pointer-events-none absolute top-0.5 right-0.5 min-w-4 h-4 px-1 rounded-full bg-primary text-inverted text-[10px] font-semibold leading-4 text-center"
                aria-hidden="true"
            >{{ unseen > 9 ? '9+' : unseen }}</span>
        </span>

        <template #content>
            <div class="flex items-center justify-between gap-2 px-3 py-2 border-b border-default">
                <span class="text-sm font-semibold text-highlighted">{{ $t('notifications.bell_label') }}</span>
                <u-field-group v-if="hasUnread || unreadOnly" size="xs">
                    <u-button
                        color="neutral"
                        :variant="unreadOnly ? 'subtle' : 'outline'"
                        icon="i-lucide-filter"
                        :aria-pressed="unreadOnly"
                        :label="$t('notifications.bell_unread_only')"
                        @click="toggleUnreadOnly"
                    />
                    <u-button
                        v-if="hasUnread"
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-check-check"
                        :label="$t('notifications.bell_mark_all_read')"
                        @click="markAllRead"
                    />
                </u-field-group>
            </div>

            <div class="max-h-[min(28rem,70vh)] overflow-y-auto">
                <div v-if="loading && ! items.length" class="flex justify-center py-6">
                    <u-icon name="i-lucide-loader-circle" class="size-5 animate-spin text-muted" />
                </div>

                <p v-else-if="failed" class="px-3 py-6 text-sm text-error text-center">{{ $t('notifications.bell_load_error') }}</p>

                <p v-else-if="! items.length" class="px-3 py-6 text-sm text-muted text-center">{{ unreadOnly ? $t('notifications.bell_empty_unread') : $t('notifications.bell_empty') }}</p>

                <ul v-else class="divide-y divide-default">
                    <li v-for="item in items" :key="item.id">
                        <a
                            :href="item.path"
                            class="flex items-start gap-3 px-3 py-2.5 hover:bg-elevated transition-colors"
                            @click.prevent="openItem(item)"
                        >
                            <u-icon :name="item.icon" class="size-4 mt-0.5 shrink-0" :class="item.read ? 'text-dimmed' : 'text-primary'" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm" :class="item.read ? 'text-muted' : 'font-medium text-highlighted'">{{ item.title }}</span>
                                <span class="block text-sm text-muted line-clamp-2">{{ item.body }}</span>
                                <span class="block text-xs text-dimmed mt-0.5">{{ relativeTime(item.createdAt) }}</span>
                            </span>
                            <span v-if="! item.read" class="mt-1.5 size-2 shrink-0 rounded-full bg-primary">
                                <span class="sr-only">{{ $t('notifications.bell_unread') }}</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </div>

            <div class="flex items-center justify-between gap-2 px-3 py-2 border-t border-default">
                <a href="/notifications" class="inline-flex items-center max-sm:min-h-11 text-xs font-medium text-default hover:text-primary transition-colors" @click.prevent="visit('/notifications')">
                    {{ $t('notifications.bell_view_all') }}
                </a>
                <a href="/settings/notifications" class="inline-flex items-center max-sm:min-h-11 text-xs text-muted hover:text-primary transition-colors" @click.prevent="visit('/settings/notifications')">
                    {{ $t('notifications.bell_settings') }}
                </a>
            </div>
        </template>
    </u-popover>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { useCurrentPage } from '@/Support/pageState';
import { relativeTime } from '@/Support/board';
import { markNotificationRead, notificationRequest } from '@/Support/notifications';

const page = useCurrentPage();
const serverUnseen = computed(() => page.value.props?.notifications?.unseen ?? 0);

// Local copy so opening the bell clears the count at once, without waiting
// for the next page visit to bring a fresh prop.
const unseen = ref(serverUnseen.value);
watch(serverUnseen, (value) => { unseen.value = value; });

const open = ref(false);
const items = ref([]);
const loading = ref(false);
const failed = ref(false);
const unreadOnly = ref(false);
const hasUnread = computed(() => items.value.some((item) => ! item.read));

async function load() {
    loading.value = true;
    failed.value = false;

    try {
        const data = await notificationRequest(unreadOnly.value ? '/notifications/latest?unread=1' : '/notifications/latest');
        items.value = data.items;

        if (data.unseen > 0) {
            unseen.value = 0;
            await notificationRequest('/notifications/seen', 'POST');
        }
    } catch (error) {
        console.error(error);
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(open, (value) => { if (value) load(); });

function visit(path) {
    open.value = false;
    router.visit(path);
}

function openItem(item) {
    open.value = false;

    markNotificationRead(item);
    router.visit(item.path);
}

function toggleUnreadOnly() {
    unreadOnly.value = ! unreadOnly.value;
    load();
}

async function markAllRead() {
    items.value.forEach((item) => { item.read = true; });
    if (unreadOnly.value) items.value = [];

    try {
        await notificationRequest('/notifications/read-all', 'POST');
    } catch (error) {
        console.error(error);
    }
}

let lastRefresh = Date.now();

function refresh() {
    lastRefresh = Date.now();
    router.reload({ only: ['notifications'] });

    if (open.value) load();
}

function onWorkerMessage(event) {
    if (event.data?.type === 'app:notification') refresh();
}

// A tab left in the background has a stale count; a minute is fresh enough.
function onVisible() {
    if (document.visibilityState === 'visible' && Date.now() - lastRefresh > 60_000) refresh();
}

onMounted(() => {
    navigator.serviceWorker?.addEventListener('message', onWorkerMessage);
    document.addEventListener('visibilitychange', onVisible);
});

onBeforeUnmount(() => {
    navigator.serviceWorker?.removeEventListener('message', onWorkerMessage);
    document.removeEventListener('visibilitychange', onVisible);
});
</script>
