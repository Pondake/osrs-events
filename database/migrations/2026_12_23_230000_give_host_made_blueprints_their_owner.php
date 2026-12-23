<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Every host could publish a blueprint to the whole site, and deleting an
 * account did the same to that person's private ones. The audit log still says
 * who made them: a host gets theirs back, and one whose maker is gone is
 * switched off for an admin to judge. Rows without an entry came from the seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        $blueprints = DB::table('event_blueprints')->whereNull('created_by')->whereNull('guild_id')->pluck('id');

        foreach ($blueprints as $id) {
            $entry = DB::table('audit_logs')
                ->where('action', 'blueprint.created')
                ->where('target_id', $id)
                ->first();

            if ($entry === null) {
                continue;
            }

            $maker = User::find($entry->actor_id);

            if ($maker?->isAdmin()) {
                continue;
            }

            DB::table('event_blueprints')->where('id', $id)->update(
                $maker === null ? ['is_active' => false] : ['created_by' => $maker->id],
            );
        }
    }

    public function down(): void {}
};
