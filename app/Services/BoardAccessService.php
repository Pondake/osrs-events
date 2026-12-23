<?php

namespace App\Services;

use App\Models\BoardAccess;
use App\Models\BoardInvite;
use App\Models\Event;
use App\Models\User;
use App\Models\UserGuild;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ported from the old NestJS AccessService + InvitesService — this is the
 * enforcement layer that was missing from the prototype: BoardAccessMode
 * (OPEN/GUILD/INVITE) tables existed from the first migration pass but
 * nothing checked them, so any logged-in user could view any board
 * regardless of its access_mode. See docs/backlog.md.
 */
class BoardAccessService
{
    /** Event authors always pass regardless of access mode. */
    public function isAuthor(User $user, Event $event): bool
    {
        return $event->authors()->where('user_id', $user->id)->exists();
    }

    /**
     * Who may look at an event whatever its access mode says: its authors,
     * and admins.
     *
     * The admin half was missing, and the mismatch it created is worse than
     * it sounds: User::canEditEvent() lets an admin edit ANY event, while
     * hasAccess() did not let them open one — so an admin could change an
     * event they were not allowed to look at, and the only route to its
     * settings (the button on its own page) was behind a gate that turned
     * them away.
     *
     * Caught on a GUILD event whose required server was never set. That
     * combination was legal until the form started requiring one, and it
     * locks the event away from everybody at once — including the person who
     * has to go in and fix it.
     */
    public function canBypass(User $user, Event $event): bool
    {
        return $user->isAdmin() || $this->isAuthor($user, $event);
    }

    /** Who may still read and restore a deleted event. A 404 for everybody else. */
    public function canSeeDeleted(?User $user, Event $event): bool
    {
        return $user !== null && ($user->isAdmin() || $user->isEventOwner($event));
    }

    /**
     * Whether this person is only looking because they are a site admin.
     *
     * `canBypass()` above lets an admin read every private event, which is
     * the right power for moderating and the wrong thing to exercise
     * silently: a clan's invite-only event is somewhere they were not
     * invited. The /teams page already says this out loud — "you can see
     * these because you are an admin, so you can moderate, not because you
     * are part of them" — and this is what lets an event page say the same.
     *
     * False for an author, for an open event, and for an admin who joined
     * properly: in all three cases they are here like anybody else.
     */
    public function isAdminOnlyView(?User $user, Event $event): bool
    {
        if ($user === null || ! $user->isAdmin() || $event->access_mode === 'OPEN' || $event->trashed()) {
            return false;
        }

        if ($this->isAuthor($user, $event)) {
            return false;
        }

        return ! BoardAccess::where(['event_id' => $event->id, 'user_id' => $user->id])->exists();
    }

    /**
     * Whether the user may join the board without yet having a BoardAccess
     * record. Returns a reason string when denied, for display in the UI.
     */
    public function canJoin(User $user, Event $event): array
    {
        if ($this->isAuthor($user, $event) || $this->isOnEventTeam($user, $event)) {
            return ['allowed' => true];
        }

        return match ($event->access_mode) {
            'OPEN' => ['allowed' => true],
            'GUILD' => $this->canJoinGuild($user, $event),
            'INVITE' => ['allowed' => false, 'reason' => trans('events.access_needs_invite')],
            default => ['allowed' => false, 'reason' => trans('events.access_denied')],
        };
    }

    private function canJoinGuild(User $user, Event $event): array
    {
        if (! $event->required_guild_id) {
            return ['allowed' => true];
        }

        $isMember = UserGuild::where(['user_id' => $user->id, 'guild_id' => $event->required_guild_id])->exists();

        return $isMember
            ? ['allowed' => true]
            : ['allowed' => false, 'reason' => trans('events.access_needs_guild')];
    }

    /**
     * Whether this person may READ the event page.
     *
     * Deliberately not the same question as hasAccess() below, which is about
     * taking part. `access_mode` decides who may JOIN — it was never meant to
     * decide who may look, and treating the two as one thing produced a real
     * contradiction: `/events` lists public events to signed-out visitors,
     * complete with clickable cards, and every one of those clicks landed on
     * a login redirect because `events.show` sat behind `auth`. A list you
     * can browse and cannot open is worse than no list.
     *
     * `is_listed` is the switch that already means "strangers may see this"
     * — it is what puts the event in the public index in the first place — so
     * it is what opens the page too. An unlisted event stays exactly as
     * private as it is today: nothing about it is public, so nothing about it
     * becomes readable by a passer-by.
     *
     * A listed INVITE event is therefore readable but not joinable, which is
     * the point: the host chose to advertise it, and "you need an invite" is
     * something a visitor can only be told on a page they are allowed to
     * open.
     */
    public function canView(?User $user, Event $event): bool
    {
        if ($event->is_listed) {
            return true;
        }

        return $user !== null && $this->hasAccess($user, $event);
    }

