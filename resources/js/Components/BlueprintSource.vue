<template>
    <span class="flex items-center gap-1.5 text-xs text-muted min-w-0">
        <u-badge
            v-if="blueprint.source === 'global'"
            icon="i-lucide-badge-check"
            :label="$t('common.app_name')"
            :title="$t('blueprints.source_global')"
            color="primary"
            variant="subtle"
            size="sm"
        />
        <template v-else>
            <u-avatar :src="blueprint.authorAvatar ?? undefined" :alt="blueprint.author ?? ''" size="3xs" class="shrink-0" />
            <span class="truncate">{{ $t('blueprints.source_clan', { name: blueprint.author ?? $t('common.unknown') }) }}</span>
            <span v-if="blueprint.guildName" class="flex items-center gap-1 min-w-0">
                <u-icon name="i-simple-icons-discord" class="size-3 shrink-0" />
                <span class="truncate">{{ blueprint.guildName }}</span>
            </span>
        </template>
    </span>
</template>

<script setup>
defineProps({
    blueprint: { type: Object, required: true },
});
</script>
