<template>
    <section class="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-lg bg-default px-4 py-3 ring ring-default">
        <div class="basis-full sm:basis-auto">
            <p class="font-semibold text-highlighted">{{ $t('supporters.demo_title') }}</p>
            <p class="text-sm text-muted">{{ $t('supporters.demo_note') }}</p>
        </div>

        <div v-for="kind in KINDS" :key="kind.key" class="flex items-center gap-2">
            <span class="text-sm text-muted">{{ $t(kind.label) }}</span>
            <u-button icon="i-lucide-minus" color="neutral" variant="outline" class="min-h-11 min-w-11 justify-center" :disabled="!demo[kind.key]" :aria-label="$t(kind.remove)" @click="change(kind.key, -1)" />
            <span class="w-6 text-center font-semibold tabular-nums text-highlighted" aria-live="polite">{{ demo[kind.key] }}</span>
            <u-button icon="i-lucide-plus" color="neutral" variant="outline" class="min-h-11 min-w-11 justify-center" :aria-label="$t(kind.add)" @click="change(kind.key, 1)" />
        </div>

        <u-button v-if="demo.person || demo.clan" color="neutral" variant="ghost" class="min-h-11" :label="$t('supporters.demo_clear')" @click="router.delete('/admin/supporters/demo', options)" />
    </section>
</template>

<script setup>
import { router } from '@inertiajs/vue3';

/** Plus and minus for made-up supporters in the camp. Admins only. */
defineProps({
    // { person, clan }
    demo: { type: Object, required: true },
});

const KINDS = [
    { key: 'person', label: 'supporters.demo_people', add: 'supporters.demo_add_person', remove: 'supporters.demo_remove_person' },
    { key: 'clan', label: 'supporters.demo_clans', add: 'supporters.demo_add_clan', remove: 'supporters.demo_remove_clan' },
];

const options = { preserveScroll: true, preserveState: true, onError: (errors) => console.error(errors) };

function change(kind, by) {
    router.post('/admin/supporters/demo', { kind, change: by }, options);
}
</script>
