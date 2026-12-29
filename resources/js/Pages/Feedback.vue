<template>
    <seo-head :options="seo" />

    <u-main>
        <u-page>
            <u-container class="max-w-xl py-12 sm:py-16">
                <u-card>
                    <template #header>
                        <h1 class="text-2xl font-bold text-highlighted">{{ $t('feedback.title') }}</h1>
                        <p class="text-muted text-sm mt-1">{{ $t('feedback.subtitle') }}</p>
                    </template>

                    <div v-if="sent" role="status" class="space-y-4">
                        <u-alert color="success" variant="subtle" icon="i-lucide-circle-check" :title="$t('feedback.sent_title')" :description="$t('feedback.sent_body')" />
                        <u-button color="neutral" variant="outline" class="min-h-11" :label="$t('feedback.send_another')" @click="sent = false" />
                    </div>

                    <form v-else class="relative space-y-5" @submit.prevent="submit">
                        <u-form-field :label="$t('feedback.kind_label')" :error="form.errors.kind">
                            <u-radio-group
                                v-model="form.kind"
                                orientation="horizontal"
                                :items="kinds.map((kind) => ({ value: kind, label: $t(`feedback.kind_${kind}`) }))"
                                :ui="{ fieldset: 'gap-x-6', item: 'max-sm:min-h-11 items-center', base: 'relative max-sm:before:absolute max-sm:before:-inset-3.5' }"
                            />
                        </u-form-field>

                        <u-form-field :label="$t('feedback.message_label')" :error="form.errors.message" required>
                            <u-textarea v-model="form.message" :rows="6" :maxlength="maxLength" :placeholder="$t('feedback.message_placeholder')" class="w-full" />
                        </u-form-field>

                        <!-- Honeypot, see FeedbackController. Off screen rather than
                             display:none, which bots know to skip. -->
                        <div class="absolute -left-[9999px]" aria-hidden="true">
                            <label for="feedback-website">{{ $t('feedback.honeypot_label') }}</label>
                            <input id="feedback-website" v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off">
                        </div>

                        <p class="text-sm text-muted">{{ isAuthenticated ? $t('feedback.signed_in_note') : $t('feedback.signed_out_note') }}</p>

                        <u-button type="submit" color="primary" block class="min-h-11" :loading="form.processing" :label="$t('feedback.submit')" />
                    </form>
                </u-card>
            </u-container>
        </u-page>
    </u-main>
</template>

<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import { useAuth } from '@/Composables/useAuth';

const props = defineProps({
    kinds: { type: Array, required: true },
    maxLength: { type: Number, required: true },
});

const { isAuthenticated } = useAuth();

const sent = ref(false);
const form = useForm({ kind: props.kinds[0], message: '', website: '' });

function submit() {
    form.post('/feedback', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            sent.value = true;
        },
        onError: (errors) => console.error(errors),
    });
}

const seo = {
    title: trans('feedback.title'),
    description: trans('seo.feedback_desc'),
};
</script>
