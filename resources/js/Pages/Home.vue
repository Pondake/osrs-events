<template>
    <seo-head :options="seo" />

    <u-main>
        <section class="overflow-x-clip">
            <u-container class="grid gap-10 py-12 sm:py-16 lg:grid-cols-12 lg:items-center lg:gap-12 lg:py-24">
                <div class="lg:col-span-5">
                    <h1 class="text-4xl font-bold text-highlighted sm:text-5xl lg:text-6xl text-balance">{{ heroTitle }}</h1>
                    <p class="mt-5 max-w-md text-lg text-muted text-pretty">{{ heroDescription }}</p>

                    <!-- While the site is locked, a button that lands on a
                         password box reads as broken; a sentence reads as not yet. -->
                    <u-alert
                        v-if="locked"
                        color="neutral"
                        variant="subtle"
                        icon="i-lucide-lock"
                        class="mt-8 max-w-md"
                        :description="$t('lock.app_not_open')"
                    />

                    <div class="mt-8 flex flex-wrap gap-3 max-sm:*:grow max-sm:*:justify-center">
                        <template v-if="!locked">
                            <u-button v-if="isAuthenticated" href="/events" trailing-icon="i-lucide-arrow-right" size="xl" color="primary" :label="$t('home.cta_boards')" />
                            <u-button v-else href="/login" size="xl" icon="i-lucide-plus" color="primary" :label="$t('landing.cta_create')" />
                        </template>

                        <!-- `external` is load-bearing: without it the link
                             becomes an Inertia XHR, and /discord answers 302
                             to another origin, which the browser refuses. -->
                        <u-button
                            v-if="discordInviteUrl"
                            href="/discord"
                            external
                            size="xl"
                            icon="i-simple-icons-discord"
                            color="neutral"
                            variant="outline"
                            :label="$t('home.cta_discord')"
                        />
                    </div>
                    <p v-if="!locked && !isAuthenticated" class="mt-3 text-sm text-dimmed">{{ $t('home.signin_hint') }}</p>
                </div>

                <div class="relative isolate max-sm:-mx-4 lg:col-span-7">
                    <pixel-fire class="absolute -inset-x-7 -top-28 bottom-0 -z-10 h-[calc(100%+7rem)] w-[calc(100%+3.5rem)]" />
                    <plugin-demo-video
                        :sources="['/videos/intro-92dcfd64.webm', '/videos/intro-cd51c2f0.mp4']"
                        poster="/videos/intro-poster-b7b5804c.webp"
                        poster-small="/videos/intro-poster-960-6fd9a557.webp"
                        label="home.intro_label"
                        caption=""
                    />
                </div>
            </u-container>
        </section>

        <u-container><section-divider /></u-container>

        <section>
            <u-container class="grid gap-10 py-16 sm:py-20 lg:grid-cols-12 lg:gap-12">
                <div class="lg:col-span-4 lg:self-center">
                    <h2 class="text-3xl text-highlighted sm:text-4xl text-balance">{{ $t('home.formats_title') }}</h2>
                    <u-link to="/osrs-event-ideas" class="mt-6 inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline">
                        {{ $t('home.formats_compare') }}
                        <u-icon name="i-lucide-arrow-right" class="size-4" />
                    </u-link>
                </div>

                <ul class="grid gap-4 sm:grid-cols-2 lg:col-span-8">
                    <li v-for="format in formats" :key="format.key" :class="{ 'sm:col-span-2': format.wide }">
                        <u-link
                            :to="format.to"
                            class="group flex h-full flex-col rounded-xl bg-default/70 p-5 ring ring-default backdrop-blur-md transition hover:bg-elevated/80 hover:ring-primary/50"
                            :class="{ 'sm:grid sm:grid-cols-[9rem_minmax(0,1fr)] sm:content-center sm:gap-x-8': format.wide }"
                        >
                            <div class="mb-5 flex min-h-28 items-center sm:h-36 justify-center" :class="{ 'sm:row-span-3 sm:mb-0': format.wide }" aria-hidden="true">
                                <bingo-preview v-if="format.key === 'bingo'" :size="5" :completed="[0, 6, 12, 18, 24, 2, 9, 15]" class="w-28 sm:w-36" />
                                <board-preview v-else-if="format.key === 'snakes'" size="SIZE_7X7" :current-position="17" :completed-positions="[...Array(17).keys()]" class="w-36" />
                                <battle-sea v-else-if="format.key === 'battleship'" v-bind="BATTLE_EXAMPLE" class="w-36!" />
                                <div v-else class="w-full max-w-60 space-y-2">
                                    <div v-for="(bar, i) in format.bars" :key="i" class="flex items-center gap-2 text-xs tabular-nums text-dimmed">
                                        <span class="w-3 text-right">{{ i + 1 }}</span>
                                        <span class="h-3 rounded-full" :class="i === 0 ? 'bg-primary' : 'bg-accented'" :style="{ width: `${bar.width}%` }" />
                                        <span class="whitespace-nowrap" :class="i === 0 && 'font-semibold text-highlighted'">{{ bar.label }}</span>
                                    </div>
                                </div>
                            </div>
                            <h3 class="flex items-center gap-2 text-lg text-highlighted" :class="{ 'sm:self-end': format.wide }">
                                <u-icon :name="format.icon" class="size-5 shrink-0 text-primary" />
                                {{ format.title }}
                                <beta-badge v-if="format.beta" />
                            </h3>
                            <p class="mt-2 grow text-sm text-muted">{{ format.description }}</p>
                            <span class="mt-4 inline-flex items-center gap-1 text-sm font-medium text-primary">
                                {{ $t('home.format_guide') }}
                                <u-icon name="i-lucide-arrow-right" class="size-4 transition group-hover:translate-x-0.5" />
                            </span>
                        </u-link>
                    </li>
                </ul>
            </u-container>

        </section>

        <u-container v-if="pluginAvailable"><section-divider /></u-container>

        <section v-if="pluginAvailable" class="overflow-x-clip">
            <u-container class="grid gap-8 py-16 sm:py-20 lg:grid-cols-12 lg:items-center lg:gap-12">
                <div class="lg:order-last lg:col-span-5">
                    <h2 class="text-3xl text-highlighted sm:text-4xl text-balance">{{ $t('home.plugin_demo_title') }}</h2>
                    <p class="mt-4 max-w-md text-muted text-pretty">{{ $t('home.plugin_demo_subtitle') }}</p>
                </div>
                <div class="relative isolate max-sm:-mx-4 lg:col-span-7">
                    <plugin-demo-video corners caption-class="max-sm:px-4 sm:text-sm" poster-small="/videos/plugin-demo-poster-960-af428597.webp" />
                </div>
            </u-container>
        </section>

        <u-container v-if="blocks.length"><section-divider /></u-container>

        <!-- Whatever an admin adds in /admin/content/home. -->
        <section v-if="blocks.length">
            <u-container class="max-w-4xl py-16">
                <page-renderer :blocks="blocks" />
            </u-container>
        </section>

        <u-container><section-divider /></u-container>

        <section>
            <u-container class="py-16 sm:py-20">
                <h2 class="text-3xl text-highlighted sm:text-4xl">{{ $t('home.guides_title') }}</h2>

                <div class="mt-8 grid gap-8 lg:grid-cols-12 lg:gap-12">
                    <u-link
                        :to="featuredGuide.to"
                        class="group relative flex flex-col rounded-none bg-elevated/50 p-6 ring ring-default transition hover:ring-primary/50 lg:col-span-5"
                    >
                        <span class="osrs-corners" aria-hidden="true" />
                        <div class="grid max-w-sm grid-cols-8 gap-1.5 sm:gap-2" aria-hidden="true">
                            <span v-for="icon in FORMAT_ICONS" :key="icon" class="grid aspect-square place-items-center rounded-md bg-default ring ring-default">
                                <u-icon :name="icon" class="size-5 text-primary" />
                            </span>
                        </div>
                        <h3 class="mt-6 text-2xl text-highlighted">{{ featuredGuide.label }}</h3>
                        <p class="mt-2 grow text-muted">{{ featuredGuide.description }}</p>
                        <span class="mt-6 inline-flex items-center gap-1 font-medium text-primary">
                            {{ $t('home.guide_read') }}
                            <u-icon name="i-lucide-arrow-right" class="size-4 transition group-hover:translate-x-0.5" />
                        </span>
                    </u-link>

                    <ul class="grid content-start gap-x-8 sm:grid-cols-2 lg:col-span-7">
                        <li v-for="guide in otherGuides" :key="guide.to" class="border-b border-default">
                            <u-link :to="guide.to" class="group flex min-h-11 items-start gap-3 py-4">
                                <u-icon :name="guide.icon" class="mt-0.5 size-5 shrink-0 text-dimmed group-hover:text-primary" />
                                <span class="grow">
                                    <span class="block font-semibold text-highlighted group-hover:text-primary">{{ guide.label }}</span>
                                    <span class="mt-0.5 block text-sm text-muted">{{ guide.description }}</span>
                                </span>
                            </u-link>
                        </li>
                    </ul>
                </div>
            </u-container>
        </section>

        <u-container v-if="!locked && running.length"><section-divider /></u-container>

        <section v-if="!locked && running.length">
            <u-container class="grid gap-8 pt-16 pb-20 sm:pt-20 sm:pb-28 lg:grid-cols-12 lg:gap-12">
                <div class="space-y-3 lg:col-span-4 lg:self-center">
                    <h2 class="text-3xl text-highlighted osrs-font sm:text-4xl">{{ $t('home.running_title') }}</h2>
                    <u-link href="/events" class="inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline">
                        {{ $t('home.running_all') }}
                        <u-icon name="i-lucide-arrow-right" class="size-4" />
                    </u-link>
                    <!-- Beside a full list the button sits here; under a short one it goes below the list. -->
                    <div v-if="runningFull" class="pt-3 max-lg:hidden">
                        <u-button v-if="createHref" :href="createHref" size="xl" icon="i-lucide-plus" color="primary" :label="$t('home.running_create')" class="max-sm:w-full max-sm:justify-center" />
                    </div>
                </div>

                <div class="lg:col-span-8">
                    <div class="relative bg-elevated/50 ring ring-default">
                        <span class="osrs-corners" aria-hidden="true" />
                        <ul class="divide-y divide-default">
                            <li v-for="event in running" :key="event.id">
                                <u-link :href="`/events/${event.id}`" class="flex items-center gap-4 px-5 py-4 transition hover:bg-elevated">
                                    <u-icon :name="eventTypeMeta(event.type)?.icon ?? 'i-lucide-calendar'" class="size-5 shrink-0 text-primary" />
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-semibold text-highlighted">{{ event.title }}</span>
                                        <span class="block text-sm text-muted">
                                            {{ eventTypeMeta(event.type)?.label }}<template v-if="event.participants"> · {{ transChoice('home.running_players', event.participants, { count: event.participants }) }}</template>
                                        </span>
                                    </span>
                                    <span v-if="event.end_date" class="shrink-0 text-sm text-muted max-sm:hidden">
                                        {{ $t('home.running_ends') }} <event-time :at="event.end_date" relative />
                                    </span>
                                </u-link>
                            </li>
                        </ul>
                    </div>
                    <div class="mt-8" :class="{ 'lg:hidden': runningFull }">
                        <u-button v-if="createHref" :href="createHref" size="xl" icon="i-lucide-plus" color="primary" :label="$t('home.running_create')" class="max-sm:w-full max-sm:justify-center" />
                    </div>
                </div>
            </u-container>
        </section>

        <section v-if="isAdmin">
            <u-container class="flex flex-wrap items-center gap-3 py-8">
                <span class="mr-2 text-sm font-semibold text-muted">{{ $t('home.admin_title') }}</span>
                <u-button
                    v-for="link in adminLinks"
                    :key="link.to"
                    :to="link.to"
                    :icon="link.icon"
                    :label="link.label"
                    color="neutral"
                    variant="outline"
                />
            </u-container>
        </section>
    </u-main>
