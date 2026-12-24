<template>
    <Head :title="$t('settings.nav_admin_site')" />

    <admin-layout current="site" :title="$t('settings.nav_admin_site')" :description="$t('admin.site_subtitle')">

        <!-- Second-level nav, horizontal on every breakpoint: the settings
             shell already spends a 208px rail on md+, and a second rail
             inside it would leave the forms under ~440px. Plain buttons for
             the same reason SettingsLayout uses plain <a>s — u-tabs reaches
             the '#imports' specifier and would drag this whole page behind
             ClientOnly. Scrolls sideways on mobile with shrink-0 children,
             matching the shell's own overflow handling. -->
        <nav class="flex gap-1 overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0 pb-1 border-b border-default">
            <button
                v-for="section in sections"
                :key="section.key"
                type="button"
                class="flex min-h-11 items-center gap-2 px-3 py-2 rounded-t-md text-sm shrink-0 whitespace-nowrap border-b-2 -mb-px transition-colors sm:min-h-0"
                :class="active === section.key
                    ? 'border-primary text-highlighted font-medium'
                    : 'border-transparent text-muted hover:text-highlighted'"
                @click="select(section.key)"
            >
                <u-icon :name="section.icon" class="size-4 shrink-0" />
                {{ section.label }}
            </button>
        </nav>

        <!-- One form across every section, so switching sections never
             discards a pending edit and Save commits all of them at once.
             v-show rather than v-if to keep caret and scroll position in a
             section the user tabs away from and back to. -->
        <form class="space-y-8" @submit.prevent="submit">
            <u-card v-show="active === 'access'">
                <template #header>
                    <span class="font-semibold">{{ $t('admin.site_access_title') }}</span>
                </template>

                <setting-field name="registration_open" section="access" :error="form.errors.registration_open">
                    <!-- Disabled while the lock is on, not merely annotated.
                         A live switch under a note saying the note wins is a
                         control that does nothing, and the only way to find
                         that out was to flip it and try to register. It reads
                         its own state either way, so turning the lock off
                         hands it straight back. -->
                    <u-switch
                        v-model="form.registration_open"
                        :disabled="form.admin_lockdown_enabled"
                        :label="form.registration_open ? $t('admin.site_registration_on') : $t('admin.site_registration_off')"
                    />

                    <p v-if="form.admin_lockdown_enabled || (form.site_lock_enabled && form.registration_open)" class="text-xs text-warning mt-2 flex items-start gap-1.5">
                        <u-icon name="i-lucide-lock" class="size-3.5 shrink-0 mt-0.5" />
                        <span>{{ form.admin_lockdown_enabled ? $t('admin.site_registration_locked_note') : $t('admin.site_registration_door_note') }}</span>
                    </p>
                </setting-field>

                <u-separator class="my-6" />

                <!-- The pre-launch door. Not maintenance mode: the app keeps
                     running and answering, it just asks for a shared password
                     first — see EnsureSiteUnlocked for why the two are
                     different tools. -->
                <setting-field name="site_lock_enabled" section="access" :error="form.errors.site_lock_enabled">
                    <u-switch
                        v-model="form.site_lock_enabled"
                        :label="form.site_lock_enabled ? $t('admin.site_lock_on') : $t('admin.site_lock_off')"
                    />
                </setting-field>

                <setting-field
                    v-if="form.site_lock_enabled"
                    name="site_lock_password"
                    section="access"
                    class="mt-4 max-w-sm"
                    :description="settings.site_lock_has_password ? $t('admin.site_lock_password_keep') : null"
                    :error="form.errors.site_lock_password"
                >
                    <!-- Never pre-filled. The stored value is a hash and the
                         server does not send it back, so blank means "keep
                         the current one" rather than "clear it". -->
                    <password-input
                        v-model="form.site_lock_password"
                        autocomplete="new-password"
                        class="w-full"
                        :placeholder="settings.site_lock_has_password ? '••••••••' : ''"
                    />
                </setting-field>

                <u-alert
                    v-if="form.site_lock_enabled"
                    class="mt-4"
                    color="info"
                    variant="subtle"
                    icon="i-lucide-info"
                    :description="$t('admin.site_lock_note')"
                />

                <u-separator class="my-6" />

                <!-- The stricter, rarer switch. Deliberately different color
                     and icon from the pre-launch lock above — this refuses
                     everyone but an admin, including people already signed in
                     and the shared password itself, so it must not read as
                     "the same lock, one notch further". -->
                <setting-field name="admin_lockdown_enabled" section="access" :error="form.errors.admin_lockdown_enabled">
                    <u-switch
                        v-model="form.admin_lockdown_enabled"
                        color="error"
                        :label="form.admin_lockdown_enabled ? $t('admin.site_full_lockdown_on') : $t('admin.site_full_lockdown_off')"
                    />
                </setting-field>

                <u-alert
                    v-if="form.admin_lockdown_enabled"
                    class="mt-4"
                    color="error"
                    variant="subtle"
                    icon="i-lucide-shield-alert"
                    :description="$t('admin.site_full_lockdown_note')"
                />
            </u-card>

            <u-card v-show="active === 'boards'">
                <template #header>
                    <span class="font-semibold">{{ $t('admin.site_defaults_title') }}</span>
                </template>
                <p class="text-sm text-muted mb-4">{{ $t('admin.site_defaults_desc') }}</p>

                <div class="space-y-4 max-w-sm">
                    <setting-field name="default_board_size" section="boards" :error="form.errors.default_board_size">
                        <u-select v-model="form.default_board_size" :items="sizeOptions" class="w-full" />
                    </setting-field>

                    <!-- Pre-fills the create form's end date, counted from
                         the start date. A default, not a rule — the dates
                         stay editable on the event itself. -->
                    <setting-field name="default_event_duration" section="boards" :error="form.errors.default_event_duration">
                        <u-input
                            v-model="form.default_event_duration"
                            class="w-full sm:max-w-xs"
                            placeholder="2w"
                        />
                        <!-- Says back what was typed, in words. A field that
                             takes "1m" should show that it understood a
                             month, not wait for somebody to create an event
                             and count the days. -->
                        <p v-if="durationReads" class="text-xs text-muted mt-1">{{ durationReads }}</p>
                    </setting-field>

                    <setting-field name="default_dice_roll_limit" section="boards" :error="form.errors.default_dice_roll_limit">
                        <div class="flex items-center gap-3 flex-wrap">
                            <u-input
                                v-model.number="form.default_dice_roll_limit"
                                type="number"
                                min="1"
                                max="99"
                                :disabled="unlimitedRolls"
                                class="w-24"
                            />
                            <u-checkbox v-model="unlimitedRolls" :label="$t('admin.dice_roll_unlimited')" />
                        </div>
                    </setting-field>

                    <setting-field name="max_osrs_characters" section="boards" :error="form.errors.max_osrs_characters">
                        <u-input v-model.number="form.max_osrs_characters" type="number" min="1" max="20" class="w-24" />
                    </setting-field>

                    <setting-field name="battleship_mode" section="boards" :error="form.errors.battleship_mode">
                        <u-select v-model="form.battleship_mode" :items="battleshipModeOptions" class="w-full" />
                    </setting-field>
                    <setting-field name="quick_fill_mode" section="boards" :error="form.errors.quick_fill_mode">
                        <u-select v-model="form.quick_fill_mode" :items="quickFillModeOptions" class="w-full" />
                    </setting-field>
                </div>
            </u-card>

            <u-card v-show="active === 'plugin'">
                <template #header>
                    <span class="font-semibold">{{ $t('admin.site_plugin_title') }}</span>
                </template>

                <setting-field name="runelite_plugin_mode" section="plugin" :error="form.errors.runelite_plugin_mode" class="max-w-xs">
                    <u-select v-model="form.runelite_plugin_mode" :items="pluginModeOptions" class="w-full" />
                </setting-field>
            </u-card>

            <u-card v-show="active === 'support'">
                <template #header>
                    <span class="font-semibold">{{ $t('admin.site_support_title') }}</span>
                </template>

                <setting-field name="kofi_url" section="support" :error="form.errors.kofi_url" class="max-w-lg">
                    <u-input v-model="form.kofi_url" type="url" class="w-full" placeholder="https://ko-fi.com/yourname" />
                </setting-field>
            </u-card>

            <u-card v-show="active === 'discord'">
                <template #header>
                    <span class="font-semibold">{{ $t('admin.site_discord_title') }}</span>
                </template>

                <!-- Kept out of the repository on purpose — anyone holding an
                     invite URL can walk into the server, so it lives here and
                     nowhere a checkout would carry it. Blank is a valid
                     answer: the pages that use it render no button at all
                     rather than a link to nowhere. -->
                <setting-field name="discord_invite_url" section="discord" :error="form.errors.discord_invite_url" class="max-w-lg">
                    <u-input v-model="form.discord_invite_url" type="url" class="w-full" placeholder="https://discord.gg/..." />
                </setting-field>

                <setting-field name="discord_support_url" section="discord" :error="form.errors.discord_support_url" class="max-w-lg mt-6">
                    <u-input v-model="form.discord_support_url" type="url" class="w-full" placeholder="https://discord.gg/..." />
                </setting-field>

                <u-separator class="my-6" />

                <!-- Off until somebody has watched it post to a real Discord
                     server. It is the one feature here that makes the app
                     send something outward on a host's say-so, into a room
                     full of people who never asked this app for anything —
                     so it ships switched off and gets turned on knowingly.
                     While it is off the field is not offered on any event and
                     nothing is ever sent, whatever is already stored. -->
                <setting-field name="discord_webhooks_enabled" section="discord" :error="form.errors.discord_webhooks_enabled">
                    <u-switch
                        v-model="form.discord_webhooks_enabled"
                        :label="form.discord_webhooks_enabled ? $t('common.on') : $t('common.off')"
                    />
                </setting-field>
            </u-card>

            <u-card v-show="active === 'announcement'">
                <template #header>
                    <span class="font-semibold">{{ $t('admin.site_announcement_title') }}</span>
                </template>

                <setting-field name="announcement" section="announcement" :error="form.errors.announcement">
                    <u-textarea ref="announcementInput" v-model="form.announcement" :rows="2" :maxlength="280" class="w-full" :placeholder="$t('admin.site_announcement_placeholder')" />
                </setting-field>

                <div class="flex items-center justify-between gap-3 mt-1 flex-wrap">
                    <div class="flex items-center gap-2">
                        <u-button size="xs" variant="ghost" color="neutral" icon="i-lucide-link" :label="$t('admin.site_announcement_insert_link')" @click="insertLink" />
                        <span class="text-xs text-muted">{{ $t('admin.site_announcement_syntax') }}</span>
                    </div>
                    <p class="text-xs text-muted">{{ (form.announcement ?? '').length }} / 280</p>
                </div>

                <setting-field name="announcement_type" section="announcement" :error="form.errors.announcement_type" class="mt-4 max-w-xs">
                    <!-- The icon slots make the dropdown show what each type
                         looks like, rather than four indistinguishable words. -->
                    <u-select v-model="form.announcement_type" :items="typeOptions" class="w-full">
                        <template #leading>
                            <u-icon :name="selectedStyle.icon" class="size-4" :class="`text-${selectedStyle.color}`" />
                        </template>
                        <template #item-leading="{ item }">
                            <u-icon :name="item.icon" class="size-4" />
                        </template>
                    </u-select>
                </setting-field>

                <!-- Only does anything while the pre-launch door is shut, so
                     it says so rather than sitting there looking inert on an
                     open site. Off by default: an announcement is normally
                     written for people already using the site, and the lock
                     screen is the one page a stranger can reach. -->
                <setting-field name="announcement_public" section="announcement" :error="form.errors.announcement_public" class="mt-4">
                    <u-switch v-model="form.announcement_public" :label="$t('admin.site_announcement_public_label')" />
                </setting-field>

                <!-- Shows exactly what a visitor would see, since a banner
                     that's live site-wide is worth previewing before saving.
                     Styling comes from the same map the real banner uses and
                     the copy runs through the same parser, so the markdown
                     is rendered here rather than shown raw. -->
                <div v-if="form.announcement" class="mt-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-muted mb-2">{{ $t('admin.site_announcement_preview') }}</p>
                    <u-alert :color="selectedStyle.color" variant="subtle" :icon="selectedStyle.icon">
                        <template #description>
                            <rich-text :text="form.announcement" />
                        </template>
                    </u-alert>
                </div>
            </u-card>

            <div class="flex items-center gap-3">
                <u-button type="submit" color="primary" :loading="form.processing" :label="$t('common.save')" />
                <!-- Sections hide each other, so without this an edit made
                     two sections back is invisible at the moment of saving. -->
                <span v-if="form.isDirty" class="text-sm text-muted">{{ $t('admin.site_unsaved') }}</span>
            </div>
        </form>
    </admin-layout>
