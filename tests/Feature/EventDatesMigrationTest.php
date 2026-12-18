<?php

namespace Tests\Feature;

use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EventDatesMigrationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function whole_days_become_the_moments_they_already_meant(): void
    {
        $event = Event::create(['title' => 'Old event', 'type' => 'SNAKES_LADDERS']);

        DB::table('events')->where('id', $event->id)->update([
            'start_date' => '2026-12-19 00:00:00',
            'end_date' => '2026-12-21 15:42:10',
        ]);

        $migration = require database_path('migrations/2026_12_18_180000_make_event_dates_exact_moments.php');
        $migration->up();

        $row = DB::table('events')->where('id', $event->id)->first();

        $this->assertSame('2026-12-19 00:00:00', (string) $row->start_date);
        $this->assertSame('2026-12-22 00:00:00', (string) $row->end_date);
    }
}
