<?php

namespace App\Modules\BrickSeasons\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\BrickGoods\Support\Classes;
use App\Modules\BrickGoods\Support\Sortings;
use App\Modules\BrickSeasons\Models\BrickLot;
use App\Modules\BrickSeasons\Models\BrickOut;
use App\Modules\BrickSeasons\Models\BrickRaw;
use App\Modules\BrickSeasons\Models\BrickSeason;
use App\Modules\BrickSeasons\Requests\KilnWorkRequest;
use App\Modules\BrickSeasons\Support\Hands;
use App\Modules\BrickSeasons\Support\Kiln;
use App\Modules\BrickSeasons\Support\KilnWork;
use App\Modules\BrickSeasons\Support\Seasons;
use App\Modules\Stock\Support\Stores;
use App\Modules\WorkWages\Support\People;
use App\Support\Access\Access;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M72.01 The three steps of the kiln: raw bricks, loading and burning, taking out; each a small form. Support\KilnWork does the work. Written by hand, for each is a step of a process and no list with a form (batch 42). */
class KilnWorkController extends Controller
{
    use KilnPages;

    private const RAWS = [BrickRaw::MADE, BrickRaw::LOST, BrickRaw::COUNT];

    /** ?kind=made|lost|count */
    public function raw(Request $request): View|RedirectResponse
    {
        $wanted = old('kind', $request->query('kind'));

        return $this->form('raw', ['kind' => in_array($wanted, self::RAWS, true) ? $wanted : BrickRaw::MADE, 'kinds' => self::RAWS]);
    }

