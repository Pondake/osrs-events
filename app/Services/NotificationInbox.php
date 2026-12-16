<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use App\Support\NotificationCategory;
use App\Support\PushMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The on-site half of every push: the bell in the header.
 *
 * Not throttled the way push is, but it does follow the lock screen's rule
 * that the same tag replaces rather than stacks. Without that, the sweep's
 * recurring reminders (claims waiting, standings broken, rolls back) would
 * add a line every ten minutes for as long as the state lasted:
 *
 *  - an unread line with the same tag is rewritten in place;
 *  - a read one blocks a new line until the category's throttle window has
 *    passed since it arrived, so clicking "3 claims waiting" does not bring
 *    it straight back on the next sweep.
 */
class NotificationInbox
{
    /** @param  Collection<int, User>  $users */
    public function record(Collection $users, PushMessage $message): void
    {
        $tag = $message->tag ?? $message->category;
        $window = NotificationCategory::throttleFor($message->category);

        $latest = UserNotification::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->where('tag', $tag)
            ->orderByDesc('created_at')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $fields = [
            'category' => $message->category,
            'title' => $message->title,
            'body' => $message->body,
            'path' => $message->path,
        ];

        foreach ($users as $user) {
            $existing = $latest->get($user->id);

            if ($existing !== null && $existing->read_at === null) {
                $existing->update($fields);

                continue;
            }

            if ($existing !== null && $window > 0 && $existing->created_at->gt(now()->subSeconds($window))) {
                continue;
            }

            UserNotification::create(['user_id' => $user->id, 'tag' => $tag, ...$fields]);
        }
    }

    /** Always a new line, for a test somebody asked for by pressing a button. */
    public function add(User $user, PushMessage $message): void
    {
        UserNotification::create([
            'user_id' => $user->id,
            'tag' => $message->tag ?? $message->category,
            'category' => $message->category,
            'title' => $message->title,
            'body' => $message->body,
            'path' => $message->path,
        ]);
    }

    public function unseenCount(User $user): int
    {
        return UserNotification::where('user_id', $user->id)->unseen()->count();
    }

    /** @return array<int, array<string, mixed>> */
    public function latest(User $user, bool $unreadOnly = false): array
    {
        return $this->query($user, $unreadOnly)
            ->limit(UserNotification::LIST_LIMIT)
            ->get()
            ->map(fn (UserNotification $row) => $row->toListItem())
            ->all();
    }

    /** @param  array{unread?: bool, q?: string, category?: string, per_page?: int}  $filters */
    public function paginate(User $user, array $filters = []): LengthAwarePaginator
    {
        $search = trim($filters['q'] ?? '');
        $term = '%'.$search.'%';

        return $this->query($user, (bool) ($filters['unread'] ?? false))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->where('category', $category))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('title', $term)
                ->orWhereLike('body', $term)))
            ->paginate($filters['per_page'] ?? UserNotification::PAGE_SIZES[0])
            ->withQueryString()
            ->through(fn (UserNotification $row) => $row->toListItem());
    }

    private function query(User $user, bool $unreadOnly): Builder
    {
        return UserNotification::where('user_id', $user->id)
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