    /**
     * Whether this reader is looking at an invite-only event they are not in
     * yet — i.e. whether the page should offer them a way to hand in a code.
     *
     * Exists because a listed INVITE event no longer renders the AccessGate
     * (see canView): the page opens, so the code field has to live on the
     * page. A signed-out reader gets the same answer — they need an account
     * before a code can be used, which is a thing the page can say.
     */
    public function needsInvite(?User $user, Event $event): bool
    {
        if ($event->access_mode !== 'INVITE' || $event->trashed()) {
            return false;
        }

        return $user === null || ! $this->hasAccess($user, $event) || $this->isAdminOnlyView($user, $event);
    }

    /**
     * Whether this reader may see WHO is playing, as opposed to how far
     * along they are.
     *
     * Three questions, not two, decided 2026-08-31. Reading the event
     * (canView) and taking part in it (hasAccess) were already separate; this
     * is the middle one, and it exists because a listed event can be
     * invite-only. Such a host advertised that the event exists — they did
     * not publish their clan's roster.
     *
     * So: progress is public on any listed event, because a board with no
     * pieces on it is not the event anyone came to look at. Identities are
     * public only on an OPEN event, where anybody could have joined anyway,
     * or to somebody who is actually in this one.
     */
    public function canSeeParticipants(?User $user, Event $event): bool
    {
        if ($event->access_mode === 'OPEN') {
            return true;
        }

        return $user !== null && $this->hasAccess($user, $event);
    }

    /**
     * Whether the user already has confirmed access — true if a BoardAccess
     * record exists, they're a board author, or the board is OPEN (OPEN
     * boards never need a BoardAccess row; access is implicit).
     *
     * This is the TAKING PART question. See canView() for reading and
     * canSeeParticipants() for the middle case.
     */
    public function hasAccess(User $user, Event $event): bool
    {
        if ($event->access_mode === 'OPEN' || $this->canBypass($user, $event)) {
            return true;
        }

        return BoardAccess::where(['event_id' => $event->id, 'user_id' => $user->id])->exists()
            || $this->isOnEventTeam($user, $event);
    }

    /**
     * A team is entered by its owner or a host, so its members never redeem
     * an invite themselves and have no BoardAccess row of their own.
     */
    private function isOnEventTeam(User $user, Event $event): bool
    {
        return $event->mode === 'TEAM' && $event->eventTeams()
            ->whereHas('team.members', fn ($q) => $q->where('user_id', $user->id))
            ->exists();
    }

    /**
     * Grant access. For INVITE mode, $tokenOrCode is required and consumed
     * via useInvite() (which increments BoardInvite.use_count in the same
     * transaction — the old backend's own note on why this needs to be
     * transactional, ported here rather than left as a TODO).
     */
    public function joinEvent(User $user, Event $event, ?string $tokenOrCode = null): BoardAccess
    {
        $existing = BoardAccess::where(['event_id' => $event->id, 'user_id' => $user->id])->first();
        if ($existing) {
            return $existing;
        }

        if ($event->access_mode === 'INVITE' && $tokenOrCode) {
            return $this->useInvite($event, $tokenOrCode, $user);
        }

        // Not canBypass(): an admin may read a private event, not join it uninvited.
        $check = $this->canJoin($user, $event);
        if (! $check['allowed']) {
            throw ValidationException::withMessages(['access' => $check['reason']]);
        }

        // Note for metric events: access is not participation. Entering a
        // skill race is its own explicit action (SkillRaceController::enter),
        // because an OPEN event stores no access row at all — see hasAccess()
        // above — so a leaderboard derived from these would always be empty.
        return BoardAccess::create([
            'id' => (string) str()->uuid(),
            'event_id' => $event->id,
            'user_id' => $user->id,
            'access_mode' => $event->access_mode,
        ]);
    }

    public function useInvite(Event $event, string $tokenOrCode, User $user): BoardAccess
    {
        $existing = BoardAccess::where(['event_id' => $event->id, 'user_id' => $user->id])->first();
        if ($existing) {
            return $existing;
        }

        $normalised = strtoupper(trim($tokenOrCode));

        $invite = BoardInvite::where('event_id', $event->id)
            ->where(fn ($q) => $q->where('token', $tokenOrCode)->orWhere('short_code', $normalised))
            ->first();

        if (! $invite) {
            throw ValidationException::withMessages(['access' => trans('events.invite_not_found')]);
        }
        if ($invite->expires_at && $invite->expires_at->isPast()) {
            throw ValidationException::withMessages(['access' => trans('events.invite_expired')]);
        }
        if ($invite->max_uses !== null && $invite->use_count >= $invite->max_uses) {
            throw ValidationException::withMessages(['access' => trans('events.invite_used_up')]);
        }

        return DB::transaction(function () use ($event, $invite, $user) {
            $access = BoardAccess::create([
                'id' => (string) str()->uuid(),
                'event_id' => $event->id,
                'user_id' => $user->id,
                'invite_id' => $invite->id,
                'access_mode' => 'INVITE',
            ]);

            $invite->increment('use_count');

            return $access;
        });
    }

    public function generateUniqueShortCode(Event $event): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = collect(range(1, 6))->map(fn () => $chars[random_int(0, strlen($chars) - 1)])->implode('');

            if (! BoardInvite::where(['event_id' => $event->id, 'short_code' => $code])->exists()) {
                return $code;
            }
        }

        throw new \RuntimeException('Failed to generate unique short code after 10 attempts');
    }
}
