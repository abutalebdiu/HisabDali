<?php

namespace App\Modules\PoultryDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CoreReports\Support\Fmt;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Support\Records;
use App\Modules\PoultryDaily\Requests\DeathRequest;
use App\Modules\PoultryDaily\Support\Deaths;
use App\Modules\PoultryFlocks\Controllers\PoultryPages;
use App\Modules\PoultryFlocks\Support\Flocks;
use App\Modules\PoultryFlocks\Support\PoultryException;
use App\Modules\PoultryFlocks\Support\PoultrySettings;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M57.02 Deaths of all flocks: what died when and of what, and writing it with a cause. Written by hand (batch 35): the rows are records of M30.02. */
class PoultryDeathController extends Controller
{
    use PoultryPages;

    public const REPORT = 'agri.livestock.poultry_deaths';

    public function index(Request $request): View|Response
    {
        $business = $this->business();
        $all = Flocks::all($business);
        $asked = $request->query('batch');
        $chosen = is_string($asked) ? $all->firstWhere('id', $asked) : null;
        $period = ReportPeriod::fromRequest($request, 'this_month');
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $flocks = $chosen !== null ? collect([$chosen]) : $all;
        $records = Deaths::list($business, $flocks, $from, $to);
        $shown = $chosen !== null ? $flocks : $all->filter(fn (LivestockBatch $b) => $b->isRunning() || $records->contains('livestock_batch_id', $b->getKey()))->values();
        $sums = Deaths::sums($shown);
        $names = $all->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => Flocks::name($b)]);

        if (filled($format = $request->query('export')) && is_string($format)) {
            $dead = -(int) $records->sum('heads');

            return ReportExport::respond($business, $request->user(), ReportRegistry::find(self::REPORT), $period, array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('poultry_daily.deaths.'.$k), 'align' => $k === 'n' ? 'right' : 'left'], ['day', 'flock', 'n', 'what', 'cause']),
                $records->map(fn (LivestockRecord $r) => ['day' => Fmt::date($r->done_on->toDateString()), 'flock' => $names[(string) $r->livestock_batch_id], 'n' => Display::number(-$r->heads), 'what' => __('poultry_daily.deaths.'.($r->why === 'lost' ? 'lost' : 'died')), 'cause' => (string) $r->detail('cause', '')])->values()->all(),
                ['day' => (string) __('poultry_daily.table.sum'), 'n' => Display::number($dead)], $format, true, $chosen === null ? [] : [(string) __('poultry_flocks.singular') => Flocks::name($chosen)]);
        }

        return view('poultry_daily::deaths.index', ['flocks' => $shown, 'names' => $names, 'chosen' => $chosen, 'sums' => $sums, 'records' => $records, 'causes' => Deaths::causes($records), 'period' => $period, 'running' => $all->filter(fn (LivestockBatch $b) => $b->isRunning())->reverse()->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->getKey() => Flocks::name($b)])->all(),
            'many' => $all->filter(fn (LivestockBatch $b) => $b->isRunning())->map(fn (LivestockBatch $b) => ($m = Records::manyDeaths($b)) === null ? null : $m + ['who' => Flocks::name($b)])->filter()->values(), 'mayWrite' => Access::allows('agri.livestock.record.create'), 'formats' => $records->isEmpty() ? [] : ReportAccess::exportFormats($business, $request->user(), ReportRegistry::find(self::REPORT)),
            'today' => PoultrySettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(DeathRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $v = $request->validated();
            $batch = Flocks::running($this->business())->firstWhere('id', $v['batch']) ?? throw new PoultryException('flock', [], 'batch');
            Records::write($batch->unit, $batch, 'death', ['heads' => (int) $v['heads'], 'lost' => (bool) ($v['lost'] ?? false)] + array_diff_key($v, ['batch' => 1]), (string) $request->user()->getKey());

            return redirect()->route('panel.poultry_deaths.index')->with('success', __('poultry_daily.deaths.saved'));
        });
    }
}
