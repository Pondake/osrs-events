<template>
    <Head :title="$t('event_emails.title')">
        <meta name="robots" content="noindex">
    </Head>

    <u-main>
        <u-page>
            <u-container class="max-w-md py-20">
                <u-card>
                    <template #header>
                        <h1 class="text-2xl font-bold text-highlighted">{{ subscribed ? $t('event_emails.title') : $t('event_emails.stopped_title') }}</h1>
                    </template>

                    <p class="text-sm text-muted">{{ subscribed ? $t('event_emails.body') : $t('event_emails.stopped_body') }}</p>

                    <u-button
                        v-if="subscribed"
                        class="mt-4 min-h-11"
                        block
                        :loading="stopping"
                        :label="$t('event_emails.stop')"
                        @click="stop"
                    />
                </u-card>
            </u-container>
        </u-page>
    </u-main>
</template>

<script setup>
import { ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';

defineProps({
    subscribed: { type: Boolean, required: true },
});

const page = usePage();
const stopping = ref(false);

function stop() {
    // The page's own signed URL is what authorises this.
    router.post(page.url, {}, {
        onError: (errors) => console.error(errors),
        onFinish: () => { stopping.value = false; },
        onStart: () => { stopping.value = true; },
    });
}
</script>
