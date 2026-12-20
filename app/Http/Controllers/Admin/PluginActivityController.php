<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PluginRequestStat;
use App\Models\Setting;
use App\Services\PluginActivityReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PluginActivityController extends Controller
{
    public function index(Request $request, PluginActivityReport $report): Response
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $period = $request->string('period')->toString();
        $period = array_key_exists($period, PluginActivityReport::PERIODS) ? $period : '7d';

        $sort = $request->string('sort')->toString();
        $sort = in_array($sort, PluginActivityReport::ACCOUNT_SORTS, true) ? $sort : 'requests';
        $table = [
            'sort' => $sort,
            'dir' => $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc',
            'search' => trim($request->string('search')->toString()),
        ];

        return Inertia::render('Admin/PluginActivity', [
            'mode' => Setting::get('runelite_plugin_mode'),
            'period' => $period,
            'periods' => array_keys(PluginActivityReport::PERIODS),
            'retentionDays' => PluginRequestStat::RETENTION_DAYS,
            'report' => fn () => $report->build($period),
            'table' => $table,
            'accounts' => fn () => $report->accounts($period, $sort, $table['dir'] === 'desc', $table['search'], max(1, $request->integer('page', 1))),
        ]);
    }
}
