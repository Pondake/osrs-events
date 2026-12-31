<?php

namespace App\Models\Concerns;

/** For a tile or square, which has a `task` and `gathered`. */
trait FollowedByPlugin
{
    /** The plugin sees kills and drops, never what a player catches, mines or makes. */
    public function isFollowedByPlugin(): bool
    {
        return $this->task?->wiki_page_id !== null && ! $this->gathered;
    }
}
