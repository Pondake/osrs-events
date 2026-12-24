<template>
    <section aria-labelledby="your-events" class="rounded-xl p-4 sm:p-6 bg-primary/10 ring ring-primary/30">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <div>
                <h2 id="your-events" class="text-xl font-semibold text-highlighted">{{ $t('events.hub_mine') }}</h2>
                <p class="text-sm text-muted">{{ $t('events.hub_mine_desc') }}</p>
            </div>
            <u-button
                v-if="total > events.length"
                href="/my-events"
                size="sm"
                variant="ghost"
                color="primary"
                trailing-icon="i-lucide-arrow-right"
                :label="$t('events.hub_mine_all', { count: total })"
            />
        </div>

        <div v-if="events.length" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <your-event-card v-for="event in events" :key="event.id" :event="event" />
        </div>
        <p v-else class="text-sm text-muted">{{ $t('events.hub_mine_empty') }}</p>
    </section>
</template>

<script setup>
import YourEventCard from '@/Components/YourEventCard.vue';

defineProps({
    events: { type: Array, required: true },
    total: { type: Number, required: true },
});
</script>
