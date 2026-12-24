<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Runtime-editable site settings, read through a single cached array.
 *
 * Every defaulted key lives in DEFAULTS below, which is the actual contract:
 * a key missing from the table falls back to its default rather than null,
 * so a fresh install works with an empty table and adding a setting needs no
 * data migration. get() on an unknown key returns null and is a programming
 * error, not a supported state.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected $casts = ['value' => 'json'];

    private const CACHE_KEY = 'settings.all';

    /**
     * Editable keys and their fallbacks. Anything not listed here is not a
     * setting — the admin form validates against exactly this list, so a
     * stray key can't be written through the UI.
     */
    public const DEFAULTS = [
        'registration_open' => true,
        'default_board_size' => 'SIZE_7X7',
        'default_dice_roll_limit' => 1,
        // OSRS characters per account, main included.
        'max_osrs_characters' => 5,
        // How long the create-event form pre-fills a new event to run for.
        // A default, not a rule: the dates stay editable on the form, this
        // only decides what they start at. Clans settle into a rhythm — a
        // week, a fortnight, a month — and this is where that gets said once
        // instead of being corrected on every event.
        //
        // A short form — `10d`, `2w`, `1m` — parsed by Support\EventDuration.
        // A bare number still reads as days, so a row left over from when
        // this was an integer keeps working. The unit is kept rather than
        // converted because a month has to mean a calendar month.
        'default_event_duration' => '2w',
        'announcement' => null,
        'announcement_type' => 'info',
        // Whether the announcement is shown to somebody who has NOT passed
        // the pre-launch door.
        //
        // Off by default, and that default is the safe one: an announcement
        // is normally written for the people already using the site ("summer
        // bingo starts Friday, sign up in #events"), and the lock screen is
        // the one page a stranger can reach — so a banner that always showed
        // was the one thing leaking past a door built to leak nothing.
        //
        // On, it is the opposite kind of message and the reason this exists:
        // a launch date, a "we are looking for beta testers" line, a link to
        // the Discord. Without it the door can say nothing at all, which
        // makes announcing the site to strangers pointless — they arrive at
        // a password box with no reason to come back.
        'announcement_public' => false,
        // Whether a host may wire an event up to a Discord channel at all.
        //
        // Off by default and deliberately so: it makes the app POST to a URL
        // somebody typed in, into a room full of people who did not ask this
        // app for anything. That is worth switching on knowingly, after
        // somebody has watched it post to a real server — see the backlog.
        // With it off the field is not offered and nothing is ever sent,
        // whatever is stored on an event.
        'discord_webhooks_enabled' => false,
        // Every "support" button on the site points straight here. A default
        // rather than a nullable: an empty value would render buttons that go
        // nowhere, and the profile is not something that changes often enough
        // to be worth that failure mode.
        'kofi_url' => 'https://ko-fi.com/pondake',
        // The Discord invite, for every "come and ask us" link on the site —
        // the beta page's own, and whatever the landing and lock screens
        // grow. A setting rather than a constant BECAUSE it is an invite
        // URL: anyone holding one can walk into the server, so it belongs in
        // the database of the environment that uses it and never in this
        // repository. Null renders no button at all, which is the honest
        // state on a fresh install rather than a link to nowhere.
        'discord_invite_url' => null,
        // An invite made on the support channel, so it lands people there.
        // Falls back to discord_invite_url when blank.
        'discord_support_url' => null,
        // A shared password in front of the whole site for the pre-launch
        // stretch — see EnsureSiteUnlocked. The password is stored hashed
        // under site_lock_password and is never read back into a form; the
        // admin page can set a new one or leave it alone.
        'site_lock_enabled' => false,
        'site_lock_password' => null,
        // The stricter door: while this is on, ONLY an admin session gets
        // through — not an existing player, not the shared password. Separate
        // from site_lock_enabled on purpose (see EnsureSiteUnlocked): the
        // pre-launch door above is meant to keep the app unannounced from
        // strangers while the people already let in keep playing; this one is
        // for the rarer case of actually taking the app away from everyone
        // but the person working on it.
        'admin_lockdown_enabled' => false,
        // off: nothing about the plugin is reachable. testing and live both
        // offer the settings tab; testing labels it as a test.
        'runelite_plugin_mode' => 'testing',
        // Who fills tiles from the board itself instead of the edit dialogs.
        'quick_fill_mode' => 'everyone',
        // Who can create Battleship events. Existing ones stay open to everyone.
        'battleship_mode' => 'everyone',
    ];

    public const PLUGIN_MODES = ['off', 'testing', 'live'];

    public const BETA_MODES = ['off', 'admins', 'everyone'];

    /** Banner styles. Keys are stored; the UI maps them to colour and icon. */
    public const ANNOUNCEMENT_TYPES = ['info', 'success', 'warning', 'error'];

    /**
     * All settings, defaults merged under whatever the table overrides.
     *
     * Named cached(), NOT all() — Eloquent already defines a static all()
     * that returns a Collection of models. Overriding it with something
     * returning a plain key/value array would silently break every caller
     * expecting the framework's behaviour.
     */
    public static function cached(): array
    {
        // DEFAULTS is merged on READ, not baked into the cached value.
        //
        // It used to be inside the closure, which meant the cache held a
        // snapshot of whichever keys existed when it was written — so adding
        // a new setting made every read of it an "Undefined array key" until
        // somebody happened to clear the cache. That is a deploy-time 500
        // waiting for the next setting anyone adds, and it duly happened the
        // first time one was (site_lock_password). Only the table's own rows
        // are cached now, which is the part that costs a query.
        $stored = Cache::rememberForever(
            self::CACHE_KEY,
            fn () => static::query()->pluck('value', 'key')->all(),
        );

        $merged = [...self::DEFAULTS, ...$stored];

        // A row written by hand holds "1" where the default is a bool.
        // Truthy in PHP, so every server-side check keeps working, but not
        // `true` — and the admin toggle bound to it renders off while the
        // setting is on.
        foreach (self::DEFAULTS as $key => $default) {
            if (is_bool($default)) {
                $merged[$key] = (bool) $merged[$key];
            }
        }

        return $merged;
    }

    /**
     * One row per setting for the admin search box. Derived from DEFAULTS,
     * so a new setting is searchable as soon as it exists — its label is
     * `admin.setting_<key>`, the same key the form field renders.
     * SettingsSearchTest fails on a setting without one.
     *
     * @return list<array{key: string, label: string, description: ?string}>
     */
    public static function searchIndex(): array
    {
        return array_map(function (string $key) {
            $description = __("admin.setting_{$key}_desc");

            return [
                'key' => $key,
                'label' => __("admin.setting_{$key}"),
                'description' => $description === "admin.setting_{$key}_desc" ? null : $description,
            ];
        }, array_keys(self::DEFAULTS));
    }

    public static function get(string $key): mixed
    {
        return self::cached()[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /** @param array<string, mixed> $values */
    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            static::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }
}
