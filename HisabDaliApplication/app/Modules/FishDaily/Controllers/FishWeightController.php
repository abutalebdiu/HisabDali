<?php

namespace App\Modules\FishDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishDaily\Requests\FishWeightRequest;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\FishDaily\Support\Weighings;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.03 Sample weights of the ponds: writing one, growth since the last, and what may lie in the water. Written by hand (batch 47): the rows are records of M30.02. */
class FishWeightController extends Controller
{
    use FishPages;

    public function index(Request $request): View
    {
        $business = $this->business();
        $running = Ponds::running($business);
        $chosen = is_string($request->query('batch')) ? Ponds::cycle($business, $request->query('batch')) : null;
        $shown = $chosen !== null ? collect([$chosen]) : $running;

        return view('fish_daily::weights.index', [
            'cycles' => $shown, 'chosen' => $chosen, 'running' => $running, 'weights' => Weighings::of($shown), 'water' => $shown->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => $b->isRunning() ? Weighings::inWater($b) : null])->all(),
            'records' => LivestockRecord::query()->withoutGlobalScope('business')->standing()->whereIn('livestock_batch_id', $shown->map(fn (LivestockBatch $b) => (string) $b->getKey()))->where('kind', 'weight')->with(['batchKind', 'unitRow.asset'])->orderByDesc('done_on')->orderByDesc('created_at')->limit($chosen !== null ? (int) FishDailySettings::get('list_max') : 20)->get(),
            'mayWrite' => Access::allows('agri.livestock.record.create'), 'today' => FishDailySettings::today(), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FishWeightRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $record = Weighings::write($this->business(), $request->values(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_daily.weights')->with('success', __('fish_daily.weights.done', ['one' => Weighings::text($record->qty)]));
        });
    }
}
