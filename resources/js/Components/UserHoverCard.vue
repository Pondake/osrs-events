<template>
    <client-only>
        <u-popover
            mode="hover"
            :open-delay="250"
            :close-delay="100"
            :content="{ side: 'right', align: 'start', sideOffset: 8 }"
            :ui="{ content: 'z-[60] w-64 max-w-[calc(100vw-1rem)] p-3' }"
        >
            <slot />

            <template #content>
                <div class="flex items-center gap-3 min-w-0">
                    <u-avatar :src="user.avatarUrl ?? undefined" :alt="user.name" size="md" />
                    <div class="min-w-0">
                        <div class="font-semibold text-highlighted truncate">{{ user.name }}</div>
                        <div v-if="showUsername" class="text-xs text-muted truncate">@{{ user.discordUsername }}</div>
                    </div>
                </div>

                <div class="mt-3 border-t border-default pt-2">
                    <div class="text-xs text-muted mb-1">{{ $t('admin.user_characters') }}</div>
                    <ul v-if="user.characters.length" class="space-y-1 text-sm">
                        <li v-for="character in user.characters" :key="character.username" class="flex items-center gap-2 min-w-0">
                            <span class="truncate flex-1 min-w-0">{{ character.username }}</span>
                            <u-badge :label="character.isMain ? $t('admin.user_main') : $t('admin.user_alt')" size="xs" :color="character.isMain ? 'primary' : 'neutral'" variant="subtle" />
                            <u-icon v-if="character.proven" name="i-lucide-shield-check" class="size-4 text-success shrink-0" :title="$t('admin.user_proven')" />
                        </li>
                    </ul>
                    <p v-else class="text-sm text-muted">{{ $t('admin.user_no_characters') }}</p>
                </div>
            </template>
        </u-popover>

        <template #fallback>
            <slot />
        </template>
    </client-only>
</template>

<script setup>
import { computed } from 'vue';
import ClientOnly from '@/Components/ClientOnly.vue';

const props = defineProps({
    user: { type: Object, required: true },
});

// Without a nickname the name already is the Discord username.
const showUsername = computed(() => props.user.discordUsername && props.user.discordUsername !== props.user.name);
</script>
