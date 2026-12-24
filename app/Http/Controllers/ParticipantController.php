<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\EventStanding;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\User;
use App\Services\BoardAccessService;
use App\Services\BoardLeaderboardService;
use App\Services\EventParticipationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who is taking part in an event — the teams, and the people.
 *
 * Its own page rather than another panel on the event: for a clan event this
 * is a list of forty names, and it is also where team management happens
 * (handing somebody the right to run a team is a thing you do while looking
 * at who is in it, not from a settings modal three clicks away).
 *
 * **Names follow BoardAccessService::canSeeParticipants()**, the same rule as
 * the event page and its leaderboard: public on an OPEN event, and otherwise
 * only for people in it and whoever runs it. Everyone else gets a count.
 */
class ParticipantController extends Controller
{
    public function index(Request $request, Event $event, BoardAccessService $access, BoardLeaderboardService $leaderboard): Response
    {
        // Readable signed out, like the event page: the ranking shown here
        // has been public on a listed event since 2026-08-31.
        $user = $request->user();

        abort_if($event->trashed() && ! $access->canSeeDeleted($user, $event), 404);
        abort_unless($access->canView($user, $event), 403);

        $canEdit = $user?->canEditEvent($event) ?? false;

        // Not BoardAccess: leaving keeps that row so a spent invite still lets you back in.
        $userIds = collect()
            ->merge(EventParticipant::where('event_id', $event->id)->pluck('user_id'))
            ->merge(EventStanding::where('event_id', $event->id)->pluck('user_id'))
            ->merge($event->board ? PlayerBoard::where('board_id', $event->board->id)->pluck('user_id') : collect())
            ->merge($event->authors->pluck('user_id'))
            ->filter()
            ->unique()
            ->values();

        // Admins keep seeing names, even though they no longer count as
        // editors here. Whether a page will SHOW you something is a reading
        // question, and reading is the half of the admin split that did not
        // change — BoardAccessService::canBypass() already lets an admin open
        // any event, so hiding the names on the way in would protect nothing
        // and stop a moderator answering "who is actually in this".
        $named = $canEdit
            || $user?->isAdmin()
            || $access->canSeeParticipants($user, $event)
            || ($user !== null && $this->isParticipant($user, $userIds, $event));

        return Inertia::render('Events/Participants', [
            'event' => $event->only(['id', 'title', 'type', 'mode', 'access_mode', 'start_date', 'end_date', 'deleted_at', 'purge_at']),
            'canEdit' => $canEdit,
            // Whether this viewer may see names at all. The page shows counts
            // either way, so it is never a blank wall.
            'named' => $named,
            'teams' => $this->teams($event, $user, $named),
            'participants' => $named ? $this->participants($event, $userIds, $canEdit) : [],
            'participantCount' => $userIds->count(),
            // The Snakes & Ladders ranking, or null for a type without one —
            // bingo and races keep their standings on the event page. Names
            // in it follow `named`, so the page has one rule, not two.
            'leaderboard' => $leaderboard->for($event, $named),
        ]);
    }

    public function destroy(Request $request, Event $event, User $user, EventParticipationService $participation): RedirectResponse
    {
        abort_unless($request->user()->canEditEvent($event), 403);

        try {
            $participation->remove($user, $event);
        } catch (ValidationException $e) {
            return back()->with('board-save-error', collect($e->errors())->flatten()->first());
        }

        return back()->with('board-save', trans('participants.removed', ['name' => $user->displayName()]));
    }

    public function assignTeam(Request $request, Event $event, User $user, EventParticipationService $participation): RedirectResponse
    {
        abort_unless($request->user()->canEditEvent($event), 403);

        $data = $request->validate(['team_id' => ['present', 'nullable', 'uuid']]);

        try {
            $participation->assignTeam($user, $event, $data['team_id']);
        } catch (ValidationException $e) {
            return back()->with('board-save-error', collect($e->errors())->flatten()->first());
        }

        return back()->with('board-save', trans('participants.assigned', ['name' => $user->displayName()]));
    }

    /**
     * Anyone already in the event sees who else is. Being able to see a
     * public event is not the same as taking part in it.
     */
    private function isParticipant(User $user, Collection $userIds, Event $event): bool
    {
        if ($userIds->contains($user->id)) {
            return true;
        }

        // A TEAM event counts membership of an assigned team, since on those
        // it is the team that plays and a member may never have a row of
        // their own.
        return $event->mode === 'TEAM' && $event->eventTeams()
            ->whereHas('team.members', fn ($q) => $q->where('user_id', $user->id))
            ->exists();
    }

    /** The teams assigned to this event, with their members. */
    private function teams(Event $event, ?User $user, bool $named): array
    {
        if ($event->mode !== 'TEAM') {
            return [];
        }

        return $event->eventTeams()
            ->with(['team.members.user:id,discord_username,nickname,avatar_url'])
            ->get()
            ->map(fn ($eventTeam) => $eventTeam->team)
            ->filter()
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'iconUrl' => $team->icon_url,
                'guildIconUrl' => $team->guild_icon_url,
                'guildName' => $team->guild_name,
                'memberCount' => $team->members->count(),
                'forEvent' => $team->event_id !== null,
                // Managing a team is decided per team, not per event — a host
                // does not automatically run somebody else's clan roster.
                'canManage' => $user !== null && $team->isManagedBy($user),
                'members' => $named ? $team->members->map(fn ($member) => [
                    'id' => $member->user?->id,
                    'name' => $member->user?->nickname ?: $member->user?->discord_username,
                    'avatarUrl' => $member->user?->avatar_url,
                    'role' => $member->role,
                ])->values()->all() : [],
            ])
            ->values()
            ->all();
    }

    /** @param  Collection<int, string>  $userIds */
    private function participants(Event $event, Collection $userIds, bool $canEdit): array
    {
        $joined = $canEdit ? EventParticipant::where('event_id', $event->id)->pluck('user_id')->all() : [];

        $authorIds = $event->authors->pluck('user_id')->all();

        return User::whereIn('id', $userIds)
            ->orderBy('discord_username')
            ->get(['id', 'discord_username', 'nickname', 'avatar_url', 'osrs_username'])
            ->map(fn (User $participant) => [
                'id' => $participant->id,
                'name' => $participant->nickname ?: $participant->discord_username,
                'osrsUsername' => $participant->osrs_username,
                'avatarUrl' => $participant->avatar_url,
                'canAssign' => $canEdit && in_array($participant->id, [...$joined, ...$authorIds], true),
                'isHost' => in_array($participant->id, $authorIds, true),
            ])
            ->values()
            ->all();
    }
}
