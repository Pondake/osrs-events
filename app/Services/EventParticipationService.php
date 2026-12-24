<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BingoCompletion;
use App\Models\BoardAccess;
use App\Models\BoardTeam;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\PlayerBoard;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Joining and leaving an event — one action, every type.
 *
 * There used to be two half-answers. A race had "enter", which recorded a
 * standing; every other type had nothing, so taking part was inferred from
 * whatever you happened to write while playing, and a bingo player was not in
 * the event until they claimed a square. Asked for repeatedly, and fairly:
 * without this there is no honest list of what somebody is playing.
 *
 * The record is EventParticipant. What each type does on top of it stays
 * here, because it is the same decision in three shapes: a race baselines a
 * standing, a board hands out a player board, bingo needs nothing beyond the
 * row itself.
 *
 * Access is checked first and separately. Being allowed to look at an event
 * and choosing to play it are different questions, and the first one already
 * had an owner — BoardAccessService.
 */
class EventParticipationService
{
    public function __construct(
        private readonly BoardAccessService $access,
        private readonly PlayerBoardService $playerBoards,
        private readonly EventStandingsService $standings,
    ) {}

    public function has(?User $user, Event $event): bool
    {
        if ($user === null) {
            return false;
        }

        return EventParticipant::where(['event_id' => $event->id, 'user_id' => $user->id])->exists();
    }

