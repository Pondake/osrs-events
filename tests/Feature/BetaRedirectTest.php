<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BetaRedirectTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function old_beta_links_end_up_on_home(): void
    {
        $this->get('/beta')->assertRedirect('/');
    }
}
