<template>
    <div class="space-y-4 py-2">
        <u-form-field :label="$t('admin.board_title')" :error="form.errors.title" required>
            <u-input v-model="form.title" class="w-full" :placeholder="$t('admin.board_title_placeholder')" :ui="isEdit ? {} : { trailing: 'pe-1' }">
                <template v-if="!isEdit" #trailing>
                    <u-tooltip :text="$t('events.title_random')">
                        <u-button
                            color="neutral"
                            variant="ghost"
                            size="sm"
                            icon="i-lucide-dices"
                            :aria-label="$t('events.title_random')"
                            @click="form.title = randomTitle(form.type, form.title)"
                        />
                    </u-tooltip>
                </template>
            </u-input>
        </u-form-field>

        <u-form-field :label="$t('admin.board_description')" :description="$t('admin.board_description_desc')">
            <u-textarea v-model="form.description" class="w-full" :rows="3" />
        </u-form-field>

        <!-- Both date errors show under the one range control: the server
             still validates start_date and end_date separately. -->
        <u-form-field
            :label="$t('admin.event_window')"
            :description="$t(form.type === 'BATTLESHIP' ? 'battleship.window_desc' : 'admin.event_window_desc')"
            :error="form.errors.start_date || form.errors.end_date"
            required
        >
            <event-date-range
                :start="form.start_date"
                :end="form.end_date"
                :has-error="!!(form.errors.start_date || form.errors.end_date)"
                @update:start="form.start_date = $event"
                @update:end="form.end_date = $event"
            />
        </u-form-field>
    </div>
</template>

<script setup>
import EventDateRange from '@/Components/EventDateRange.vue';
import { randomTitle } from '@/Support/titleIdeas';

defineProps({
    form: { type: Object, required: true },
    isEdit: { type: Boolean, default: false },
});
</script>
