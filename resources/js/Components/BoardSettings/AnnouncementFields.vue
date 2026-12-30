<template>
    <div class="space-y-5 py-2">
        <!-- Said out loud rather than by disappearing. The field used to be
             hidden entirely while the site switch was off, so a host who went
             looking for it found nothing and had no way to learn why —
             reported 2026-09-12 after a whole bingo was played with a working
             webhook and one message to show for it. -->
        <u-alert
            v-if="!discordWebhooksEnabled"
            color="neutral"
            variant="subtle"
            icon="i-lucide-power-off"
            :description="$t('announcements.disabled_site_wide')"
        />

        <template v-else>
            <u-form-field
                :label="$t('announcements.webhook_label')"
                :description="$t('announcements.webhook_desc')"
                :error="form.errors.discord_webhook_url"
            >
                <u-input
                    v-model="form.discord_webhook_url"
                    type="url"
                    icon="i-lucide-webhook"
                    placeholder="https://discord.com/api/webhooks/…"
                    class="w-full"
                />
            </u-form-field>

            <u-separator />

            <!-- The list is the server's, per event type: a skill race is not
                 offered "somebody finished", because nothing in a race ever
                 will. An unticked box for something that cannot happen
                 teaches a host that the whole list is decorative. -->
            <u-form-field :label="$t('announcements.triggers_label')" :description="triggersDescription">
                <u-checkbox-group :model-value="chosen" :items="triggerItems" :ui="{ root: 'mt-1', fieldset: 'gap-y-3' }" @update:model-value="setChosen">
                    <template #label="{ item }">
                        <span class="flex items-center gap-2">
                            <u-icon :name="item.triggerIcon" class="size-4 text-muted shrink-0" />
                            {{ item.label }}
                        </span>
                    </template>
                </u-checkbox-group>
            </u-form-field>

            <!-- Nothing ticked is a valid answer and a strange one, so it
                 says so rather than looking like the form failed to load. -->
            <u-alert
                v-if="chosen.length === 0 && form.discord_webhook_url"
                color="warning"
                variant="subtle"
                icon="i-lucide-bell-off"
                :description="$t('announcements.nothing_selected')"
            />
        </template>
    </div>
</template>

<script setup>
/**
 * The Announcements tab: where the channel goes, and what reaches it.
 *
 * Its own tab rather than a row under Access, which is about who may open the
 * event — a different question from who hears about it, and the reason the
 * webhook field went unfound for a fortnight.
 */
import { computed } from 'vue';
import { trans } from 'laravel-vue-i18n';

const props = defineProps({
    form: { type: Object, required: true },
    // Null for a non-editor; this tab is not rendered for them at all.
    settings: { type: Object, default: null },
    discordWebhooksEnabled: { type: Boolean, default: false },
});

const available = computed(() => props.settings?.available ?? []);

// The form owns the selection once the tab has been opened; `settings.chosen`
// is only the starting point the server resolved (null -> catalogue defaults).
const chosen = computed(() => props.form.discord_announcements ?? props.settings?.chosen ?? []);

const triggersDescription = computed(() => trans('announcements.triggers_desc', { count: available.value.length }));

const triggerItems = computed(() => available.value.map(({ key, icon }) => ({
    value: key,
    label: trans(`announcements.trigger_${key}`),
    description: trans(`announcements.trigger_${key}_desc`),
    triggerIcon: icon,
})));

// In the catalogue's order, so ticking the same boxes always stores the same value.
function setChosen(keys) {
    props.form.discord_announcements = available.value.map((trigger) => trigger.key).filter((key) => keys.includes(key));
}
</script>
