<template>
    <Head :title="$t('settings.nav_admin_feedback')" />

    <admin-layout current="feedback" :title="$t('settings.nav_admin_feedback')" :description="$t('admin.feedback_subtitle')">
        <template #actions>
            <u-button to="/feedback" size="sm" class="max-sm:hidden" color="neutral" variant="outline" icon="i-lucide-external-link" :label="$t('admin.feedback_view_page')" />
        </template>

        <nav class="grid grid-cols-3 gap-3" :aria-label="$t('admin.feedback_filter_label')">
            <u-link
                v-for="tile in tiles"
                :key="tile.status"
                :to="`/admin/feedback?status=${tile.status}`"
                :aria-current="tile.status === status ? 'page' : undefined"
                raw
                class="block rounded-lg ring bg-default px-3 py-2 transition-colors"
                :class="tile.status === status ? 'ring-primary' : 'ring-default hover:bg-elevated/50'"
            >
                <span class="flex items-center gap-1.5 text-xs text-muted">
                    <u-icon :name="tile.icon" class="size-3.5 shrink-0" />
                    <span class="truncate">{{ tile.label }}</span>
                </span>
                <span class="block text-xl font-semibold text-highlighted tabular-nums">{{ counts[tile.status] }}</span>
            </u-link>
        </nav>

        <ul v-if="feedback.data.length" class="divide-y divide-default rounded-lg ring ring-default bg-default">
            <li v-for="item in feedback.data" :key="item.id" class="px-4 py-3 space-y-2">
                <div class="flex items-center gap-2 flex-wrap text-xs text-muted">
                    <u-badge :color="item.kind === 'idea' ? 'primary' : 'neutral'" variant="subtle" size="sm" :label="$t(`feedback.kind_${item.kind}`)" />
                    <a v-if="item.sender" :href="`/admin/users/${item.sender.id}`" class="inline-flex max-sm:min-h-11 items-center hover:text-highlighted hover:underline">{{ item.sender.name }}</a>
                    <span v-else>{{ $t('admin.feedback_anonymous') }}</span>
                    <span class="tabular-nums">{{ formatTimestamp(item.created_at) }} UTC</span>
                </div>

                <p class="text-sm text-highlighted whitespace-pre-line wrap-anywhere">{{ item.message }}</p>

                <div class="flex items-center gap-1 flex-wrap -ms-2">
                    <u-button
                        v-if="!item.is_spam"
                        size="xs"
                        color="neutral"
                        variant="ghost"
                        class="max-sm:min-h-11"
                        :icon="item.handled ? 'i-lucide-undo-2' : 'i-lucide-check'"
                        :label="item.handled ? $t('admin.feedback_reopen') : $t('admin.feedback_handle')"
                        @click="update(item, { handled: !item.handled })"
                    />
                    <u-button
                        size="xs"
                        color="neutral"
                        variant="ghost"
                        class="max-sm:min-h-11"
                        :icon="item.is_spam ? 'i-lucide-inbox' : 'i-lucide-ban'"
                        :label="item.is_spam ? $t('admin.feedback_not_spam') : $t('admin.feedback_spam')"
                        @click="update(item, { is_spam: !item.is_spam })"
                    />
                    <confirm-popover
                        :message="$t('admin.feedback_delete_confirm')"
                        :confirm-label="$t('common.delete')"
                        :loading="deletingId === item.id"
                        @confirm="(note, done) => destroy(item, done)"
                    >
                        <u-button size="xs" color="error" variant="ghost" class="max-sm:min-h-11 max-sm:min-w-11 justify-center" icon="i-lucide-trash-2" :aria-label="$t('common.delete')" />
                    </confirm-popover>
                </div>
            </li>
        </ul>

        <div v-else class="text-center py-12 rounded-lg ring ring-default bg-default">
            <u-icon name="i-lucide-message-square" class="size-8 text-dimmed mx-auto mb-2" />
            <p class="text-sm text-muted">{{ $t(`admin.feedback_empty_${status}`) }}</p>
        </div>

        <div v-if="feedback.last_page > 1" class="flex items-center justify-between gap-3">
            <p class="text-sm text-muted">{{ $t('admin.feedback_page_of', { current: feedback.current_page, last: feedback.last_page, total: feedback.total }) }}</p>
            <div class="flex gap-2">
                <u-button
                    :href="feedback.prev_page_url ?? undefined"
                    :disabled="!feedback.prev_page_url"
                    color="neutral"
                    variant="subtle"
                    icon="i-lucide-chevron-left"
                    :label="$t('common.previous')"
                />
                <u-button
                    :href="feedback.next_page_url ?? undefined"
                    :disabled="!feedback.next_page_url"
                    color="neutral"
                    variant="subtle"
                    trailing-icon="i-lucide-chevron-right"
                    :label="$t('common.next')"
                />
            </div>
        </div>
    </admin-layout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AdminLayout from '@/Components/AdminLayout.vue';
import ConfirmPopover from '@/Components/ConfirmPopover.vue';
import { formatTimestamp } from '@/Support/audit';

defineProps({
    feedback: { type: Object, required: true },
    status: { type: String, required: true },
    counts: { type: Object, required: true },
});

const tiles = [
    { status: 'open', icon: 'i-lucide-inbox', label: trans('admin.feedback_status_open') },
    { status: 'handled', icon: 'i-lucide-check', label: trans('admin.feedback_status_handled') },
    { status: 'spam', icon: 'i-lucide-ban', label: trans('admin.feedback_status_spam') },
];

function update(item, changes) {
    router.patch(`/admin/feedback/${item.id}`, changes, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
    });
}

const deletingId = ref(null);

function destroy(item, done) {
    deletingId.value = item.id;

    router.delete(`/admin/feedback/${item.id}`, {
        preserveScroll: true,
        onError: (errors) => console.error(errors),
        onFinish: () => {
            deletingId.value = null;
            done?.();
        },
    });
}
</script>
