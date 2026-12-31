<template>
    <div class="space-y-6">
        <section
            v-for="card in cards"
            :key="card.id"
            class="rounded-lg ring ring-default bg-default"
            data-testid="duplicate-group"
        >
            <template v-for="tasks in card.suggestions" :key="tasks[0].id">
                <div class="flex flex-wrap items-center gap-3 px-4 py-3 border-b border-default">
                    <task-icon :src="keeper(tasks).icon_url" />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-muted">{{ $t('admin.task_merge_result') }}</p>
                        <p class="font-semibold text-highlighted wrap-break-word">{{ keeper(tasks).title }}</p>
                    </div>
                    <confirm-popover
                        :message="$t('admin.task_merge_confirm', { from: names(others(tasks)), into: keeper(tasks).title })"
                        :confirm-label="$t('admin.task_merge_button')"
                        color="primary"
                        :loading="busy"
                        @confirm="(note, done) => merge(tasks, done)"
                    >
                        <u-button icon="i-lucide-merge" size="sm" class="max-sm:min-h-11" :label="$t('admin.task_merge')" />
                    </confirm-popover>
                </div>

                <div class="px-4 py-3">
                    <p class="text-xs text-muted">{{ $t('admin.task_merge_from', { count: tasks.length }) }}</p>
                    <ul class="mt-1 ml-4">
                        <li
                            v-for="task in tasks"
                            :key="task.id"
                            class="relative pl-6 before:absolute before:left-0 before:top-0 before:h-7 before:w-4 before:border-l before:border-b before:border-accented not-last:after:absolute not-last:after:left-0 not-last:after:inset-y-0 not-last:after:border-l not-last:after:border-accented"
                        >
                            <task-duplicate-row :task="task" @edit="$emit('edit', task)">
                                <u-badge v-if="task.id === keeper(tasks).id" color="primary" variant="subtle" :label="$t('admin.task_merge_kept')" />
                                <template v-else>
                                    <u-button
                                        size="xs"
                                        color="neutral"
                                        variant="outline"
                                        class="max-sm:min-h-11"
                                        :label="$t('admin.task_merge_keep')"
                                        @click="chosen[tasks[0].id] = task.id"
                                    />
                                    <u-button
                                        size="xs"
                                        color="neutral"
                                        variant="outline"
                                        class="max-sm:min-h-11"
                                        :disabled="busy"
                                        :label="$t('admin.task_merge_exclude')"
                                        @click="exclude(task, tasks)"
                                    />
                                </template>
                            </task-duplicate-row>
                        </li>
                    </ul>
                </div>
            </template>

            <div v-if="card.separate.length" class="px-4 py-3" :class="{ 'border-t border-default': card.suggestions.length }">
                <p class="text-xs text-muted">
                    {{ card.suggestions.length ? $t('admin.task_merge_separate') : $t('admin.task_merge_all_separate') }}
                </p>
                <task-duplicate-row
                    v-for="task in card.separate"
                    :key="task.id"
                    :task="task"
                    :reason="task.excluded ? $t('admin.task_merge_excluded') : task.goal ? $t('admin.task_goal', { goal: $t(`admin.task_goal_${task.goal}`) }) : null"
                    @edit="$emit('edit', task)"
                >
                    <u-button
                        v-if="task.excluded"
                        size="xs"
                        color="neutral"
                        variant="outline"
                        class="max-sm:min-h-11"
                        :disabled="busy"
                        :label="$t('admin.task_merge_include')"
                        @click="include(task)"
                    />
                </task-duplicate-row>
            </div>
        </section>
    </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import ConfirmPopover from '@/Components/ConfirmPopover.vue';
import TaskDuplicateRow from '@/Components/TaskDuplicateRow.vue';
import TaskIcon from '@/Components/TaskIcon.vue';

const props = defineProps({
    groups: { type: Array, required: true },
});

defineEmits(['edit']);

const busy = ref(false);
// Which name to keep, per suggestion, when it is not the first one.
const chosen = ref({});

// Groups with something to merge first; the rest needs no work.
const cards = computed(() => props.groups
    .map((group) => ({ ...group, id: (group.suggestions[0] ?? group.separate)[0].id }))
    .sort((a, b) => (b.suggestions.length > 0) - (a.suggestions.length > 0)));

const keeper = (tasks) => tasks.find((task) => task.id === chosen.value[tasks[0].id]) ?? tasks[0];
const others = (tasks) => tasks.filter((task) => task.id !== keeper(tasks).id);
const names = (tasks) => tasks.map((task) => `"${task.title}"`).join(', ');

function visit(method, url, data, done) {
    busy.value = true;

    router.visit(url, {
        method,
        data,
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            busy.value = false;
            done?.();
        },
    });
}

function merge(tasks, done) {
    visit('post', `/admin/tasks/${keeper(tasks).id}/merge`, { from: others(tasks).map((task) => task.id) }, done);
}

function exclude(task, tasks) {
    visit('post', `/admin/tasks/${task.id}/exclusions`, {
        others: tasks.filter((other) => other.id !== task.id).map((other) => other.id),
    });
}

function include(task) {
    visit('delete', `/admin/tasks/${task.id}/exclusions`, {});
}
</script>
