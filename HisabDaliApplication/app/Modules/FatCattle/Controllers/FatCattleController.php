<?php

namespace App\Modules\FatCattle\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Modules\DairyCows\Support\CowPhotos;
use App\Modules\FatCattle\Models\FatLot;
use App\Modules\FatCattle\Requests\FatAnimalRequest;
use App\Modules\FatCattle\Support\FatBuys;
use App\Modules\FatCattle\Support\FatCattle;
use App\Modules\FatCattle\Support\FatList;
use App\Modules\FatCattle\Support\FatSettings;
use App\Modules\FatWeights\Support\Weights;
use App\Modules\Livestock\Models\LivestockRecord;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Photos;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M59.01 The animals of a fattening farm: cards by lot, one of them, one that was there before, changing, settings. Added by hand (batch 36). */
class FatCattleController extends Controller
{
    use RefusesFat;

    private const PER_PAGE = 60;

    public function index(Request $request): View
    {
        $b = $this->business();
        $gone = $request->query('show') === 'gone';
        $lots = FatLot::query()->orderByDesc('starts_on')->orderBy('name')->limit(200)->get()->keyBy('id');
        $lot = $this->lot($request, $lots->keys()->all());
        $search = is_string($request->query('q')) ? mb_substr((string) BanglaInput::text($request->query('q')), 0, 60) : '';
        $found = FatList::find($b, $gone, $lot, $search);
        $page = max(1, LengthAwarePaginator::resolveCurrentPage());
        // By lot, the latest first; those in no lot at the end.
        $order = $lots->keys()->flip();
        $sorted = $found['animals']->sortBy(fn (LivestockUnit $u) => $order[$u->fat?->fat_lot_id] ?? PHP_INT_MAX)->values();
        $animals = new LengthAwarePaginator($sorted->forPage($page, self::PER_PAGE)->values(), $sorted->count(), self::PER_PAGE, $page, ['path' => route('panel.fat_cattle.index')]);

        return view('fat_cattle::fat_cattle.index', ['animals' => $animals->withQueryString(), 'lots' => $lots, 'counts' => $found['counts'], 'all' => $found['all'], 'gone' => $gone, 'lot' => $lot, 'search' => $search, 'money' => FatList::money()] + FatList::more($b, $animals->getCollection(), $gone));
    }

    public function create(Request $request): View
    {
        return view('fat_cattle::fat_cattle.create', $this->pickers() + ['animal' => null, 'formKey' => (string) Str::uuid(), 'today' => LivestockSettings::today(), 'money' => Access::allows('agri.livestock.money.create'), 'lot' => is_string($request->query('lot')) ? $request->query('lot') : null]);
    }

    public function store(FatAnimalRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $b = $this->business();
            $by = (string) $request->user()->getKey();
            $unit = Photos::with($request->file('photo'), (string) $b->getKey(), fn (?string $path) => FatCattle::add($b, $request->details() + ['photo_path' => $path], $by));

            return redirect()->route('panel.fat_cattle.show', $unit)->with('success', __('fat_cattle.done.added', ['name' => $unit->asset->name]));
        });
    }

    public function show(string $animal): View
    {
        $b = $this->business();
        $unit = FatCattle::find($b, $animal)->load(['fat.lot', 'fat.buy.party']);
        $id = (string) $unit->getKey();
        $here = $unit->asset->isActive();
        $trade = FatBuys::trades([$id])[$id] ?? null;
        $weights = Weights::series($b, [$id])[$id];

        return view('fat_cattle::fat_cattle.show', ['unit' => $unit, 'fat' => $unit->fat, 'photos' => CowPhotos::of($unit), 'room' => CowPhotos::room($unit), 'waiting' => $here ? Records::waiting($unit) : [], 'figures' => Weights::figures($weights), 'estimates' => Weights::estimates($weights), 'money' => FatList::money(), 'trade' => $trade, 'today' => LivestockSettings::today(),
            'records' => $unit->records()->limit((int) LivestockSettings::get('last_records'))->get(),
            'mayRemove' => $here && $trade === null && $unit->records()->standing()->where('kind', '!=', LivestockRecord::IN)->doesntExist(),
            'left' => $here ? null : FatLeaveController::left($unit),
            'priceLater' => $here && $trade === null && $unit->got === 'bought' && Access::allows('agri.livestock.money.create') && LivestockTrade::query()->standing()->where('livestock_unit_id', $id)->where('kind', LivestockTrade::BUY)->doesntExist(),
        ]);
    }

    public function edit(string $animal): View
    {
        return view('fat_cattle::fat_cattle.edit', $this->pickers() + ['animal' => FatCattle::find($this->business(), $animal), 'today' => LivestockSettings::today(), 'money' => Access::allows('agri.livestock.money.create'), 'lot' => null]);
    }

    public function update(FatAnimalRequest $request, string $animal): RedirectResponse
    {
        return $this->doing(function () use ($request, $animal) {
            $unit = FatCattle::find($this->business(), $animal);

            return redirect()->route('panel.fat_cattle.show', FatCattle::change($unit, $request->details($unit), (string) $request->user()->getKey()))->with('success', __('fat_cattle.done.changed'));
        });
    }

    /** Put on the list by mistake, with nothing else written. */
    public function remove(ReasonRequest $request, string $animal): RedirectResponse
    {
        return $this->doing(function () use ($request, $animal) {
            $unit = FatCattle::find($this->business(), $animal);
            Units::remove($unit, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fat_cattle.index')->with('success', __('fat_cattle.done.removed', ['name' => $unit->asset->name]));
        });
    }

    public function paper(Request $request): Response
    {
        return FatList::file($this->business(), $request->user(), $this->lot($request, array_keys(FatCattle::lots($this->business()))), false);
    }

    public function export(Request $request): Response
    {
        abort_unless(Access::allows('core.report.report.export'), 403);

        return FatList::file($this->business(), $request->user(), $this->lot($request, array_keys(FatCattle::lots($this->business()))), true);
    }

    public function settings(): View
    {
        return view('fat_cattle::settings', ['set' => FatSettings::of($this->business()), 'range' => FatSettings::RANGE]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $request->merge(['weigh_days' => BanglaInput::digits(is_string($request->input('weigh_days')) ? trim($request->input('weigh_days')) : '')]);
        $v = $request->validate(['weigh_notice' => ['required', 'integer', 'between:0,1'], 'weigh_days' => ['required', 'integer', 'between:'.implode(',', FatSettings::RANGE['weigh_days'])]], [], (array) __('fat_cattle.settings.fields'));
        $b = $this->business();
        $old = FatSettings::of($b);
        FatSettings::save($b, array_map(intval(...), $v));
        $changes = Audit::compare($old, FatSettings::of($b));
        $changes === [] || Audit::record('agri.livestock.unit.settings', $b, summary: (string) __('fat_cattle.audit.settings', [], 'bn'), changes: $changes, business: $b);

        return redirect()->route('panel.fat_cattle.settings')->with('success', __('fat_cattle.settings.saved'));
    }

    // ------------------------------------------------------------------ steps

    /** @return array<string, mixed> */
    private function pickers(): array
    {
        return ['lots' => FatCattle::lots($this->business()), 'kinds' => collect((array) FatSettings::get('kinds'))->mapWithKeys(fn (string $k) => [$k => (string) __('livestock.kinds.'.$k)])->all()];
    }

    /** @param list<string> $ids */
    private function lot(Request $request, array $ids): ?string
    {
        $lot = $request->query('lot');

        return is_string($lot) && ($lot === FatList::NO_LOT || in_array($lot, $ids, true)) ? $lot : null;
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }
}
