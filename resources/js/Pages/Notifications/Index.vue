<template>
    <Head :title="$t('notifications.page_title')" />

    <u-main>
        <u-page>
            <u-container class="py-12 max-w-3xl">
                <div class="flex flex-col items-start gap-4 mb-6 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-3xl font-bold text-highlighted">{{ $t('notifications.page_title') }}</h1>
                        <p class="text-sm text-muted mt-1">{{ $t('notifications.page_subtitle', { days: retentionDays }) }}</p>
                    </div>

                    <u-field-group v-if="hasUnread || unreadOnly" size="sm">
                        <u-button
                            color="neutral"
                            :variant="unreadOnly ? 'subtle' : 'outline'"
                            icon="i-lucide-filter"
                            :aria-pressed="unreadOnly"
                            :label="$t('notifications.bell_unread_only')"
                            @click="setFilter(! unreadOnly)"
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

                <div v-if="! rows.length" class="text-center py-16 rounded-lg ring ring-default bg-default">
                    <u-icon name="i-lucide-bell" class="size-10 text-dimmed mx-auto mb-3" />
                    <p class="text-sm text-muted">{{ unreadOnly ? $t('notifications.bell_empty_unread') : $t('notifications.bell_empty') }}</p>
                </div>

                <ul v-else class="divide-y divide-default rounded-lg ring ring-default bg-default overflow-hidden">
                    <li v-for="item in rows" :key="item.id">
                        <a
                            :href="item.path"
                            class="flex items-start gap-3 px-4 py-3 hover:bg-elevated transition-colors"
                            @click.prevent="openItem(item)"
                        >
                            <u-icon :name="item.icon" class="size-5 mt-0.5 shrink-0" :class="item.read ? 'text-dimmed' : 'text-primary'" />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm" :class="item.read ? 'text-muted' : 'font-medium text-highlighted'">{{ item.title }}</span>
                                <span class="block text-sm text-muted">{{ item.body }}</span>
                                <span class="block text-xs text-dimmed mt-0.5">{{ relativeTime(item.createdAt) }}</span>
                            </span>
                            <span v-if="! item.read" class="mt-1.5 size-2 shrink-0 rounded-full bg-primary">
                                <span class="sr-only">{{ $t('notifications.bell_unread') }}</span>
                            </span>
                        </a>
                    </li>
                </ul>

                <div v-if="items.last_page > 1" class="flex items-center justify-between gap-3 mt-4">
                    <u-button
                        color="neutral"
                        variant="outline"
                        icon="i-lucide-chevron-left"
                        :disabled="! items.prev_page_url"
                        :label="$t('notifications.page_newer')"
                        @click="goTo(items.prev_page_url)"
                    />
                    <span class="text-sm text-muted">{{ $t('notifications.page_of', { page: items.current_page, pages: items.last_page }) }}</span>
                    <u-button
                        color="neutral"
                        variant="outline"
                        trailing-icon="i-lucide-chevron-right"
                        :disabled="! items.next_page_url"
                        :label="$t('notifications.page_older')"
                        @click="goTo(items.next_page_url)"
                    />
                </div>
            </u-container>
        </u-page>
    </u-main>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { relativeTime } from '@/Support/board';
import { markNotificationRead, notificationRequest } from '@/Support/notifications';

const props = defineProps({
    items: { type: Object, required: true },
    unreadOnly: { type: Boolean, default: false },
    retentionDays: { type: Number, required: true },
});

// A local copy, so a click or "mark all" shows at once without a reload.
const rows = ref(props.items.data);
watch(() => props.items, (value) => { rows.value = value.data; });

const hasUnread = computed(() => rows.value.some((item) => ! item.read));

function setFilter(unread) {
    router.get('/notifications', unread ? { unread: 1 } : {}, { preserveScroll: true });
}

function goTo(url) {
    if (url) router.visit(url);
}

function openItem(item) {
    markNotificationRead(item);
    router.visit(item.path);
}

async function markAllRead() {
    rows.value.forEach((item) => { item.read = true; });

    try {
        await notificationRequest('/notifications/read-all', 'POST');
        if (props.unreadOnly) router.reload({ only: ['items'] });
    } catch (error) {
        console.error(error);
    }
}

const page = usePage();

onMounted(async () => {
    if (! page.props.notifications?.unseen) return;

    try {
        await notificationRequest('/notifications/seen', 'POST');
        router.reload({ only: ['notifications'] });
    } catch (error) {
        console.error(error);
    }
});
</script>
