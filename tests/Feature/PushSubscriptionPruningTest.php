<?php

namespace Tests\Feature;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PushSubscriptionPruningTest extends TestCase
{
    use RefreshDatabase;

    private function device(?int $expiredDaysAgo, ?int $lastUsedDaysAgo = null): PushSubscription
    {
        $user = User::factory()->create();

        return PushSubscription::create([
            'user_id' => $user->id,
            'endpoint' => 'https://push.example.test/'.$user->id,
            'public_key' => 'p256dh-'.$user->id,
            'auth_token' => 'auth-'.$user->id,
            'expired_at' => $expiredDaysAgo === null ? null : now()->subDays($expiredDaysAgo),
            'last_used_at' => $lastUsedDaysAgo === null ? null : now()->subDays($lastUsedDaysAgo),
        ]);
    }

    #[Test]
    public function a_dead_device_is_deleted_once_the_window_has_passed(): void
    {
        $days = PushSubscription::EXPIRED_RETENTION_DAYS;
        $old = $this->device($days + 1);
        $recent = $this->device($days - 1);

        $this->artisan('model:prune', ['--model' => [PushSubscription::class]])->assertSuccessful();

        $this->assertNull(PushSubscription::find($old->id));
        $this->assertNotNull(PushSubscription::find($recent->id));
    }

    #[Test]
    public function a_working_device_is_kept_however_long_it_has_been_quiet(): void
    {
        $quiet = $this->device(null, 1000);
        $neverUsed = $this->device(null);
        $neverUsed->forceFill(['created_at' => now()->subDays(1000)])->save();

        $this->artisan('model:prune', ['--model' => [PushSubscription::class]])->assertSuccessful();

        $this->assertNotNull(PushSubscription::find($quiet->id));
        $this->assertNotNull(PushSubscription::find($neverUsed->id));
    }
}
