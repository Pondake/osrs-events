<template>
    <u-main>
        <u-page>
            <u-container class="max-w-5xl py-12">
                <h1 class="text-3xl font-bold text-highlighted mb-8">{{ $t('settings.title') }}</h1>

                <div class="flex flex-col md:flex-row gap-8 items-start">
                    <!-- Vertical rail on desktop, horizontally scrollable
                         rows on mobile. The row needs overflow-x-auto with
                         shrink-0 + whitespace-nowrap children: without them
                         the items squeeze to fit, wrapping "Users & roles"
                         onto three lines and pushing the last entry off
                         screen entirely with no way to reach it.
                         -mx-4 px-4 lets the scrolled row bleed to the screen
                         edges so it reads as scrollable instead of clipped. -->
                    <nav class="w-full md:w-52 shrink-0 space-y-4 md:space-y-6">
                        <div v-for="group in groups" :key="group.key">
                            <p class="px-3 mb-1 text-xs font-semibold uppercase tracking-wide text-muted">{{ group.label }}</p>
                            <div class="flex md:flex-col gap-1 overflow-x-auto md:overflow-x-visible -mx-4 px-4 md:mx-0 md:px-0 pb-1 md:pb-0">
                                <Link
                                    v-for="item in group.items"
                                    :key="item.to"
                                    :href="item.to"
                                    class="flex min-h-11 items-center gap-2 px-3 py-2 rounded-md text-sm transition-colors shrink-0 whitespace-nowrap md:min-h-0"
                                    :class="current === item.key ? 'bg-elevated text-highlighted font-medium' : 'text-muted hover:bg-elevated/50'"
                                >
                                    <u-icon :name="item.icon" class="size-4 shrink-0" />
                                    {{ item.label }}
                                </Link>
                            </div>
                        </div>
                    </nav>

                    <div class="flex-1 min-w-0 w-full space-y-8">
                        <slot />
                    </div>
                </div>
            </u-container>
        </u-page>
    </u-main>
</template>

<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { settingsGroups, settingsItems } from '@/Support/settingsNav';

/**
 * Personal account settings only — everything admin lives at /admin.
 *
 * The list itself comes from Support/settingsNav.js, because the header's user
 * menu shows the same destinations and the two copies had already drifted
 * apart twice.
 */
const groups = computed(() => settingsGroups());

// Every settings page renders inside this one persistent layout (defineOptions
// in each page), so the active item follows the URL instead of a prop.
const page = usePage();
const current = computed(() => {
    const path = page.url.split(/[?#]/)[0];

    return settingsItems().find((item) => item.to === path)?.key;
});
</script>
