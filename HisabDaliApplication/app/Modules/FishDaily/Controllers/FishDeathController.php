<?php

namespace App\Modules\FishDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishDaily\Requests\FishDeathRequest;
use App\Modules\FishDaily\Support\FishDailyException;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Records;
use App\Modules\PoultryDaily\Support\Deaths;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.03 Fish that died, by pond, reason and day. Written by hand (batch 47): the rows are records of M30.02, read by Deaths of M57.02. */
class FishDeathController extends Controller
{
    use FishPages;

    public function index(Request $request): View
    {
        $business = $this->business();
        $all = Ponds::cycles($business);
        $asked = $request->query('batch');
        $chosen = is_string($asked) ? $all->firstWhere('id', $asked) : null;
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $records = Deaths::list($business, $chosen !== null ? collect([$chosen]) : $all, $period->from->toDateString(), $period->to->toDateString())->load('batchKind');
        $shown = $chosen !== null ? collect([$chosen]) : $all->filter(fn (LivestockBatch $b) => $b->isRunning() || $records->contains('livestock_batch_id', $b->getKey()))->values();
        $running = $all->filter(fn (LivestockBatch $b) => $b->isRunning())->sortBy(fn (LivestockBatch $b) => $b->unit->asset->name)->values();

        return view('fish_daily::deaths.index', [
            'cycles' => $shown, 'names' => $all->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => Ponds::name($b)]), 'chosen' => $chosen, 'sums' => Deaths::sums($shown), 'records' => $records, 'causes' => Deaths::causes($records), 'period' => $period, 'running' => $running->load('kinds'),
            'many' => $running->map(fn (LivestockBatch $b) => ($m = Records::manyDeaths($b)) === null ? null : $m + ['batch' => $b])->filter()->values(), 'mayWrite' => Access::allows('agri.livestock.record.create'), 'today' => FishDailySettings::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FishDeathRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $batch = Ponds::running($this->business())->firstWhere('id', $v['batch']) ?? throw new FishDailyException('cycle', [], 'batch');
            Records::write($batch->unit, $batch, 'death', ['heads' => (int) $v['heads']] + array_diff_key($v, ['batch' => 1]), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_daily.deaths')->with('success', __('fish_daily.deaths.done'));
        });
    }
}
