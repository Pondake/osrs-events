<template>
    <u-form-field :label="$t('tile_editor.obtain')" :description="$t(`tile_editor.obtain_${obtain}_desc`)">
        <u-field-group class="w-full">
            <u-button
                v-for="option in ['any', 'drop', 'gather']"
                :key="option"
                type="button"
                size="sm"
                class="flex-1 justify-center max-sm:min-h-11"
                :color="obtain === option ? 'primary' : 'neutral'"
                :variant="obtain === option ? 'subtle' : 'outline'"
                :aria-pressed="obtain === option"
                :label="$t(`tile_editor.obtain_${option}`)"
                @click="obtain = option"
            />
        </u-field-group>
    </u-form-field>
</template>

<script setup>
const obtain = defineModel({ type: String, default: 'any' });
</script>
