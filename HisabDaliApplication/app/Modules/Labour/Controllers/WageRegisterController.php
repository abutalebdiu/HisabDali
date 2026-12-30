<?php

namespace App\Modules\Labour\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Labour\Models\Attendance;
use App\Modules\Labour\Models\WagePayment;
use App\Modules\Labour\Models\Worker;
use App\Modules\Labour\Support\LabourSettings;
use App\Modules\Labour\Support\WageBook;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * M07.02 Wage register for a period, and the week grid (PG-W08,
 * FR-M07.02-12): one line per worker with worker-days, wages, payments in
 * the period and what is owed now. A period of up to 7 days also shows
 * one column per day (Saturday to Friday by default).
 * Written by hand in the hisab:crud layout (it is a report, not a CRUD).
 */
class WageRegisterController extends Controller
{
    public function index(Request $request): View
    {
        $today = Carbon::now('Asia/Dhaka');
        $weekStart = $today->copy()->startOfWeek((int) LabourSettings::get('week_starts_on'));
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('from')) ? Carbon::parse($request->query('from')) : $weekStart;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('to')) ? Carbon::parse($request->query('to')) : $weekStart->copy()->addDays(6);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $range = [$from->toDateString(), $to->toDateString()];

        $bills = Attendance::query()->done()->whereBetween('worked_on', $range)
            ->groupBy('party_id')
            ->select('party_id', DB::raw('COALESCE(SUM(qty), 0) AS days'), DB::raw('COALESCE(SUM(amount_paisa), 0) AS wage'), DB::raw('COUNT(*) AS n'))
            ->get()->keyBy('party_id');

        $paid = WagePayment::query()->posted()->whereBetween('paid_on', $range)
            ->groupBy('party_id')->pluck(DB::raw('COALESCE(SUM(amount_paisa + deduct_paisa), 0) as total'), 'party_id'); // batch 50: also what was taken off an advance

        // Active workers, and anyone who left but has a row or a payment in the period.
        $partyIds = $bills->keys()->merge($paid->keys())->map(fn ($id) => (string) $id)->unique()->all();
        $workers = Worker::query()->with('party')
            ->where(fn ($q) => $q->whereNull('labour_workers.archived_at')->orWhereIn('party_id', $partyIds))
            ->get()->sortBy(fn (Worker $w) => $w->name())->values();

        $owed = WageBook::net(CurrentBusiness::id(), $workers->pluck('party_id')->map(fn ($id) => (string) $id)->all());

        $days = [];
        $grid = [];
        if ((int) $from->diffInDays($to) < 7) {
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $days[] = $d->copy();
            }
            foreach (Attendance::query()->done()->whereBetween('worked_on', $range)->get() as $row) {
                $key = $row->worked_on->toDateString();
                $cell = $grid[(string) $row->party_id][$key] ?? ['days' => 0.0, 'wage' => 0, 'contract' => false, 'id' => $row->getKey()];
                $cell['days'] += (float) $row->qty;
                $cell['wage'] += (int) $row->amount_paisa;
                $cell['contract'] = $cell['contract'] || $row->pay_basis === 'contract';
                $grid[(string) $row->party_id][$key] = $cell;
            }
        }

        $lines = $workers->map(fn (Worker $w) => [
            'worker' => $w,
            'days' => (float) ($bills[$w->party_id]->days ?? 0),
            'wage' => (int) ($bills[$w->party_id]->wage ?? 0),
            'paid' => (int) ($paid[$w->party_id] ?? 0),
            'owed' => (int) ($owed[(string) $w->party_id] ?? 0),
        ]);

        return view('labour::wage_register.index', [
            'lines' => $lines,
            'days' => $days,
            'grid' => $grid,
            'from' => $from, 'to' => $to,
            'prev' => [$from->copy()->subDays((int) $from->diffInDays($to) + 1)->toDateString(), $from->copy()->subDay()->toDateString()],
            'next' => [$to->copy()->addDay()->toDateString(), $to->copy()->addDays((int) $from->diffInDays($to) + 1)->toDateString()],
            'totals' => [
                'days' => $lines->sum('days'),
                'wage' => $lines->sum('wage'),
                'paid' => $lines->sum('paid'),
                'owed' => $lines->sum(fn ($l) => max(0, $l['owed'])),
                'advance' => $lines->sum(fn ($l) => max(0, -$l['owed'])),
            ],
        ]);
    }
}
