<template>
    <u-form-field :label="$t('tile_editor.gathered')" :description="$t(gathered ? 'tile_editor.gathered_yes_desc' : 'tile_editor.gathered_no_desc')">
        <u-field-group class="w-full">
            <u-button
                v-for="option in [false, true]"
                :key="String(option)"
                type="button"
                size="sm"
                class="flex-1 justify-center max-sm:min-h-11"
                :color="gathered === option ? 'primary' : 'neutral'"
                :variant="gathered === option ? 'subtle' : 'outline'"
                :aria-pressed="gathered === option"
                :label="$t(option ? 'tile_editor.gathered_yes' : 'tile_editor.gathered_no')"
                @click="gathered = option"
            />
        </u-field-group>
    </u-form-field>
</template>

<script setup>
const gathered = defineModel({ type: Boolean, default: false });
</script>