    public function storeRaw(KilnWorkRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $data = $request->validated();
            $by = (string) $request->user()->getKey();
            $row = match ($data['kind']) {
                BrickRaw::LOST => KilnWork::lost($this->running(), $data, $by),
                BrickRaw::COUNT => KilnWork::counted($this->running(), $data, $by),
                default => KilnWork::made($this->running(), $data, $by),
            };
            $field = Display::quantity(Kiln::now($row->season)['field']);

            return redirect()->to($request->boolean('more') ? route('panel.brick_seasons.raw', ['kind' => $row->kind]) : route('panel.brick_seasons.show', $row->season_id))->with('success', __('brick_seasons.done.raw', ['what' => KilnWork::what($row, app()->getLocale()), 'field' => $field]));
        });
    }

    public function load(): View|RedirectResponse
    {
        return $this->form('load', fn (BrickSeason $s) => ['next' => (int) BrickLot::query()->where('season_id', $s->getKey())->standing()->max('number') + 1]);
    }

    public function storeLoad(KilnWorkRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $lot = KilnWork::load($this->running(), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.brick_seasons.lot', $lot)->with('success', __('brick_seasons.done.load', ['n' => Display::quantity($lot->number)]));
        });
    }

    public function lot(string $lot): View
    {
        $row = $this->row(BrickLot::class, $lot)->load(['season', 'party', 'creator', 'undoer', 'outs.party', 'outs.creator']);
        $out = Kiln::outOf($row);
        $runs = $row->season->isRunning() && $row->stands();

        return view('brick_seasons::work.lot', ['lot' => $row, 'out' => $out, 'left' => Kiln::inLot($row), 'today' => Seasons::today(), 'mayWrite' => $runs && Access::allows('commerce.brick.season.record'), 'mayManage' => $runs && Access::allows('commerce.brick.season.manage')]);
    }

    public function fire(KilnWorkRequest $request, string $lot): RedirectResponse
    {
        return $this->doing(function () use ($request, $lot) {
            $row = KilnWork::fire($this->row(BrickLot::class, $lot), $request->validated('fire_on'), $request->validated('out_on'));

            return redirect()->route('panel.brick_seasons.lot', $row)->with('success', __('brick_seasons.done.fire'));
        });
    }

    public function closeLot(Request $request, string $lot): RedirectResponse
    {
        return $this->doing(function () use ($request, $lot) {
            $row = KilnWork::closeLot($this->row(BrickLot::class, $lot), $this->reason($request));

            return redirect()->route('panel.brick_seasons.lot', $row)->with('success', __('brick_seasons.done.lot_closed', ['n' => Display::quantity($row->number)]));
        });
    }

    public function openLot(string $lot): RedirectResponse
    {
        return $this->doing(function () use ($lot) {
            $row = KilnWork::openLot($this->row(BrickLot::class, $lot));

            return redirect()->route('panel.brick_seasons.lot', $row)->with('success', __('brick_seasons.done.lot_opened', ['n' => Display::quantity($row->number)]));
        });
    }

    /** Ready bricks: out of which round? With one in the kiln there is nothing to ask. ?lot=… */
    public function out(Request $request): View|RedirectResponse
    {
        return $this->form('out', function (BrickSeason $s) use ($request) {
            $lots = Kiln::lots($s)->filter(fn (object $l) => $l->left > 0)->sortBy(fn (object $l) => $l->lot->number)->keyBy(fn (object $l) => (string) $l->lot->getKey());
            $wanted = old('lot', $request->query('lot'));

            // Batch 43 (M72.04): the classes in the same press, for who may put bricks into the stock.
            $classes = Access::allows('commerce.brick.stock.record') ? Classes::all(self::business()) : collect();

            return ['lots' => $lots, 'lot' => is_string($wanted) && $lots->has($wanted) ? $wanted : ($lots->count() === 1 ? $lots->keys()->first() : null), 'waits' => Sortings::waiting($s), 'classes' => $classes, 'stores' => $classes->isEmpty() ? [] : Stores::options(self::business(), withField: false), 'store' => $classes->isEmpty() ? null : (string) Stores::ensureDefault(self::business())->getKey()];
        });
    }

    public function storeOut(KilnWorkRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $data = Access::allows('commerce.brick.stock.record') ? $request->validated() : $request->safe()->except(['classes', 'store']);
            $out = KilnWork::out($this->row(BrickLot::class, (string) $request->validated('lot')), $data, (string) $request->user()->getKey());

            return redirect()->to($request->boolean('more') ? route('panel.brick_seasons.out', ['lot' => $out->lot_id]) : route('panel.brick_seasons.lot', $out->lot_id))->with('success', __('brick_seasons.done.out', ['good' => Display::quantity($out->good), 'broken' => Display::quantity($out->broken)]));
        });
    }

    public function undoRaw(Request $request, string $raw): RedirectResponse
    {
        return $this->undo($request, BrickRaw::class, $raw, fn (BrickRaw $r) => route('panel.brick_seasons.show', ['season' => $r->season_id, 'tab' => 'raws']));
    }

    public function undoLot(Request $request, string $lot): RedirectResponse
    {
        return $this->undo($request, BrickLot::class, $lot, fn (BrickLot $r) => route('panel.brick_seasons.show', ['season' => $r->season_id, 'tab' => 'lots']));
    }

    public function undoOut(Request $request, string $out): RedirectResponse
    {
        return $this->undo($request, BrickOut::class, $out, fn (BrickOut $r) => route('panel.brick_seasons.lot', $r->lot_id));
    }

    // ------------------------------------------------------------------ steps

    /** A form for the season that runs; without one the way to start it. @param array<string, mixed>|\Closure(BrickSeason): array<string, mixed> $more */
    private function form(string $view, array|\Closure $more): View|RedirectResponse
    {
        $b = self::business();
        $season = Seasons::running($b);

        if ($season === null) {
            return redirect()->route('panel.brick_seasons.index')->with('error', __('brick_seasons.errors.no_running'));
        }

        return view('brick_seasons::work.'.$view, ($more instanceof \Closure ? $more($season) : $more) + [
            'season' => $season, 'now' => Kiln::now($season), 'hands' => Hands::options($b), 'hrOn' => People::hrOn($b), 'today' => Seasons::today(), 'formKey' => is_string(old('form_key')) ? old('form_key') : (string) Str::uuid(),
        ]);
    }

    private function running(): BrickSeason
    {
        return Seasons::running(self::business()) ?? throw Seasons::no('no_running');
    }

    /**
     * @template T of \App\Modules\BrickSeasons\Models\BrickStep
     *
     * @param  class-string<T>  $class
     * @return T one of this kiln, or 404
     */
    private function row(string $class, string $id): mixed
    {
        abort_unless(Str::isUuid($id), 404);

        return $class::query()->withoutGlobalScope('business')->where('business_id', self::business()->getKey())->with('season')->findOrFail($id);
    }

    /** @param class-string $class */
    private function undo(Request $request, string $class, string $id, \Closure $to): RedirectResponse
    {
        return $this->doing(function () use ($request, $class, $id, $to) {
            $row = KilnWork::undo($this->row($class, $id), (string) $this->reason($request), (string) $request->user()->getKey());

            return redirect()->to($to($row))->with('success', __('brick_seasons.done.undone', ['what' => KilnWork::what($row, app()->getLocale())]));
        });
    }
}
