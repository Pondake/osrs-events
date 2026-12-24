<template>
    <!-- While the site is locked, a button that lands on a password box reads
         as broken; a sentence reads as not yet. -->
    <u-alert
        v-if="locked"
        color="neutral"
        variant="subtle"
        icon="i-lucide-lock"
        class="max-w-lg"
        :description="$t('lock.app_not_open')"
    />
    <template v-else>
        <u-button v-if="isAuthenticated" to="/events" size="xl" color="primary" icon="i-lucide-plus" :label="$t('landing.cta_create')" />
        <u-button v-else href="/login" size="xl" color="primary" icon="i-lucide-plus" :label="$t('landing.cta_create')" />
        <u-button :to="eventsHref(type)" size="xl" color="neutral" variant="outline" trailing-icon="i-lucide-arrow-right" :label="$t('landing.cta_browse')" />
    </template>
</template>

<script setup>
import { useAuth } from '@/Composables/useAuth';
import { useSiteLock } from '@/Composables/useSiteLock';
import { eventsHref } from '@/Support/eventTypes';

defineProps({
    // The event type this guide is about; the events page opens filtered on it.
    type: { type: String, default: null },
});

const { isAuthenticated } = useAuth();
const { locked } = useSiteLock();
</script>