    /**
     * @param  string|null  $tokenOrCode  an invite, for events that need one
     * @param  string|null  $teamId  one of the event's own teams to play in,
     *                               or a team of theirs to bring in
     *
     * @throws ValidationException when they may not join, when a team event
     *                             is not theirs to play, or when a race
     *                             cannot enter them
     */
    public function join(User $user, Event $event, ?string $tokenOrCode = null, ?string $teamId = null): void
    {
        // A paused event takes no new entries. Leaving one is still allowed
        // — being stuck in something that has stopped, with no way out until
        // a host comes back, is the worse half of the trade.
        if ($event->isPaused()) {
            throw ValidationException::withMessages(['participation' => trans('events.paused_notice')]);
        }

        if ($event->isEnded()) {
            throw ValidationException::withMessages(['participation' => trans('events.ended_notice')]);
        }

        // Throws when the event is not theirs to join. Idempotent for
        // somebody who already has access.
        $this->access->joinEvent($user, $event, $tokenOrCode);

        // A team event is played per team, so the team comes first. Only
        // when the host assigns players can somebody be in without one.
        if ($teamId !== null) {
            $this->enterTeam($user, $event, $teamId);
        }

        if ($event->players_pick_team && $this->needsTeam($user, $event)) {
            throw ValidationException::withMessages(['participation' => trans('events.team_required_notice')]);
        }

        // A race enters before the row is written, because entering can fail
        // — no RSN, or a name somebody else already races under — and being
        // listed as a participant of a race you are not competing in is a
        // worse state than not having joined at all.
        if ($event->needsMetric()) {
            $this->enterRace($user, $event);
        }

        EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $user->id]);

        // A board to play on, from the same place a roll would have created
        // one. Nothing for somebody still waiting for a team.
        $this->playerBoards->getOrCreate($event, $user);
    }

    /** Whether this user is on one of the teams taking part. */
    private function hasTeam(User $user, Event $event): bool
    {
        return $event->eventTeams()
            ->whereHas('team.members', fn ($q) => $q->where('user_id', $user->id))
            ->exists();
    }

    /** A team event with no team of theirs in it — nothing to play as. */
    public function needsTeam(User $user, Event $event): bool
    {
        return $event->mode === 'TEAM' && ! $this->hasTeam($user, $event);
    }

    /**
     * What the join dialog needs to know about the event's own teams.
     *
     * @return array{hostAssigns: bool, playersPick: bool, canChange: bool, current: ?string, choices: list<array<string, mixed>>}
     */
    public function teamEntry(?User $user, Event $event): array
    {
        $isTeamEvent = $event->mode === 'TEAM' && ! $event->trashed();
        $choices = $isTeamEvent && $user !== null && $event->players_pick_team;
        $named = $choices && $this->access->canSeeParticipants($user, $event);
        $current = $isTeamEvent && $user !== null ? $this->ownEventTeam($user, $event) : null;

        return [
            'hostAssigns' => $isTeamEvent && ! $event->players_pick_team,
            // Known without an account, unlike the choices below.
            'playersPick' => $isTeamEvent && $event->players_pick_team && $this->eventTeams($event)->exists(),
            'canChange' => $current !== null && $this->mayChangeTeam($current, $event),
            'current' => $current?->id,
            'choices' => ! $choices ? [] : $this->eventTeams($event)
                ->with('members.user:id,discord_username,nickname')
                ->orderBy('name')
                ->get()
                ->map(fn (Team $team) => [
                    'id' => $team->id,
                    'name' => $team->name,
                    'iconUrl' => $team->icon_url,
                    'memberCount' => $team->members->count(),
                    'members' => $named ? $team->members->map(fn (TeamMember $member) => $member->user?->nickname ?: $member->user?->discord_username)->filter()->values()->all() : [],
                ])
                ->all(),
        ];
    }

    /** In, as far as the invite goes, with only one of the event's own teams left to pick. */
    public function awaitsTeamChoice(User $user, Event $event): bool
    {
        return ! $event->isPaused()
            && ! $event->isEnded()
            && $event->players_pick_team
            && $this->needsTeam($user, $event)
            && $this->access->hasAccess($user, $event)
            && $this->eventTeams($event)->exists();
    }

    /** The teams made for this event that are taking part in it. */
    private function eventTeams(Event $event): Builder
    {
        return Team::query()
            ->where('event_id', $event->id)
            ->whereIn('id', $event->eventTeams()->select('team_id'));
    }

    private function ownEventTeam(User $user, Event $event): ?Team
    {
        return $this->eventTeams($event)
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id))
            ->first();
    }

    /** Whether a player may still swap teams without the host. */
    private function mayChangeTeam(Team $current, Event $event): bool
    {
        return $event->players_pick_team && $event->isUpcoming() && ! $event->isPaused() && ! $event->isEnded() && ! $this->hasFleet($current, $event);
    }

    /** Whoever has seen where a team's ships lie must not end up on the other side. */
    private function hasFleet(Team $team, Event $event): bool
    {
        return $event->battleSea?->ships()->where('team_id', $team->id)->exists() ?? false;
    }

    /** @throws ValidationException when the team is not open to them */
    private function pickTeam(User $user, Event $event, Team $team): void
    {
        $current = $this->ownEventTeam($user, $event);

        if ($current?->id === $team->id) {
            return;
        }

        $refusal = match (true) {
            ! $event->players_pick_team => 'events.team_host_assigns',
            ! $this->eventTeams($event)->whereKey($team->id)->exists() => 'events.team_gone',
            $current !== null && ! $this->mayChangeTeam($current, $event) => 'events.team_change_closed',
            $current === null && $this->hasTeam($user, $event) => 'events.team_already',
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['team_id' => trans($refusal)]);
        }

        $this->moveToTeam($user, $event, $team);
    }

    /** One of the event's own teams at a time, or none. */
    private function moveToTeam(User $user, Event $event, ?Team $team): void
    {
        DB::transaction(function () use ($user, $event, $team) {
            TeamMember::where('user_id', $user->id)
                ->whereIn('team_id', Team::where('event_id', $event->id)->select('id'))
                ->delete();

            // A team's board carries whoever opened it, and one account can
            // only be on one board per event.
            PlayerBoard::where('board_id', $event->board?->id)
                ->where('user_id', $user->id)
                ->whereNotNull('team_id')
                ->update(['user_id' => null]);

            if ($team !== null) {
                TeamMember::create(['team_id' => $team->id, 'user_id' => $user->id, 'role' => TeamMember::MEMBER]);
                AuditLog::record('team.member_added', $user, [], $team);
            }
        });
    }

    /**
     * A host putting a player on one of the event's own teams, or on none.
     *
     * For a host the team is the whole answer: on one they play, on none they
     * only run the event, so nobody has to press Join first.
     *
     * @throws ValidationException when the player or the team is not in this event
     */
    public function assignTeam(User $player, Event $event, ?string $teamId): void
    {
        $team = $teamId === null ? null : $this->eventTeams($event)->whereKey($teamId)->first();

        $current = $this->ownEventTeam($player, $event);
        $isHost = $this->access->isAuthor($player, $event);

        $refusal = match (true) {
            $event->isEnded() => 'events.ended_notice',
            $teamId !== null && $team === null => 'events.team_gone',
            ! $isHost && ! $this->has($player, $event) => 'participants.assign_not_joined',
            $isHost && $current !== null && $current->id !== $teamId && $this->hasFleet($current, $event) => 'events.team_change_closed',
            $current === null && $this->hasTeam($player, $event) => 'participants.assign_has_team',
            default => null,
        };

        if ($refusal !== null) {
            throw ValidationException::withMessages(['team_id' => trans($refusal)]);
        }

        DB::transaction(function () use ($player, $event, $team, $isHost) {
            $this->moveToTeam($player, $event, $team);

            if (! $isHost) {
                return;
            }

            if ($team !== null) {
                EventParticipant::firstOrCreate(['event_id' => $event->id, 'user_id' => $player->id]);
            } else {
                EventParticipant::where(['event_id' => $event->id, 'user_id' => $player->id])->delete();
            }
        });
    }

    /**
     * The teams this person could bring into the event themselves.
     *
     * Only the ones they own or manage, and only those not already taking
     * part. Entering a team commits that whole team's score to the event, so
     * it is the team's own call — a plain member is told to ask rather than
     * handed a button that speaks for everybody else. Hosts keep the
     * assignment tab for the curated case.
     *
     * @return list<array{id: string, name: string, iconUrl: ?string, guildIconUrl: ?string}>
     */
    public function enterableTeams(User $user, Event $event): array
    {
        if ($event->mode !== 'TEAM' || ($event->type === 'BATTLESHIP' && $event->eventTeams()->count() >= 2)) {
            return [];
        }

        return Team::query()
            ->whereHas('members', fn ($q) => $q
                ->where('user_id', $user->id)
                ->whereIn('role', TeamMember::MANAGING_ROLES))
            ->whereNotIn('id', $event->eventTeams()->pluck('team_id'))
            ->orderBy('name')
            ->get()
            ->map(fn (Team $team) => [
                'id' => $team->id,
                'name' => $team->name,
                'iconUrl' => $team->icon_url,
                'guildIconUrl' => $team->guild_icon_url,
            ])
            ->all();
    }

    /**
     * Adds one of the user's own teams to the event.
     *
     * Managing the team is the authority here, not editing the event: the
     * access check above already established that this person may join, and
     * what is being decided is whether a team takes part — which belongs to
     * whoever runs it. Recorded under the same audit action a host's own
     * assignment uses, because it is the same fact.
     *
     * @throws ValidationException when the team is not theirs to enter
     */
    private function enterTeam(User $user, Event $event, string $teamId): void
    {
        $team = Team::find($teamId);

        if ($event->mode === 'TEAM' && $team?->event_id === $event->id) {
            $this->pickTeam($user, $event, $team);

            return;
        }

        if ($event->mode !== 'TEAM' || $team === null || $team->event_id !== null || ! $team->isManagedBy($user)) {
            throw ValidationException::withMessages(['team_id' => trans('events.team_not_yours')]);
        }

        if ($refusal = app(BattleshipService::class)->teamChangeRefusal($event, $team->id)) {
            throw ValidationException::withMessages(['team_id' => trans($refusal)]);
        }

        BoardTeam::firstOrCreate(
            ['event_id' => $event->id, 'team_id' => $team->id],
            ['id' => (string) str()->uuid()],
        );

        AuditLog::record('board.team_added', $event, [], $team);
    }

    /**
     * @throws ValidationException when there is progress that leaving would
     *                             throw away
     */
    public function leave(User $user, Event $event): void
    {
        $this->guardProgress($user, $event);

        DB::transaction(function () use ($user, $event) {
            EventParticipant::where(['event_id' => $event->id, 'user_id' => $user->id])->delete();

            if ($event->needsMetric()) {
                $this->standings->leave($event, $user);
            }

            // guardProgress has established there is nothing on this board. A
            // team's board stays, its other members are still playing on it.
            if ($event->mode !== 'TEAM') {
                $this->playerBoards->find($event, $user)?->delete();
            }

            $this->moveToTeam($user, $event, null);
        });
    }

    /**
     * A host taking somebody out of the event, progress and all.
     *
     * Unlike leave() this does throw progress away: that is the point of it,
     * and the host confirms it first. The access row goes too, so an
     * invite-only event needs a fresh invite to get back in.
     *
     * @throws ValidationException when the person is a host
     */
    public function remove(User $participant, Event $event): void
    {
        if ($event->authors()->where('user_id', $participant->id)->exists()) {
            throw ValidationException::withMessages(['participation' => trans('participants.remove_host_refused')]);
        }

        DB::transaction(function () use ($participant, $event) {
            EventParticipant::where(['event_id' => $event->id, 'user_id' => $participant->id])->delete();
            BoardAccess::where(['event_id' => $event->id, 'user_id' => $participant->id])->delete();

            if ($event->needsMetric()) {
                $this->standings->leave($event, $participant);
            }

            // On a TEAM event the board is the team's, not theirs.
            if ($event->mode !== 'TEAM') {
                $this->playerBoards->find($event, $participant)?->delete();
            }

            $this->moveToTeam($participant, $event, null);

            if ($event->bingoCard !== null) {
                BingoCompletion::where('user_id', $participant->id)
                    ->whereIn('bingo_square_id', $event->bingoCard->squares()->select('id'))
                    ->delete();
            }

            AuditLog::record('board.participant_removed', $event, ['user' => $participant->displayName()]);
        });
    }

    /**
     * Leaving must not quietly delete something somebody did.
     *
     * A race is exempt: its standing is a baseline and a number pulled from
     * Wise Old Man, both of which rebuild themselves on the next entry, so
     * leaving and rejoining costs nothing but the gains since. Everything
     * else is a record of play.
     */
    private function guardProgress(User $user, Event $event): void
    {
        $team = $this->ownEventTeam($user, $event);

        if ($team !== null && $this->hasFleet($team, $event)) {
            throw ValidationException::withMessages(['participation' => trans('events.leave_has_fleet')]);
        }

        $playerBoard = $this->playerBoards->find($event, $user);

        if ($playerBoard !== null && ($playerBoard->current_position > 0 || $playerBoard->completedTiles()->exists())) {
            throw ValidationException::withMessages(['participation' => trans('events.leave_has_progress')]);
        }

        if ($event->type === 'BINGO' && $this->hasClaims($user, $event)) {
            throw ValidationException::withMessages(['participation' => trans('events.leave_has_progress')]);
        }
    }

    private function hasClaims(User $user, Event $event): bool
    {
        $card = $event->bingoCard;

        if ($card === null) {
            return false;
        }

        return $card->squares()
            ->whereHas('completions', fn ($q) => $q->where('user_id', $user->id))
            ->exists();
    }

    /** @throws ValidationException */
    private function enterRace(User $user, Event $event): void
    {
        $standing = $this->standings->enter($event, $user);

        if ($standing === null) {
            // The missing piece is over on the profile page, and the message
            // says so — there is no field on this page to hang it under.
            throw ValidationException::withMessages(['participation' => trans('events.enter_needs_rsn')]);
        }

        // Baseline now rather than leaving the row blank until the scheduled
        // sync gets to it: joining and then seeing "waiting for first sync"
        // for ten minutes reads as broken, and it is the first thing anyone
        // does on a race.
        //
        // Failure is deliberately not fatal — refresh() records the problem on
        // the row itself, the standings page renders that, and the scheduled
        // sync retries. Losing the entry because a third-party API blinked
        // would be the worse outcome.
        try {
            $this->standings->refresh($event, $standing);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
