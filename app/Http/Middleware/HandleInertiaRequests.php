<?php

namespace App\Http\Middleware;

use App\Models\Event;
use App\Models\PluginToken;
use App\Models\Setting;
use App\Models\User;
use App\Services\BossIconService;
use App\Services\NotificationInbox;
use App\Services\OsrsIdentityService;
use App\Support\DisplayPreference;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Shared globally so every page can gate UI without its own fetch —
     * replaces the old frontend's useAuthStore() + usePermissions()
     * (stale/frontend/app/stores/auth.ts,
     * stale/frontend/app/composables/usePermissions.ts). isAdmin/canCreateBoards
     * mirror usePermissions.ts's own computed flags exactly, just resolved
     * server-side instead of over a GraphQL round-trip after mount.
     */
    public function share(Request $request): array
    {
        $user = $request->user()?->load('roles:id,name');
        $roles = $user?->roles->pluck('name') ?? collect();

        return [
            ...parent::share($request),
            // Ziggy's route() helper needs this explicitly shared as an
            // Inertia prop for SSR — the @routes Blade directive
            // (resources/views/app.blade.php) only writes a <script> tag
            // for the BROWSER's window.Ziggy global. The Node SSR process
            // never sees that script; without this share, calling route()
            // from any SSR-rendered page throws "Cannot read properties of
            // undefined (reading 'login')" deep inside ziggy-js, since
            // ssr.js passes `page.props.ziggy` into the ZiggyVue plugin.
            // Confirmed by curling /osrs-snakes-and-ladders: its "Start a
            // board" button's :href="route('login')" call crashed the
            // entire page's SSR render, not just that one element.
            'ziggy' => fn () => (new Ziggy)->toArray(),
            'flash' => [
                'boardSave' => fn () => $request->session()->get('board-save'),
                'boardSaveError' => fn () => $request->session()->get('board-save-error'),
                // Raw roll value for DiceRoller.vue to pick a die face —
                // kept separate from boardSave's already-formatted sentence
                // rather than parsing a number back out of display text.
                'lastRoll' => fn () => $request->session()->get('last-roll'),
                // Where the roll actually took the player: the tile the dice
                // reached, and the tile a snake or ladder then sent them to.
                // The board animates that move, and the arithmetic behind it
                // belongs to the one place that already does it — deriving it
                // a second time in the browser is how the piece ends up
                // somewhere the score does not agree with.
                'lastMove' => fn () => $request->session()->get('last-move'),
                // One-off payload from one action to one page, exactly like
                // lastRoll above: the admin diagnostics sweep returns command
                // output rather than a sentence, and a toast is the wrong
                // shape for twenty lines of it.
                'sweepOutput' => fn () => $request->session()->get('sweepOutput'),
                // The plain plugin code, present only on the response to
                // creating one. The settings page has its own prop for it; this
                // is for the first-run tour, which stays on whatever page it
                // opened over and so has no page prop to receive it.
                'pluginCode' => fn () => $request->session()->get('plugin-code'),
            ],
            // Shared globally because two of these are needed off any page:
            // the announcement renders in AppRoot's layout, and the board
            // defaults seed the create-board form wherever it's opened from
            // (the boards index, the admin list, the onboarding modal).
            // Setting::cached() is a single cache read, not a query.
            'site' => fn () => [
                // Shared rather than fetched per page: the footer needs it
                // everywhere, including logged-out pages with no controller
                // of their own, and this way footer and page content cannot
                // drift to different URLs.
                'kofiUrl' => Setting::get('kofi_url'),
                // Dev-only conveniences, such as "Fill randomly".
                'isLocal' => app()->environment('local'),
                // Shared rather than passed per page: the create-event modal
                // opens from the events index, the admin list and onboarding.
                'eventTypes' => collect(Event::EVENT_TYPES)
                    ->reject(fn ($meta, $key) => $key === 'BATTLESHIP' && ! $request->user()?->hasBattleship())
                    ->map(fn ($meta, $key) => ['value' => $key, ...$meta])
                    ->values()
                    ->all(),
                'battleshipGuide' => User::seesBattleshipGuide($request->user()),
                // Keyed by metric kind so the create form can offer the right
                // list once a type is picked, without a round trip.
                'metricsByKind' => [
                    'skill' => Event::SKILL_METRICS,
                    'boss' => Event::BOSS_METRICS,
                ],
                // Withheld while the pre-launch lock is on and this visitor
                // has not passed it. An announcement is written for the
                // people already using the site ("summer bingo starts
                // Friday, sign up in #events") and the lock screen is the
                // one page a stranger can reach — so the banner was the one
                // thing leaking past a door built to leak nothing.
                //
                // Withheld rather than hidden client-side: a prop that
                // reaches the browser has already been disclosed, whatever
                // the template does with it afterwards.
                // Whether the pre-launch door is shut for THIS visitor. The
                // lock screen already drops the site chrome; the login page
                // has to as well, or "let me in" hands a stranger the full
                // nav bar and a banner one click later.
                'locked' => fn () => EnsureSiteUnlocked::isShutFor($request),
                // Distinct from `locked`: the header/lock screen need to know
                // WHICH door this is so the copy doesn't offer a shared
                // password that full lockdown will refuse anyway.
                'fullLockdown' => fn () => (bool) Setting::get('admin_lockdown_enabled'),
                // Two ways to qualify: this visitor is past the door, or the
                // announcement has been marked public on purpose (added
                // 2026-08-30 for the beta — see Setting::DEFAULTS). Still
                // WITHHELD rather than hidden client-side in every other
                // case: a prop that reaches the browser has already been
                // disclosed, whatever the template does with it afterwards.
                'announcement' => fn () => ! EnsureSiteUnlocked::isShutFor($request) || Setting::get('announcement_public')
                    ? Setting::get('announcement')
                    : null,
                'announcementType' => Setting::get('announcement_type'),
                'defaultBoardSize' => Setting::get('default_board_size'),
                'defaultDiceRollLimit' => Setting::get('default_dice_roll_limit'),
                'defaultEventDuration' => Setting::get('default_event_duration'),
                // Whether the event settings form offers a Discord webhook
                // field at all. Shared for the same reason the board defaults
                // are: that form opens from three different places.
                'discordWebhooksEnabled' => (bool) Setting::get('discord_webhooks_enabled'),
                // The Discord invite, shared site-wide because the places
                // that want it are the public ones — the beta page, and the
                // lock screen and landing page as they grow a link. Not
                // withheld behind the door the way the announcement is: an
                // invite is meant to be handed to strangers, which is the
                // opposite of a secret.
                'discordInviteUrl' => Setting::get('discord_invite_url'),
                'discordSupportUrl' => Setting::get('discord_support_url') ?: Setting::get('discord_invite_url'),
                'runelitePluginMode' => Setting::get('runelite_plugin_mode'),
                'maxOsrsCharacters' => OsrsIdentityService::maxCharacters(),
                // Only the ones an admin overrode, keyed by metric. The
                // committed pet sprites are already known client-side
                // (Support/bossIcons.js, generated alongside the files), so
                // sending all 71 would be telling the browser something it
                // can work out. Normally empty.
                'bossIconOverrides' => fn () => app(BossIconService::class)->overrides(),
                // Whether this server could send a push at all. Shared
                // site-wide because AppRoot decides on every page whether to
                // offer the "turn notifications on" bar, and a bar whose
                // button leads to a server with no keys is an advert for a
                // feature that cannot work. Config, not a setting: it comes
                // from the environment, so it is free to read.
                'pushConfigured' => filled(config('webpush.vapid.public_key'))
                    && filled(config('webpush.vapid.private_key')),
            ],
            // Top-level rather than under auth.user so the bell can refresh
            // it with a partial reload of just this key.
            'notifications' => fn () => $user ? [
                'unseen' => app(NotificationInbox::class)->unseenCount($user),
            ] : null,
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'discordUsername' => $user->discord_username,
                    'nickname' => $user->nickname,
                    'avatarUrl' => $user->avatar_url,
                    'isAdmin' => $user->isAdmin(),
                    // Resolved, never raw: a stored list written before a
                    // setting existed must not read as that setting being off.
                    'display' => DisplayPreference::resolve($user->display_preferences),
                    'canCreateBoards' => $user->hasPermission('canCreateBoards'),
                    'canCreateTiles' => $user->hasPermission('canCreateTiles'),
                    // Raw role list — needed for AppHeader.vue's nav (isEditor/
                    // isTeamManager gating, matching the old AppHeader.vue) and
                    // Profile.vue's badges. Not collapsed into more isX flags
                    // here since the roles a nav might care about can grow
                    // without a matching HandleInertiaRequests change every time.
                    'roles' => $roles,
                    // Drives OnboardingModal.vue's auto-open in AppRoot —
                    // shared globally because the modal lives in the layout,
                    // not on any one page that could pass it as a prop.
                    'needsOnboarding' => $user->onboarding_completed_at === null,
                    'osrsUsername' => $user->osrs_username,
                    // Every character, main first — the claim dialogs ask
                    // which one did it, and the tour prefills its list.
                    'osrsCharacters' => $user->osrsAccounts()->pluck('username')->all(),
                    // Drives the recurring "we can't find this account"
                    // notice, which lives in the layout for the same reason
                    // the onboarding modal does — it has to follow the user
                    // rather than belong to one page. Null covers both never
                    // checked and checked-and-missing; neither is confirmed,
                    // and the app treats them identically.
                    'osrsVerified' => $user->osrs_verified_at !== null,
                    // A different question from osrsVerified, and the one
                    // that decides whether a claim can skip the queue: has a
                    // RuneLite client ever reported this account playing that
                    // name. See the osrs_proven_at migration.
                    'osrsProven' => $user->hasProvenOsrsName(),
                    // The two conditions of the ReviewsClaims rule collapsed
                    // into the one answer the client needs: will a claim made
                    // right now go to a host because the name is unproven.
                    // Collapsed here so no page has to know the plugin mode
                    // to work it out, and so the notice can never disagree
                    // with the status the server actually stamps.
                    'needsOsrsProof' => ! $user->hasProvenOsrsName() && Setting::get('runelite_plugin_mode') === 'live',
                    // Boolean, not the address itself: the modal only needs
                    // to know whether account recovery is possible, and the
                    // email is already exposed where it's actually shown
                    // (Settings\AccountController).
                    'hasEmail' => $user->email !== null,
                    // Only asked while the tour can be showing: a query per
                    // request for a fact nothing else reads.
                    'hasPluginCode' => $user->onboarding_completed_at === null
                        && Setting::get('runelite_plugin_mode') !== 'off'
                        && PluginToken::where('user_id', $user->id)->exists(),
                    // Read on every page by AppRoot, before the silent
                    // opt-in runs. Push is unusual in needing a shared prop
                    // at all: the browser's own state says permission is
                    // granted and a subscription exists, which is
                    // indistinguishable from "wants notifications" unless
                    // the server's explicit off switch travels with it.
                    // Without this, turning notifications off would undo
                    // itself on the next page load.
                    'pushOptedOut' => $user->push_opted_out_at !== null,
                ] : null,
            ],
        ];
    }
}
