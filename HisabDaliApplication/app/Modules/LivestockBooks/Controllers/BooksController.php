<?php

namespace App\Modules\LivestockBooks\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Requests\FinishBatchRequest;
use App\Modules\LivestockBooks\Support\Books;
use App\Modules\LivestockBooks\Support\BooksReport;
use App\Modules\LivestockBooks\Support\Facts;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\LivestockBooks\Support\UnitMoney;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Reports\Support\ReportSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M30.02 What animals, batches and ponds cost and brought in: all of them, one of them, and finishing a batch. Added by hand (batch 25). */
class BooksController extends Controller
{
    use RefusesTrade;

    public function index(Request $request): View|Response
    {
        $business = CurrentBusiness::get();
        [$period, $from, $to] = $this->period($request);
        $finished = $request->boolean('all');
        $all = Books::rows($business, $from, $to);
        $rows = $finished || $period !== null ? $all : $all->filter(fn (object $r) => $r->running);
        $sum = UnitMoney::sum($rows->map(fn (object $r) => $r->money));

        if (filled($format = $request->query('export')) && is_string($format)) {
            return BooksReport::all($business, $request->user(), $from, $to, $rows, $sum, $format);
        }

        return view('livestock_books::books.index', [
            'rows' => $rows, 'sum' => $sum, 'still' => Books::still($rows), 'hidden' => $all->count() - $rows->count(), 'finished' => $finished, 'period' => $period,
            'query' => ($period?->query() ?? []) + ($finished ? ['all' => 1] : []), 'formats' => $rows->isEmpty() ? [] : $this->formats($request), 'mayTrade' => Access::allows('agri.livestock.money.create'),
        ]);
    }

    public function one(Request $request, string $key): View|Response
    {
        $business = CurrentBusiness::get();
        [$unit, $batch] = Units::resolve($business, $key) ?? abort(404);
        [$period, $from, $to] = $this->period($request);
        $money = UnitMoney::of($business, $from, $to);
        $mine = $money[$key] ?? UnitMoney::NONE;
        // A group or pond is the sum of its batches and of what stands on it alone.
        $parts = $batch === null && ! $unit->isAnimal() ? Books::rows($business, $from, $to)->filter(fn (object $r) => $r->unit !== null && $r->unit->is($unit)) : collect();
        $sum = $parts->isEmpty() ? $mine : UnitMoney::sum($parts->map(fn (object $r) => $r->money));
        $heads = $batch !== null || $unit->isAnimal() ? Heads::of($batch ?? $unit) : null;
        $row = (object) ['unit' => $unit, 'batch' => $batch, 'heads' => $heads, 'label' => $batch === null ? $unit->label() : $unit->asset->name.': '.$batch->operation->title];
        $still = Books::still($parts->isEmpty() ? collect([$row]) : $parts);

        if (filled($format = $request->query('export')) && is_string($format)) {
            return BooksReport::one($business, $request->user(), $row->label, $still, $from, $to, UnitMoney::lines($business, $unit, $batch, $from, $to, (int) ReportSettings::get('report.export_max_rows') + 1), $mine, $format);
        }

        return view('livestock_books::books.one', [
            'key' => $key, 'unit' => $unit, 'batch' => $batch, 'label' => $row->label, 'heads' => $heads, 'still' => $still, 'sum' => $sum, 'parts' => $parts, 'period' => $period, 'query' => $period?->query() ?? [],
            'lines' => UnitMoney::lines($business, $unit, $batch, $from, $to, (int) LivestockBooksSettings::get('last_lines')), 'worked' => Facts::of($business, $unit, $batch, $mine, $from, $to),
            'trades' => LivestockTrade::query()->standing()->where($batch !== null ? 'livestock_batch_id' : 'livestock_unit_id', ($batch ?? $unit)->getKey())->with(['lines', 'party'])->orderByDesc('done_on')->orderByDesc('created_at')->limit(5)->get(),
            'open' => $batch !== null ? $batch->isRunning() : ($unit->isAnimal() ? $heads->alive > 0 : false), 'formats' => $this->formats($request),
            'mayTrade' => Access::allows('agri.livestock.money.create'), 'mayFinish' => Access::allows('agri.livestock.unit.manage'),
        ]);
    }

    public function finish(LivestockBatch $batch): View|RedirectResponse
    {
        $batch->load(['operation', 'unit.asset']);

        if (! $batch->isRunning()) {
            return $this->after($batch)->with('error', __('livestock_books.errors.finished'));
        }

        return view('livestock_books::books.finish', ['batch' => $batch, 'unit' => $batch->unit, 'key' => Units::key($batch->unit, $batch), 'heads' => Heads::of($batch), 'mayTrade' => Access::allows('agri.livestock.money.create')]);
    }

    public function close(FinishBatchRequest $request, LivestockBatch $batch): RedirectResponse
    {
        return $this->doing(function () use ($request, $batch) {
            Batches::finish($batch->load(['operation', 'unit.asset']), (string) $request->validated('on'), ($request->validated('left_reason') ?? '') ?: null, (string) $request->user()->getKey());

            return $this->after($batch)->with('success', __('livestock_books.finish.done'));
        });
    }

    /** The whole account, for who may see it. */
    private function after(LivestockBatch $batch): RedirectResponse
    {
        return Access::allows('agri.livestock.profit.view') ? redirect()->route('panel.livestock_books.one', 'b-'.$batch->getKey()) : redirect()->route('panel.livestock.index');
    }

    /** From the start until today, unless days were chosen. @return array{0: ?ReportPeriod, 1: ?string, 2: string} */
    private function period(Request $request): array
    {
        if (! $request->has('period') || $request->query('period') === 'whole') {
            return [null, null, LivestockBooksSettings::today()];
        }

        $period = ReportPeriod::fromRequest($request, 'this_month');

        return [$period, $period->from->toDateString(), $period->to->toDateString()];
    }

    /** @return list<string> */
    private function formats(Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find(BooksReport::KEY));
    }
}
