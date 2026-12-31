<template>
    <u-modal v-model:open="isOpen" :title="`${$t('tile_editor.title')} ${position + 1}`" :dismissible="false">
        <template #body>
            <div class="space-y-4 py-2">
                <!-- A snake or a ladder moves the player on in the same
                     roll, so nobody is ever standing on one to do anything.
                     The fields are not disabled but gone: a greyed-out task
                     picker still reads as "a task belongs here, just not
                     yet". -->
                <template v-if="!hasTask">
                    <u-alert
                        icon="i-lucide-info"
                        color="neutral"
                        variant="subtle"
                        :description="$t(isJump ? 'tile_editor.jump_has_no_task' : 'tile_editor.reroll_has_no_task')"
                    />
                </template>
                <template v-else>
                    <u-alert
                        v-if="end"
                        icon="i-lucide-flag"
                        color="neutral"
                        variant="subtle"
                        :description="$t(`tile_editor.${end}_hint`)"
                    />

                    <!-- Two sections, the same split BingoSquareModal makes:
                         what the tile asks for, and how what arrives gets
                         counted. -->
                    <p class="text-xs font-medium text-muted uppercase tracking-wide">
                        {{ $t('tile_editor.section_task') }}
                    </p>

                    <u-form-field :label="$t('tile_editor.task_label')" :description="$t('tile_editor.task_desc')">
                        <task-picker v-model="selectedTask" :event-id="eventId" />
                    </u-form-field>

                    <u-form-field :label="$t('tile_editor.title_override')" :description="$t('tile_editor.title_override_desc')">
                        <u-input v-model="form.title_override" class="w-full" :placeholder="selectedTask?.title ?? ''" />
                    </u-form-field>

                    <p class="text-xs font-medium text-muted uppercase tracking-wide pt-2 border-t border-default">
                        {{ $t('tile_editor.section_counting') }}
                    </p>

                    <gather-choice v-if="counting.asksGathered" v-model="form.gathered" />

                    <!-- "Do this N times." Same pair the square editor
                         carries, in the same order. -->
                    <u-form-field
                        :label="$t(counting.countKey)"
                        :description="$t(`${counting.countKey}_desc`)"
                        :error="form.errors.required_count"
                    >
                        <u-input v-model.number="form.required_count" type="number" min="1" max="1000" class="w-full" />
                    </u-form-field>

                    <u-form-field
                        v-if="counting.asksMinimum"
                        :label="$t('tile_editor.min_quantity')"
                        :description="$t('tile_editor.min_quantity_desc')"
                        :error="form.errors.min_quantity"
                    >
                        <u-input v-model.number="form.min_quantity" type="number" min="1" class="w-full" />
                    </u-form-field>
                </template>

                <div class="grid grid-cols-2 gap-4">
                    <u-form-field :label="$t('tile_editor.tile_type')">
                        <u-select v-model="form.type" :items="typeOptions" class="w-full" />
                    </u-form-field>
                    <!-- The number printed on the tile, not the array index
                         behind it. This field was bound straight to
                         `target_position`, which is zero-based — so a host
                         typing 9 got an arrow to tile 10, and the tile list
                         editor two clicks away (which does speak in printed
                         numbers) disagreed with it about the same snake.
                         Reported as "the editor said target tile 9 while the
                         arrow pointed somewhere else". It did. -->
                    <u-form-field
                        v-if="isJump"
                        :label="$t('tile_editor.target_tile')"
                        :description="$t('tile_editor.target_tile_desc', { min: targetMin, max: targetMax })"
                        :error="form.errors.target_position"
                    >
                        <u-input
                            v-model.number="targetTileNumber"
                            type="number"
                            :min="targetMin"
                            :max="targetMax"
                            class="w-full"
                        />
                    </u-form-field>
                </div>
            </div>
        </template>

        <template #footer>
            <div class="flex justify-between gap-2 w-full">
                <u-button v-if="tile" color="error" variant="outline" :label="$t('tile_editor.clear_tile')" @click="clearTile" />
                <div class="flex gap-2 ml-auto">
                    <u-button color="neutral" variant="outline" :label="$t('common.cancel')" @click="isOpen = false" />
                    <u-button color="primary" :label="$t('common.save')" :loading="form.processing" @click="submit" />
                </div>
            </div>
        </template>
    </u-modal>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import GatherChoice from '@/Components/GatherChoice.vue';
