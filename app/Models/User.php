<?php

namespace App\Models;

use App\Support\NotificationCategory;
use App\Support\RuneliteName;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['discord_id', 'discord_username', 'nickname', 'osrs_username', 'osrs_verified_at', 'osrs_proven_at', 'osrs_proven_via', 'avatar_url', 'email', 'password', 'onboarding_completed_at', 'notification_preferences', 'display_preferences', 'push_opted_out_at', 'event_emails', 'email_bounced_at'])]
#[Hidden(['remember_token', 'password'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    // HasRoles brings roles()/permissions() relations, hasRole(), and
    // registers everything with Laravel's Gate — so `$user->can('key')` works
    // alongside the explicit checks below.
    use HasFactory, HasRoles, HasUuids, Notifiable;

    /** TrackLastSeen writes at most once a minute, so this has to be comfortably wider. */
    public const ONLINE_MINUTES = 5;

    /**
     * Laravel's auto-hashing cast — any ->create()/->update() with a raw
     * 'password' value hashes it before it touches the database, and
     * Auth::attempt()'s Hash::check() comparison stays correct either way.
     * Removes any chance of accidentally persisting a plaintext password.
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'onboarding_completed_at' => 'datetime',
            'osrs_verified_at' => 'datetime',
            'osrs_proven_at' => 'datetime',
            'notification_preferences' => 'array',
            'display_preferences' => 'array',
            'push_opted_out_at' => 'datetime',
            'event_emails' => 'boolean',
            'email_bounced_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * Display name shown throughout the app. Falls all the way through to
     * email because an email/password account has no discord_username at
     * all — the declared `string` return would have been a TypeError on any
     * account where both were null, which became reachable the moment
     * non-Discord signup shipped.
     */
    public function displayName(): string
    {
        return $this->nickname ?? $this->discord_username ?? $this->email ?? '';
    }

    /**
     * What somebody types to confirm closing their account.
     *
     * The OSRS name where there is one — it is the thing every playing account
     * has and a passer-by at an unlocked laptop does not. An account that never
     * got that far still has to be able to leave, so it falls back to whatever
     * does identify it; see RequireOsrsUsername for the gate that made this
     * necessary.
     */
    public function deletionPhrase(): string
    {
        return $this->osrs_username ?: $this->displayName();
    }

    /**
     * What every account gets on the day it is created: the PLAYER role and
     * the right to make events of its own.
     *
     * The permission goes on the account, not on the PLAYER role, on purpose:
     * a role grant would also reach every account that already exists, and
     * whether those should be able to host is a separate decision. Both ways
     * of signing up call this, so they cannot drift apart.
     */
    public function grantStarterAccess(): void
    {
        $this->assignRole(Role::firstOrCreate(
            ['name' => 'PLAYER'],
            ['description' => 'Standaard spelerrol'],
        ));

        $this->givePermissionTo(Permission::findOrCreate('canCreateBoards', 'web'));
    }

    /**
     * Has a RuneLite client ever reported this account playing the name it
     * claims? See the osrs_proven_at migration for what that proves and what
     * it does not — it is not the same question as osrs_verified_at.
     */
    public function hasProvenOsrsName(): bool
    {
        return $this->osrs_proven_at !== null;
    }

    /**
     * The main lives in two places — these columns and osrs_accounts row 0 —
     * and this is the one place that keeps them equal. Everything that sets
     * the main writes the columns; the row follows.
     */
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            $fields = ['osrs_username', 'osrs_verified_at', 'osrs_proven_at', 'osrs_proven_via'];

            if (! $user->wasRecentlyCreated && ! $user->wasChanged($fields)) {
                return;
            }

            $main = OsrsAccount::where('user_id', $user->id)->where('position', 0)->first();

            if (blank($user->osrs_username)) {
                $main?->delete();

                return;
            }

            ($main ?? new OsrsAccount(['user_id' => $user->id, 'position' => 0]))
                ->fill([
                    'username' => $user->osrs_username,
                    'osrs_verified_at' => $user->osrs_verified_at,
                    'osrs_proven_at' => $user->osrs_proven_at,
                    'osrs_proven_via' => $user->osrs_proven_via,
                ])
                ->save();
        });
    }

    /** Every character, main first. See OsrsAccount. */
    public function osrsAccounts(): HasMany
    {
        return $this->hasMany(OsrsAccount::class)->orderBy('position');
    }

    /**
     * The characters that may play in this event: all of them, or only the
     * main when the host has switched alts off.
     *
     * @return Collection<int, OsrsAccount>
     */
    public function charactersFor(Event $event): Collection
    {
        $characters = $this->osrsAccounts()->get();

        return $event->allow_alts ? $characters : $characters->take(1);
    }

    /**
     * The allowed character in this event whose name matches, compared the
     * way the game does — or the main when no name is given.
     */
    public function characterFor(Event $event, ?string $rsn = null): ?OsrsAccount
    {
        $characters = $this->charactersFor($event);

        return blank($rsn)
            ? $characters->first()
            : $characters->first(fn (OsrsAccount $account) => RuneliteName::sameRsn($account->username, $rsn));
    }

    /** Proof for one character; the main when no name is given. */
    public function hasProvenCharacter(?string $rsn): bool
    {
        if (blank($rsn)) {
            return $this->hasProvenOsrsName();
        }

        return $this->osrsAccounts()->get()
            ->first(fn (OsrsAccount $account) => RuneliteName::sameRsn($account->username, $rsn))
            ?->osrs_proven_at !== null;
    }

    public function playerBoards(): HasMany
    {
        return $this->hasMany(PlayerBoard::class);
    }

    public function boardAuthors(): HasMany
    {
        return $this->hasMany(BoardAuthor::class);
    }

    public function teamMembers(): HasMany
    {
        return $this->hasMany(TeamMember::class);
    }

    public function userGuilds(): HasMany
    {
        return $this->hasMany(UserGuild::class);
    }

    public function boardAccesses(): HasMany
    {
        return $this->hasMany(BoardAccess::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * Does this person want to be told about this kind of thing?
     *
     * Three gates, cheapest first, and each means something different: the
     * explicit off switch, then the stored per-category answer, then the
     * category's own default for somebody who has never expressed one. The
     * defaults live in the catalogue rather than here so that adding a
     * category needs no backfill — see NotificationCategory.
     */
    public function wantsNotification(string $category): bool
    {
        return $this->push_opted_out_at === null && $this->wantsCategory($category);
    }

    /**
     * The category switch alone, without the device-level opt-out: the bell
     * on the site follows these switches whether or not push is on.
     */
    public function wantsCategory(string $category): bool
    {
        $stored = $this->notification_preferences[$category] ?? null;

        return $stored === null
            ? NotificationCategory::defaultFor($category)
            : (bool) $stored;
    }

    /**
     * Every known category with the value actually in force, defaults filled
     * in — what the settings page renders switches from.
     *
     * @return array<string, bool>
     */
    public function notificationPreferences(): array
    {
        return collect(NotificationCategory::keys())
            ->mapWithKeys(fn (string $key) => [
                $key => $this->notification_preferences[$key] ?? NotificationCategory::defaultFor($key),
            ])
            ->all();
    }

    /** Mail about events they joined. Separate from push, and never about the password reset. */
    public function wantsEventEmails(): bool
    {
        return $this->event_emails !== false;
    }

    public function getsEventEmails(): bool
    {
        return filled($this->email) && $this->email_bounced_at === null && $this->wantsEventEmails();
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(self::ONLINE_MINUTES));
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('ADMIN');
    }

    /** Whether this account fills tiles from the board itself on events it may edit. */
    public function hasQuickFill(): bool
    {
        return $this->isInBeta('quick_fill_mode');
    }

    /** Whether this account may create Battleship events. */
    public function hasBattleship(): bool
    {
        return $this->isInBeta('battleship_mode');
    }

    /** Whether a visitor, signed in or not, gets the Battleship guide and the links to it. */
    public static function seesBattleshipGuide(?self $user): bool
    {
        return $user?->hasBattleship() ?? Setting::get('battleship_mode') === 'everyone';
    }

    private function isInBeta(string $setting): bool
    {
        return match (Setting::get($setting)) {
            'everyone' => true,
            'admins' => $this->isAdmin(),
            default => false,
        };
    }

    /**
     * A chosen die, for working on the board's movement locally. Never on
     * another environment, where it would be cheating, and never for a
     * non-admin even locally.
     */
    public function canForceRoll(): bool
    {
        return app()->environment('local') && $this->isAdmin();
    }

    /**
     * Mirrors the old usePermissions.ts: ADMIN bypasses every granular check.
     *
     * Kept as a named method rather than letting call sites use spatie's
     * `hasPermissionTo()` directly, for two reasons. The admin bypass is a
     * rule of this app, not of the package — spatie would answer "no" for an
     * admin who was never explicitly granted the key. And
     * `hasPermissionTo('nope')` *throws* PermissionDoesNotExist for a key with
     * no row, where every caller here wants a plain false; a permission that
     * has not been seeded is not an exception, it is simply not granted —
     * hence checkPermissionTo(), which is spatie's non-throwing variant.
     */
    public function hasPermission(string $key): bool
    {
        return $this->isAdmin() || $this->checkPermissionTo($key);
    }

    /**
     * Authorship, and nothing else — an admin is an ordinary user here.
     *
     * Admins may edit any event, but only from the admin section, on routes
     * of its own (see Admin\BoardController). On the public side of the app
     * an admin has exactly the rights their authorship gives them. The point
     * is that using the power is a deliberate act in a place built for it,
     * rather than an invisible extra permission attached to every page an
     * admin happens to open.
     *
     * Reading is a separate question and deliberately unchanged:
     * BoardAccessService::canBypass() still lets an admin OPEN any event,
     * because you cannot moderate what you cannot see.
     */
    public function canEditEvent(Event $event): bool
    {
        return ! $event->trashed() && $event->authors()->where('user_id', $this->id)->exists();
    }

    /**
     * Ported from InvitesService::assertOwnerOrAdmin() — the owner, not just
     * any co-author. Same rule as canEditEvent() on the admin question: an
     * admin gets this through the admin section or not at all.
     */
    public function isEventOwner(Event $event): bool
    {
        return $event->authors()->where(['user_id' => $this->id, 'is_owner' => true])->exists();
    }
}
