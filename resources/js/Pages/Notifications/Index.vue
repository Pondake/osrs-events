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

                    <u-button
                        v-if="hasUnread"
                        color="neutral"
                        variant="outline"
                        size="sm"
                        icon="i-lucide-check-check"
                        :label="$t('notifications.bell_mark_all_read')"
                        @click="markAllRead"
                    />
                </div>

                <div class="flex flex-col gap-2 mb-4 sm:flex-row sm:items-center">
                    <u-input
                        v-model="search"
                        icon="i-lucide-search"
                        :placeholder="$t('notifications.page_search')"
                        :aria-label="$t('notifications.page_search')"
                        class="w-full sm:flex-1"
                        @update:model-value="searchSoon"
                    />
                    <div class="grid grid-cols-2 gap-2 sm:flex">
                        <client-only>
                            <u-select
                                :model-value="filters.category ?? 'all'"
                                :items="categoryItems"
                                :aria-label="$t('notifications.page_category')"
                                class="w-full sm:w-52"
                                @update:model-value="(value) => apply({ category: value === 'all' ? null : value })"
                            />
                            <u-select
                                :model-value="filters.perPage"
                                :items="pageSizeItems"
                                :aria-label="$t('notifications.page_per_page')"
                                class="w-full sm:w-36"
                                @update:model-value="(value) => apply({ per_page: value })"
                            />
                        </client-only>
                        <u-button
                            color="neutral"
                            :variant="filters.unread ? 'subtle' : 'outline'"
                            icon="i-lucide-filter"
                            :aria-pressed="filters.unread"
                            :label="$t('notifications.bell_unread_only')"
                            class="col-span-2 justify-center shrink-0"
                            @click="apply({ unread: ! filters.unread })"
                        />
                    </div>
                </div>

                <div v-if="! rows.length" class="text-center py-16 rounded-lg ring ring-default bg-default">
                    <u-icon name="i-lucide-bell" class="size-10 text-dimmed mx-auto mb-3" />
                    <p class="text-sm text-muted">{{ filtering ? $t('notifications.page_no_matches') : $t('notifications.bell_empty') }}</p>
                </div>

                <ul v-else class="divide-y divide-default rounded-lg ring ring-default bg-default overflow-hidden">
                    <li v-for="item in rows" :key="item.id">
                        <a
                            :href="item.path"
                            class="flex items-start gap-3 px-4 py-2.5 hover:bg-elevated transition-colors"
                            @click.prevent="openItem(item)"
                        >
                            <u-icon :name="item.icon" class="size-4 mt-0.5 shrink-0" :class="item.read ? 'text-dimmed' : 'text-primary'" />
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline justify-between gap-3">
                                    <span class="text-sm truncate" :class="item.read ? 'text-muted' : 'font-medium text-highlighted'">{{ item.title }}</span>
                                    <span class="text-xs text-dimmed shrink-0">{{ relativeTime(item.createdAt) }}</span>
                                </span>
                                <span class="block text-sm text-muted">{{ item.body }}</span>
                            </span>
                            <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="item.read ? '' : 'bg-primary'">
                                <span v-if="! item.read" class="sr-only">{{ $t('notifications.bell_unread') }}</span>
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
import { trans } from 'laravel-vue-i18n';
import ClientOnly from '@/Components/ClientOnly.vue';
import { relativeTime } from '@/Support/board';
import { markNotificationRead, notificationRequest } from '@/Support/notifications';

const props = defineProps({
    items: { type: Object, required: true },
    filters: { type: Object, required: true },
    categories: { type: Array, required: true },
    pageSizes: { type: Array, required: true },
    retentionDays: { type: Number, required: true },
});

// A local copy, so a click or "mark all" shows at once without a reload.
const rows = ref(props.items.data);
watch(() => props.items, (value) => { rows.value = value.data; });

const hasUnread = computed(() => rows.value.some((item) => ! item.read));

const filtering = computed(() => props.filters.unread || props.filters.q || props.filters.category);

const categoryItems = computed(() => [
    { value: 'all', label: trans('notifications.page_all_kinds') },
    ...props.categories,
]);

const pageSizeItems = computed(() => props.pageSizes.map((size) => ({
    value: size,
    label: trans('notifications.page_size', { count: size }),
})));

const search = ref(props.filters.q);

// Every change starts again at page 1; empty values stay out of the URL.
function apply(change) {
    const next = {
        unread: props.filters.unread ? 1 : null,
        q: props.filters.q || null,
        category: props.filters.category,
        per_page: props.filters.perPage === props.pageSizes[0] ? null : props.filters.perPage,
        ...change,
    };

    if (next.unread === false) next.unread = null;
    if (next.unread === true) next.unread = 1;
    if (next.per_page === props.pageSizes[0]) next.per_page = null;

    const query = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== null && value !== ''));

    router.get('/notifications', query, { preserveScroll: true, preserveState: true, replace: true });
}

let searchTimer = null;

function searchSoon() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => apply({ q: search.value.trim() || null }), 300);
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
        if (props.filters.unread) router.reload({ only: ['items'] });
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
