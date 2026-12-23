<template>
    <dl>
        <div v-for="fact in facts" :key="fact.label" class="flex items-baseline justify-between gap-6 border-b border-default py-2.5 last:border-b-0">
            <dt class="text-sm text-muted">{{ fact.label }}</dt>
            <dd class="text-right font-medium text-highlighted">{{ fact.value }}</dd>
        </div>
    </dl>
</template>

<script setup>
defineProps({
    // { label, value }[]
    facts: { type: Array, required: true },
});
</script>
