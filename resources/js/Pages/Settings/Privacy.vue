<template>
    <settings-layout current="privacy">
        <Head :title="$t('settings.privacy_title')" />

        <u-card>
            <template #header>
                <p class="font-medium">{{ $t('settings.privacy_title') }}</p>
                <p class="text-sm text-muted">{{ $t('settings.privacy_desc') }}</p>
            </template>

            <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <p class="font-medium">{{ $t('settings.privacy_leaderboards') }}</p>
                    <p class="text-sm text-muted">
                        {{ $t('settings.privacy_leaderboards_desc') }}
                        <a href="/leaderboards" class="text-primary underline-offset-2 hover:underline">{{ $t('settings.privacy_leaderboards_link') }}</a>
                    </p>
                </div>
                <u-switch v-model="show" :aria-label="$t('settings.privacy_leaderboards')" class="shrink-0 mt-0.5" @update:model-value="save" />
            </div>
        </u-card>
    </settings-layout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import SettingsLayout from '@/Components/SettingsLayout.vue';

const props = defineProps({
    showOnLeaderboards: { type: Boolean, required: true },
});

const show = ref(props.showOnLeaderboards);

function save() {
    router.put('/settings/privacy', { show_on_leaderboards: show.value }, { preserveScroll: true });
}
</script>
