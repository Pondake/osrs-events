<template>
    <div>
        <div class="flex items-center gap-4">
            <div class="grid size-14 shrink-0 place-items-center rounded-lg bg-elevated">
                <img v-if="square.iconUrl" :src="square.iconUrl" alt="" class="size-10 object-contain [image-rendering:pixelated]" />
                <u-icon v-else name="i-lucide-scroll-text" class="size-7 text-muted" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-highlighted break-words">{{ square.label ?? $t('battleship.square_empty') }}</p>
                <p v-if="square.task?.description && !brief" class="mt-0.5 text-sm text-muted">{{ square.task.description }}</p>
            </div>
        </div>
        <p v-if="obtainNotice(square.obtain)" class="mt-3 text-sm text-muted">
            {{ $t(obtainNotice(square.obtain, square.requiredCount), { n: square.requiredCount }) }}
        </p>
        <p v-if="square.minQuantity > 1" class="mt-3 text-sm text-muted">{{ $t('common.min_quantity_notice', { n: square.minQuantity }) }}</p>
        <p v-if="square.requiredCount > 1 && square.obtain !== 'gather'" class="mt-3 text-sm text-muted">
            {{ progress === null ? $t('common.required_count_notice', { n: square.requiredCount }) : $t('common.progress_notice', { done: progress, total: square.requiredCount }) }}
        </p>
    </div>
</template>

<script setup>
import { obtainNotice } from '@/Support/taskKind';

/** What a square asks for. */
defineProps({
    square: { type: Object, required: true },
    // Left out for a reader who is not working on it.
    progress: { type: Number, default: null },
    brief: { type: Boolean, default: false },
});
</script>