import TaskPicker from '@/Components/TaskPicker.vue';
import { canHoldJump, isJumpType, openEnd } from '@/Support/board';
import { countingFor } from '@/Support/taskKind';

const props = defineProps({
    open: { type: Boolean, default: false },
    // Named eventId, not boardId: it always WAS the event id — every caller
    // passes `board.id` from a page whose `board` prop is the event — and
    // the URLs below are /events/{id}/tiles. TaskPicker needs the same value
    // for its own event-scoped endpoints, so the misleading name got fixed
    // rather than propagated.
    eventId: { type: String, required: true },
    position: { type: Number, required: true },
    tile: { type: Object, default: null },
    // How many tiles the board has, so the target can be bounded to one that
    // exists rather than accepting any number and failing later.
    tileCount: { type: Number, default: 0 },
});

const emit = defineEmits(['update:open']);

const isOpen = computed({ get: () => props.open, set: (v) => emit('update:open', v) });

const typeOptions = computed(() => [
    { label: trans('tile_editor.type_normal'), value: 'NORMAL' },
    ...(canHoldJump(props.position, props.tileCount)
        ? [
            { label: trans('tile_editor.type_snake_full'), value: 'SNAKE' },
            { label: trans('tile_editor.type_ladder_full'), value: 'LADDER' },
            { label: trans('tile_editor.type_reroll_full'), value: 'REROLL' },
        ]
        : []),
]);

// Printed numbers: a snake leads to tile 1 up to the one below it, a ladder
// to the one above it up to the last.
const targetMin = computed(() => (form.type === 'LADDER' ? props.position + 2 : 1));
const targetMax = computed(() => (form.type === 'SNAKE' ? props.position : props.tileCount));

const selectedTask = ref(null);

const end = computed(() => openEnd({ position: props.position, task: selectedTask.value, title_override: form.title_override }, props.tileCount));

const counting = computed(() => countingFor(selectedTask.value, form.gathered));

/** Snake and ladder are the same case everywhere below: a move, not a task. */
const isJump = computed(() => isJumpType(form.type));

const hasTask = computed(() => form.type === 'NORMAL');

/**
 * The board stores positions from zero and prints them from one. Everything
 * a host reads — the tile they clicked, the badge on the list, the arrow's
 * own label — is the printed number, so this field is too, and the
 * conversion happens in one place instead of in the reader's head.
 */
const targetTileNumber = computed({
    get: () => (form.target_position === null || form.target_position === undefined ? null : form.target_position + 1),
    set: (value) => {
        const n = Number(value);

        form.target_position = Number.isFinite(n) && n >= 1 ? n - 1 : null;
    },
});

function blankForm() {
    return { title_override: '', min_quantity: 1, gathered: false, required_count: 1, type: 'NORMAL', target_position: null, task_id: null };
}

const form = useForm(blankForm());

watch(
    () => [props.tile, props.open],
    () => {
        if (!props.open) return;

        const t = props.tile;

        form.defaults(t ? {
            title_override: t.title_override ?? '',
            min_quantity: t.min_quantity ?? 1,
            gathered: t.gathered ?? false,
            required_count: t.required_count ?? 1,
            type: t.type,
            target_position: t.target_position,
            task_id: t.task?.id ?? null,
        } : blankForm()).reset();

        selectedTask.value = t?.task ?? null;
    },
    { immediate: true },
);

function submit() {
    // The task is dropped here as well as on the server, rather than only
    // there: a host who typed a title, then changed the type, then changed
    // it back would otherwise get the old title silently reinstated by a
    // form field they can no longer see.
    form.transform((data) => ({
        ...data,
        position: props.position,
        task_id: hasTask.value ? (selectedTask.value?.id ?? null) : null,
        title_override: hasTask.value ? data.title_override : '',
        // A cleared number field is '' rather than 1, and a jump asks for
        // nothing at all — same reason its task and title go above.
        min_quantity: !hasTask.value || !counting.value.asksMinimum ? 1 : (Number(data.min_quantity) || 1),
        gathered: hasTask.value && counting.value.gathered,
        required_count: hasTask.value ? (Number(data.required_count) || 1) : 1,
        target_position: isJump.value ? data.target_position : null,
    })).post(`/events/${props.eventId}/tiles`, { onSuccess: () => (isOpen.value = false) });
}

function clearTile() {
    router.delete(`/events/${props.eventId}/tiles/${props.tile.id}`, {
        preserveScroll: true,
        onSuccess: () => (isOpen.value = false),
    });
}
</script>