</template>

<script setup>
import { computed } from 'vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import SeoHead from '@/Components/SeoHead.vue';
import PageRenderer from '@/Components/Cms/PageRenderer.vue';
import PluginDemoVideo from '@/Components/PluginDemoVideo.vue';
import PixelFire from '@/Components/PixelFire.vue';
import BingoPreview from '@/Components/BingoPreview.vue';
import BoardPreview from '@/Components/BoardPreview.vue';
import EventTime from '@/Components/EventTime.vue';
import SectionDivider from '@/Components/SectionDivider.vue';
import BetaBadge from '@/Components/BetaBadge.vue';
import { eventTypeMeta } from '@/Support/eventTypes';
import { useAuth } from '@/Composables/useAuth';
import { useSiteLock } from '@/Composables/useSiteLock';
import { useCurrentPage } from '@/Support/pageState';
import { useGuides } from '@/Composables/useGuides';
import BattleSea from '@/Components/Battleship/BattleSea.vue';
import { BATTLE_EXAMPLE } from '@/Support/battleship';

const props = defineProps({
    page: { type: Object, default: null },
    running: { type: Array, default: () => [] },
});

const { isAuthenticated, isAdmin, canCreateBoards } = useAuth();

const runningFull = computed(() => props.running.length >= 4);
const createHref = computed(() => {
    if (!isAuthenticated.value) return '/login';

    return canCreateBoards.value ? '/events?create=1' : null;
});
const { locked } = useSiteLock();
const page = useCurrentPage();

