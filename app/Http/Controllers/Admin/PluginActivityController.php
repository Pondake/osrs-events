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

        return Inertia::render('Admin/PluginActivity', [
            'mode' => Setting::get('runelite_plugin_mode'),
            'period' => $period,
            'periods' => array_keys(PluginActivityReport::PERIODS),
            'retentionDays' => PluginRequestStat::RETENTION_DAYS,
            'report' => $report->build($period),
        ]);
    }
}
