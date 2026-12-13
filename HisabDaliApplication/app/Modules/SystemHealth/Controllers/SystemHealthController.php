<?php

namespace App\Modules\SystemHealth\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SystemHealth\Support\BackupRuns;
use App\Modules\SystemHealth\Support\PilotHealth;
use App\Modules\SystemHealth\Support\SystemStatus;
use App\Modules\SystemHealth\Support\Uptime;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M26.03 PG-D23 "সিস্টেমের অবস্থা": the tabs অবস্থা (status cards),
 * চালু থাকার হার (monthly uptime) and পাইলট (pilot health). The tabs
 * সতর্কতা and ব্যাকআপ are their own pages (SystemAlertController,
 * BackupRunController, RestoreTestController). Added by hand: a read-only
 * page, no hisab:crud definition. Counts, durations and ids only
 * (FR-M26.03-15).
 */
class SystemHealthController extends Controller
{
    public const TABS = ['status', 'uptime', 'pilot'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'status';
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? (string) $request->query('month') : null;

        return view('system_health::system_health.index', [
            'tab' => $tab,
            'status' => $tab === 'status' ? SystemStatus::page() : null,
            'backup' => $tab === 'status' ? BackupRuns::status() : null,
            'uptime' => $tab === 'uptime' ? Uptime::month($month) : null,
            'pilot' => $tab === 'pilot' ? PilotHealth::summary() : null,
        ]);
    }
}