</template>

<script setup>
import { computed, nextTick, onMounted, provide, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import AdminLayout from '@/Components/AdminLayout.vue';
import RichText from '@/Components/RichText.vue';
import SettingField from '@/Components/SettingField.vue';
import { BOARD_SIZE_LABEL, BOARD_TILE_COUNT } from '@/Support/board';
import { announcementTypeOptions, styleFor } from '@/Support/announcement';
import { describeDuration } from '@/Support/duration';
import PasswordInput from '@/Components/PasswordInput.vue';

const props = defineProps({
    settings: { type: Object, required: true },
});

const form = useForm({
    registration_open: props.settings.registration_open,
    default_board_size: props.settings.default_board_size,
    default_dice_roll_limit: props.settings.default_dice_roll_limit,
    max_osrs_characters: props.settings.max_osrs_characters ?? 5,
    default_event_duration: props.settings.default_event_duration ?? '2w',
    kofi_url: props.settings.kofi_url ?? '',
    discord_invite_url: props.settings.discord_invite_url ?? '',
    discord_support_url: props.settings.discord_support_url ?? '',
    announcement: props.settings.announcement ?? '',
    announcement_type: props.settings.announcement_type ?? 'info',
    announcement_public: props.settings.announcement_public ?? false,
    discord_webhooks_enabled: props.settings.discord_webhooks_enabled ?? false,
    site_lock_enabled: props.settings.site_lock_enabled ?? false,
    admin_lockdown_enabled: props.settings.admin_lockdown_enabled ?? false,
    runelite_plugin_mode: props.settings.runelite_plugin_mode ?? 'off',
    quick_fill_mode: props.settings.quick_fill_mode ?? 'everyone',
    battleship_mode: props.settings.battleship_mode ?? 'everyone',
    // Always blank. The server sends null for this on purpose (the stored
    // value is a bcrypt hash) and reads a blank submission as "unchanged".
    site_lock_password: '',
});

// Reads the short form back in words, so "1m" visibly means a month rather
// than being taken on trust until somebody counts the days on a real event.
const durationReads = computed(() => describeDuration(form.default_event_duration));

const sections = computed(() => [
    { key: 'access', icon: 'i-lucide-door-open', label: trans('admin.site_section_access') },
    { key: 'boards', icon: 'i-lucide-layout-grid', label: trans('admin.site_section_boards') },
    { key: 'plugin', icon: 'i-lucide-puzzle', label: trans('admin.site_section_plugin') },
    { key: 'support', icon: 'i-lucide-coffee', label: trans('admin.site_section_support') },
    { key: 'discord', icon: 'i-simple-icons-discord', label: trans('admin.site_section_discord') },
    { key: 'announcement', icon: 'i-lucide-megaphone', label: trans('admin.site_section_announcement') },
]);

const battleshipModeOptions = ['off', 'admins', 'everyone'].map((value) => ({ value, label: trans(`admin.battleship_mode_${value}`) }));
const quickFillModeOptions = ['off', 'admins', 'everyone'].map((value) => ({ value, label: trans(`admin.quick_fill_mode_${value}`) }));
const pluginModeOptions = ['off', 'testing', 'live'].map((value) => ({ value, label: trans(`admin.plugin_mode_${value}`) }));

const active = ref('access');

// Every <setting-field> registers itself here, which is how a search hit
// (?setting=<key>) finds its section without a second list of fields.
//
// Pull, not push: the fields live inside AdminLayout's <client-only> slot, so
// they mount AFTER this page does. Reading the map once in onMounted found it
// empty every time — instead the wanted key is parked and each field checks
// against it as it arrives.
const settingFields = new Map();
const pendingSetting = ref(null);

function openPendingSetting() {
    const field = settingFields.get(pendingSetting.value);
    if (! field) {
        return;
    }

    // Deliberately NOT cleared here. AdminLayout's <client-only> renders its
    // fallback first, so every field mounts twice a few milliseconds apart —
    // consuming the request on the first mount left the real field, the one
    // that stays on screen, unhighlighted. Cleared in select() instead: the
    // moment the admin picks a section themselves, the search is over.
    active.value = field.section;
    window.history.replaceState(null, '', `#${field.section}`);
    nextTick(() => field.highlight());
}

provide('settingFields', {
    register(name, field) {
        settingFields.set(name, field);
        openPendingSetting();
    },
    unregister(name) {
        settingFields.delete(name);
    },
});

// Hash rather than a query param or per-section route: it makes a section
// linkable and reload-safe without a controller action per section. Read in
// onMounted because `location` doesn't exist during SSR.
onMounted(() => {
    const hash = window.location.hash.slice(1);
    if (sections.value.some((section) => section.key === hash)) {
        active.value = hash;
    }

    pendingSetting.value = new URLSearchParams(window.location.search).get('setting');
    openPendingSetting();
});

function select(key) {
    pendingSetting.value = null;
    active.value = key;
    // replaceState, not pushState: back should leave settings, not step
    // through every section the user happened to click.
    window.history.replaceState(null, '', `#${key}`);
}

const typeOptions = computed(() => announcementTypeOptions());
const selectedStyle = computed(() => styleFor(form.announcement_type));

const announcementInput = ref(null);

/**
 * Wraps the selection in link syntax and drops the caret where the URL
 * goes. A full WYSIWYG editor would be a lot of weight for 280 characters
 * of banner copy — this plus the live preview covers the same ground.
 */
function insertLink() {
    const el = announcementInput.value?.textareaRef;
    const value = form.announcement ?? '';
    const start = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    const label = value.slice(start, end) || trans('admin.site_announcement_link_label');

    // Caret lands at prefix.length — computed from the built string rather
    // than by counting syntax characters by hand.
    const prefix = `${value.slice(0, start)}[${label}](https://`;
    form.announcement = `${prefix})${value.slice(end)}`;

    nextTick(() => {
        el?.focus();
        el?.setSelectionRange(prefix.length, prefix.length);
    });
}

// null means unlimited (same convention as boards.dice_roll_limit), so the
// checkbox is a view over the value rather than a field of its own.
const unlimitedRolls = ref(props.settings.default_dice_roll_limit === null);

watch(unlimitedRolls, (unlimited) => {
    form.default_dice_roll_limit = unlimited ? null : 1;
});

const sizeOptions = computed(() =>
    ['SIZE_5X5', 'SIZE_7X7', 'SIZE_9X9'].map((size) => ({
        label: trans('admin.board_size_option', { size: BOARD_SIZE_LABEL[size], tiles: BOARD_TILE_COUNT[size] }),
        value: size,
    })),
);

function submit() {
    form.put('/admin/site', { preserveScroll: true });
}
</script>
