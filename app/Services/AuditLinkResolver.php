<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BoardInvite;
use App\Models\Event;
use App\Models\EventBlueprint;
use App\Models\Page;
use App\Models\Supporter;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Adds `actor_url` and `target_url` to audit rows: where an admin goes to see
 * the person or thing a row is about. Null when that no longer exists, since
 * the label outlives the record on purpose.
 */
class AuditLinkResolver
{
    /**
     * @param  iterable<AuditLog>  $logs
     * @return Collection<int, array<string, mixed>>
     */
    public function attach(iterable $logs): Collection
    {
        $logs = collect($logs);
        $ids = fn (string $type) => $logs->where('target_type', $type)->pluck('target_id')->filter()->unique()->values();

        $userIds = User::whereIn('id', $logs->pluck('actor_id')->merge($ids('User'))->filter()->unique())->pluck('id')->flip();
        $events = Event::withTrashed()->whereIn('id', $ids('Event'))->get(['id', 'title', 'deleted_at'])->keyBy('id');
        $invites = BoardInvite::whereIn('id', $ids('BoardInvite'))->pluck('short_code', 'id');
        $pages = Page::whereIn('id', $ids('Page'))->pluck('slug', 'id');
        $tasks = Task::whereIn('id', $ids('Task'))->pluck('title', 'id');
        $supporters = Supporter::whereIn('id', $ids('Supporter'))->pluck('id')->flip();
        $blueprints = EventBlueprint::whereIn('id', $ids('EventBlueprint'))->pluck('id')->flip();

        return $logs->map(function (AuditLog $log) use ($userIds, $events, $invites, $pages, $tasks, $supporters, $blueprints) {
            $id = $log->target_id;

            $target = match ($log->target_type) {
                'User' => $userIds->has($id) ? "/admin/users/{$id}" : null,
                'Event' => match (true) {
                    ! $events->has($id) => null,
                    $events[$id]->trashed() => '/admin/events?'.http_build_query(['status' => 'deleted', 'search' => $events[$id]->title]),
                    default => "/events/{$id}",
                },
                'Team' => '/admin/audit?'.http_build_query(['scope' => "team:{$id}"]),
                'BoardInvite' => $invites->has($id) ? '/admin/invites?'.http_build_query(['search' => $invites[$id]]) : null,
                'Page' => $pages->has($id) ? "/admin/content/{$pages[$id]}" : null,
                'Task' => $tasks->has($id) ? '/admin/tasks?'.http_build_query(['search' => $tasks[$id]]) : null,
                'Supporter' => $supporters->has($id) ? '/admin/supporters' : null,
                'EventBlueprint' => $blueprints->has($id) ? '/admin/blueprints' : null,
                default => $log->action === 'settings.updated' ? '/admin/site' : null,
            };

            return [
                ...$log->toArray(),
                'actor_url' => $log->actor_id && $userIds->has($log->actor_id) ? "/admin/users/{$log->actor_id}" : null,
                'target_url' => $target,
            ];
        });
    }
}
