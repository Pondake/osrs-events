<?php

namespace App\Models\Concerns;

/** For a tile or square, which has a `task` and `obtain`. */
trait FollowedByPlugin
{
    /** How an item may be obtained. */
    public const OBTAIN = ['any', 'drop', 'gather'];

    /** The plugin sees kills, drops and rewards, never what a player catches, mines or makes. */
    public function isFollowedByPlugin(): bool
    {
        return $this->task?->wiki_page_id !== null && $this->obtain !== 'gather';
    }
}
