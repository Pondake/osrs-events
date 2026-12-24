<template>
    <client-only>
        <u-popover v-model:open="open" :ui="{ content: 'w-72 p-4' }">
            <u-button size="xs" class="max-sm:min-h-11" icon="i-lucide-circle-play" :label="$t('battleship.start_now')" />

            <template #content>
                <div class="space-y-3 text-sm" data-start-battle>
                    <p class="text-highlighted">{{ text }}</p>
                    <template v-if="!battle.blocker">
                        <p class="text-muted">{{ $t('battleship.start_now_final') }}</p>
                        <div class="flex justify-end gap-2">
                            <u-button class="max-sm:min-h-11" size="xs" color="neutral" variant="ghost" :label="$t('common.cancel')" @click="open = false" />
                            <u-button class="max-sm:min-h-11" size="xs" :label="$t('battleship.start_now_confirm')" :loading="starting" @click="start" />
                        </div>
                    </template>
                </div>
            </template>
        </u-popover>
    </client-only>
</template>

<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import ClientOnly from '@/Components/ClientOnly.vue';

const props = defineProps({
    eventId: { type: String, required: true },
    battle: { type: Object, required: true },
});

const open = ref(false);
const starting = ref(false);

const text = computed(() => {
    if (props.battle.blocker) return trans(`battleship.blocked_${props.battle.blocker}`);

    const waiting = props.battle.teams.filter((team) => !team.ready);
    if (!waiting.length) return trans('battleship.start_now_ready');

    return waiting.length === 1
        ? trans('battleship.start_now_waiting', { team: waiting[0].name })
        : trans('battleship.start_now_waiting_both');
});

function start() {
    router.post(`/events/${props.eventId}/battleship/start`, {}, {
        preserveScroll: true,
        onStart: () => (starting.value = true),
        onSuccess: () => (open.value = false),
        onError: (errors) => console.error(errors),
        onFinish: () => (starting.value = false),
    });
}
</script>