const discordInviteUrl = computed(() => page.value.props?.site?.discordInviteUrl ?? null);
const pluginAvailable = computed(() => (page.value.props?.site?.runelitePluginMode ?? 'off') !== 'off');

// The hero copy and the block region come from the CMS `home` row when set;
// the rest of the page is behaviour the block vocabulary cannot express.
const heroTitle = computed(() => props.page?.title || trans('home.title'));
const heroDescription = computed(() => props.page?.subtitle
    || trans(locked.value ? 'home.description_locked' : 'home.description'));
const blocks = computed(() => props.page?.blocks ?? []);

const seo = {
    title: trans('seo.home_title'),
    description: trans('seo.home_desc'),
};

const { guideLinks, battleshipOpen } = useGuides();

const formats = [
    { key: 'bingo', to: '/osrs-bingo', icon: 'i-lucide-grid-3x3', title: trans('home.feature_bingo_title'), description: trans('home.feature_bingo_desc') },
    { key: 'snakes', to: '/osrs-snakes-and-ladders', icon: 'i-lucide-dice-6', title: trans('home.feature_snakes_title'), description: trans('home.feature_snakes_desc') },
    { key: 'skill_race', to: '/osrs-skill-race', icon: 'i-lucide-trophy', title: trans('home.feature_race_title'), description: trans('home.feature_race_desc'), bars: [{ width: 60, label: '+1.4M xp' }, { width: 48, label: '+1.1M xp' }, { width: 33, label: '+760K xp' }, { width: 19, label: '+430K xp' }] },
    { key: 'drop_race', to: '/osrs-drop-race', icon: 'i-lucide-swords', title: trans('home.feature_drop_title'), description: trans('home.feature_drop_desc'), bars: [{ width: 60, label: '312 kc' }, { width: 50, label: '258 kc' }, { width: 46, label: '241 kc' }, { width: 17, label: '87 kc' }] },
    ...(battleshipOpen.value ? [{ key: 'battleship', wide: true, beta: true, to: '/osrs-battleship', icon: 'i-lucide-ship', title: trans('home.feature_battleship_title'), description: trans('home.feature_battleship_desc') }] : []),
];

const guides = guideLinks.value.map((link) => ({
    key: link.key,
    to: link.to,
    icon: link.icon,
    label: trans(`home.guide_link_${link.key}`),
    description: trans(`home.guide_${link.key}_desc`),
}));
const featuredGuide = guides.find((guide) => guide.key === 'event_ideas');
const otherGuides = guides.filter((guide) => guide !== featuredGuide);

// The eight formats the event ideas guide compares, in its order.
const FORMAT_ICONS = [
    'i-lucide-dice-6', 'i-lucide-grid-3x3', 'i-lucide-swords', 'i-lucide-trophy',
    'i-lucide-timer', 'i-lucide-scroll-text', 'i-lucide-ship', 'i-lucide-book-open',
];

const adminLinks = [
    { label: trans('nav.admin_boards'), to: '/admin/events', icon: 'i-lucide-settings' },
    { label: trans('home.admin_manage_tasks'), to: '/admin/tasks', icon: 'i-lucide-list-checks' },
];
</script>
