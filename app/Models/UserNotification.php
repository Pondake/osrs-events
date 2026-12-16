<?php

namespace App\Models;

use App\Support\NotificationCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line in the bell on the site.
 *
 * `seen_at` and `read_at` are two different moments on purpose: opening the
 * bell clears the count, but each line keeps its dot until it is clicked.
 */
class UserNotification extends Model
{
    use HasUuids;
    use MassPrunable;

    public const RETENTION_DAYS = 90;

    /** How many lines the bell shows. */
    public const LIST_LIMIT = 30;

    /** What the notifications page offers per page; the first is the default. */
    public const PAGE_SIZES = [15, 30, 50];

    protected $fillable = ['user_id', 'category', 'tag', 'title', 'body', 'path', 'seen_at', 'read_at'];

    protected $casts = [
        'seen_at' => 'datetime',
        'read_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    public function scopeUnseen(Builder $query): Builder
    {
        return $query->whereNull('seen_at');
    }

    /** @return array<string, mixed> */
    public function toListItem(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'icon' => NotificationCategory::ALL[$this->category]['icon'] ?? 'i-lucide-bell',
            'title' => $this->title,
            'body' => $this->body,
            'path' => $this->path,
            'read' => $this->read_at !== null,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
