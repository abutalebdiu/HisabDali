<?php

namespace App\Modules\FishDaily\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\FishDaily\Requests\CareRequest;
use App\Modules\FishDaily\Requests\OfCycleRequest;
use App\Modules\FishDaily\Support\BeforeFish;
use App\Modules\FishDaily\Support\Care;
use App\Modules\FishDaily\Support\FishDailyException;
use App\Modules\FishDaily\Support\FishDailySettings;
use App\Modules\FishDaily\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\StockPick;
use App\Modules\Reports\Support\ReportPeriod;
use App\Modules\Stock\Support\Stores;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M85.03 Medicine, lime, fertiliser and other work on the water, and which of it before the fish came was for the cycle. Written by hand (batch 47): the rows are records of M30.02. */
class FishCareController extends Controller
{
    use FishPages;

    public function index(Request $request): View
    {
        $business = $this->business();
        $period = ReportPeriod::fromRequest($request, 'this_month');
        $ponds = Ponds::all($business);
        $pond = is_string($request->query('pond')) ? $ponds->get($request->query('pond')) : null;
        $running = $ponds->filter(fn (object $p) => $p->batch !== null && ($pond === null || $p->id === $pond->id));
        $before = $running->map(fn (object $p) => (object) ['pond' => $p, 'open' => BeforeFish::open($p->batch), 'own' => BeforeFish::of($p->batch)])->filter(fn (object $r) => collect([$r->open, $r->own])->contains(fn (array $a) => $a['records']->isNotEmpty() || $a['costs']->isNotEmpty()));

        // What stands on a pond after a cycle was over is told apart on the page of the pond (batch 48).
        $loose = $ponds->only(array_keys(array_filter(BeforeFish::loose($business, $ponds->keys()->all()), fn (array $l) => $l['cycles']->contains(fn (LivestockBatch $b) => ! $b->isRunning()))));

        return view('fish_daily::care.index', [
            'loose' => $loose,
            'rows' => Care::list($business, $period->from->toDateString(), $period->to->toDateString(), $pond?->id), 'period' => $period, 'ponds' => $ponds, 'pond' => $pond, 'before' => $before, 'waiting' => $this->waiting($ponds), 'mayWrite' => Access::allows('agri.livestock.record.create'), 'sees' => StockPick::seesCost(),
        ]);
    }

    public function create(Request $request): View
    {
        $business = $this->business();
        $what = $request->query('what');
        $ponds = Ponds::all($business);

        return view('fish_daily::care.create', $this->choicesFor($business) + ['what' => in_array($what, Care::WHAT, true) ? $what : null, 'ponds' => $ponds, 'cycles' => Ponds::endedOptions($ponds), 'pond' => is_string($request->query('pond')) && $ponds->has($request->query('pond')) ? $request->query('pond') : null, 'names' => $this->names($business, ['treatment', 'water']), 'today' => FishDailySettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function store(CareRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $business = $this->business();
            $v = $request->values();
            $v['source'] !== 'stock' || filled($v['stock_location_id'] ?? null) || $v['stock_location_id'] = (string) Stores::ensureDefault($business)->getKey();
            Care::write($business, $v, (string) $request->user()->getKey());

            return redirect()->route('panel.fish_daily.care')->with('success', __('fish_daily.care.done', ['n' => Display::number(count(array_unique($v['ponds'])))]).Ponds::overText($business, $v));
        }, ['kind' => 'ponds', 'units' => 'ponds']);
    }

    /** Work and costs before the fish came were for this cycle. */
    public function join(Request $request, string $batch): RedirectResponse
    {
        return $this->doing(function () use ($request, $batch) {
            $n = BeforeFish::join($this->running($batch), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_daily.care')->with('success', __($n === 0 ? 'fish_daily.nothing_new' : 'fish_daily.before.joined'));
        });
    }

    /** Also of a cycle that is over (batch 48). */
    public function part(string $batch): RedirectResponse
    {
        return $this->doing(function () use ($batch) {
            BeforeFish::part($cycle = Ponds::cycle($this->business(), $batch) ?? throw new FishDailyException('cycle'));

            return ($cycle->isRunning() ? redirect()->route('panel.fish_daily.care') : redirect()->route('panel.fish_ponds.show', $cycle->livestock_unit_id))->with('success', __('fish_daily.before.parted'));
        });
    }

    /** "এই খরচ কোন চক্রের?": some work and costs of a pond were for this cycle, running or over (batch 48). */
    public function said(OfCycleRequest $request, string $pond): RedirectResponse
    {
        return $this->doing(function () use ($request, $pond) {
            $v = $request->validated();
            $cycle = Ponds::cycle($this->business(), $v['of_cycle']);
            $cycle !== null && (string) $cycle->livestock_unit_id === $pond || throw new FishDailyException('of_cycle', [], 'of_cycle');
            $n = BeforeFish::say($cycle, $v['records'] ?? [], $v['costs'] ?? [], (string) $request->user()->getKey());

            return redirect()->route('panel.fish_ponds.show', $pond)->with('success', __($n === 0 ? 'fish_daily.nothing_new' : 'fish_daily.before.joined'));
        });
    }

    private function running(string $id): LivestockBatch
    {
        return Ponds::running($this->business())->firstWhere('id', $id) ?? throw new FishDailyException('cycle');
    }

    /** Ponds whose fish have to wait after a medicine. @return array<string, array<string, mixed>> name of the pond => waiting */
    private function waiting($ponds): array
    {
        $all = Records::waitingMany($ponds->keys()->all());

        return $ponds->mapWithKeys(fn (object $p) => [$p->name => $all['u-'.$p->id] ?? []])->filter()->all();
    }
}
