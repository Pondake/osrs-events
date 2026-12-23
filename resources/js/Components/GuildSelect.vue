<template>
    <u-select-menu
        v-model="model"
        :items="items"
        value-key="value"
        :avatar="selectedAvatar"
        :loading="loading"
        :placeholder="placeholder"
        :search-input="{ placeholder: $t('common.search'), icon: 'i-lucide-search' }"
        class="w-full"
    />
</template>

<script setup>
import { computed } from 'vue';

const model = defineModel({ type: String, default: undefined });

const props = defineProps({
    // { label, value, avatar }, where value is never an empty string.
    items: { type: Array, required: true },
    loading: { type: Boolean, default: false },
    placeholder: { type: String, default: undefined },
});

// The closed menu renders its own `avatar` prop, never the selected item's.
const selectedAvatar = computed(() => props.items.find((item) => item.value === model.value)?.avatar);
</script>
