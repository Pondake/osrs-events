<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CommunityRedirectTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function old_community_links_end_up_on_teams(): void
    {
        $this->get('/community')->assertRedirect('/teams');
    }
}
