<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Event dates were whole UTC days: open from 00:00 on start_date, closed at
 * the end of end_date. They are now the exact moments a host picks, so the
 * existing rows are rewritten to the moments they already meant.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('events')
            ->where(fn ($q) => $q->whereNotNull('start_date')->orWhereNotNull('end_date'))
            ->orderBy('id')
            ->select(['id', 'start_date', 'end_date'])
            ->chunk(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('events')->where('id', $row->id)->update([
                        'start_date' => $row->start_date ? Carbon::parse($row->start_date, 'UTC')->startOfDay()->format('Y-m-d H:i:s') : null,
                        'end_date' => $row->end_date ? Carbon::parse($row->end_date, 'UTC')->startOfDay()->addDay()->format('Y-m-d H:i:s') : null,
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::table('events')
            ->whereNotNull('end_date')
            ->orderBy('id')
            ->select(['id', 'end_date'])
            ->chunk(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('events')->where('id', $row->id)->update([
                        'end_date' => Carbon::parse($row->end_date, 'UTC')->subSecond()->startOfDay()->format('Y-m-d H:i:s'),
                    ]);
                }
            });
    }
};
