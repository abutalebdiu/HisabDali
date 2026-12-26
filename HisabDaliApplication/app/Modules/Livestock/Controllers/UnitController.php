<?php

namespace App\Modules\Livestock\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Requests\UnitRequest;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Care;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\Photos;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\UnitFigures;
use App\Modules\Livestock\Support\Units;
use App\Support\Access\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M30.02 The list and the page of animals, groups and ponds; adding and changing them. Added by hand (batch 25). */
class UnitController extends Controller
{
    use Refuses;

    public function index(Request $request): View
    {
        $gone = $request->query('show') === 'gone';
        $counts = DB::table('livestock_units as u')->join('assets as a', 'a.id', '=', 'u.asset_id')->where('u.business_id', $this->business()->getKey())->selectRaw("count(*) filter (where a.status = 'active')::int as here, count(*) filter (where a.status != 'active')::int as gone")->first();
        $units = LivestockUnit::query()->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->when($gone, fn ($q) => $q->where('assets.status', '!=', Asset::ACTIVE)->orderByDesc('assets.status_on'), fn ($q) => $q->where('assets.status', Asset::ACTIVE))
            ->orderByRaw("case livestock_units.form when 'animal' then 0 when 'group' then 1 else 2 end")->orderBy('assets.name')->orderBy('livestock_units.id')
            ->select('livestock_units.*')->with('asset')->paginate((int) LivestockSettings::get('per_page'))->withQueryString();
        $ids = $units->getCollection()->map(fn (LivestockUnit $u) => (string) $u->getKey())->all();
        $batches = LivestockBatch::query()->whereIn('livestock_unit_id', $ids)->running()->with('operation')->orderBy('created_at')->get()->groupBy('livestock_unit_id');

        return view('livestock::units.index', [
            'units' => $units, 'gone' => $gone, 'counts' => $counts, 'batches' => $batches, 'heads' => Heads::many('livestock_unit_id', $ids), 'batchHeads' => Heads::many('livestock_batch_id', $batches->flatten(1)->map(fn ($b) => (string) $b->getKey())->all()),
            'figures' => UnitFigures::many($ids), 'waiting' => Records::waitingMany($ids), 'next' => Care::next('livestock_unit_id', $ids)->groupBy('livestock_unit_id'), 'today' => LivestockSettings::today(),
        ]);
    }

    public function create(Request $request): View
    {
        $form = old('form', $request->query('form'));
        $form = in_array($form, LivestockSettings::forms(), true) ? $form : null;

        if ($form === null) {
            return view('livestock::units.pick');
        }

        $mother = $form === LivestockUnit::ANIMAL && is_string($request->query('mother')) && Str::isUuid($request->query('mother')) ? LivestockUnit::query()->where('form', $form)->find($request->query('mother')) : null;

        return view('livestock::units.create', $this->pickers($form, null) + [
            'form' => $form, 'unit' => null, 'mother' => $mother, 'formKey' => (string) Str::uuid(), 'today' => LivestockSettings::today(),
            // What stands in the asset register and is not here yet.
            'assets' => Asset::query()->active()->ofType(LivestockUnit::ASSET_TYPES[$form])->whereNotIn('id', LivestockUnit::query()->select('asset_id'))->orderBy('name')->get()->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => $a->label()])->all(),
        ]);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $data = $request->details();
            $by = (string) $request->user()->getKey();
            $business = $this->business();
            $unit = Photos::with($request->file('photo'), (string) $business->getKey(), fn (?string $path) => DB::transaction(function () use ($business, $data, $by, $path) {
                $unit = Units::create($business, $data + ['photo_path' => $path], $by);

                if ($unit->form === LivestockUnit::GROUP && (int) ($data['heads'] ?? 0) > 0) {
                    Batches::open($unit, ['form_key' => $data['form_key'], 'title' => (string) __('livestock.first_batch', [], 'bn'), 'starts_on' => $data['got_on'], 'breed' => $data['breed'] ?? null, 'age_days' => $data['age_days'] ?? null, 'why' => $data['got'], 'rows' => [['heads' => $data['heads']]]], $by);
                }

                return $unit;
            }));

            // A pond, and a group without a number, goes on to its first fish or birds.
            $more = ! $unit->isAnimal() && blank($data['heads'] ?? null);

            return redirect()->route($more ? 'panel.livestock.batches.create' : 'panel.livestock.show', $unit)->with('success', __('livestock.done.created', ['name' => $unit->asset->name]));
        });
    }

    public function show(LivestockUnit $unit): View
    {
        $unit->load(['asset.ownerParty', 'mother.asset', 'children.asset', 'creator:id,name']);
        $id = (string) $unit->getKey();
        $batches = $unit->batches()->with('operation')->get()->sortByDesc(fn (LivestockBatch $b) => ($b->isRunning() ? '1' : '0').$b->operation->starts_on->toDateString())->values();
        $costs = Access::allows('agri.livestock.profit.view') ? UnitFigures::costs($this->business(), [$unit], $batches) : null;

        return view('livestock::units.show', [
            'unit' => $unit, 'heads' => Heads::of($unit), 'batches' => $batches, 'batchHeads' => Heads::many('livestock_batch_id', $batches->map(fn ($b) => (string) $b->getKey())->all()), 'figures' => UnitFigures::many([$id]),
            'waiting' => Records::waiting($unit), 'next' => $unit->isAnimal() ? Care::next('livestock_unit_id', [$id]) : collect(), 'weights' => $unit->isAnimal() ? UnitFigures::weights($unit) : [],
            'records' => $unit->records()->with(['batchKind', 'batch.operation'])->limit((int) LivestockSettings::get('last_records'))->get(), 'costs' => $costs,
            'kinds' => $unit->asset->isActive() ? Records::kindsFor($unit) : [], 'mayRemove' => $unit->isAnimal() && $unit->asset->isActive() && $unit->records()->standing()->where('kind', '!=', 'in')->doesntExist(),
        ]);
    }

    public function edit(LivestockUnit $unit): View
    {
        $unit->load('asset');

        return view('livestock::units.edit', $this->pickers($unit->form, $unit) + ['form' => $unit->form, 'unit' => $unit, 'mother' => null]);
    }

    public function update(UnitRequest $request, LivestockUnit $unit): RedirectResponse
    {
        return $this->doing(function () use ($request, $unit) {
            $old = $unit->photo_path;
            $photo = $request->file('photo');
            Photos::with($photo, (string) $unit->business_id, fn (?string $path) => Units::update($unit, $request->details() + ($path !== null ? ['photo_path' => $path] : [])));
            $photo === null || Photos::remove($old);

            return redirect()->route('panel.livestock.show', $unit)->with('success', __('livestock.done.updated'));
        });
    }

    public function remove(ReasonRequest $request, LivestockUnit $unit): RedirectResponse
    {
        return $this->doing(function () use ($request, $unit) {
            $name = $unit->asset->name;
            Units::remove($unit, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.livestock.index')->with('success', __('livestock.done.removed', ['name' => $name]));
        });
    }

    public function photo(LivestockUnit $unit): Response
    {
        return Photos::show($unit);
    }

    /** @return array<string, mixed> */
    private function pickers(string $form, ?LivestockUnit $unit): array
    {
        $kinds = collect(LivestockSettings::kinds($form))->mapWithKeys(fn (string $k) => [$k => (string) __('livestock.kinds.'.$k)])->all();
        $mothers = $form !== LivestockUnit::ANIMAL ? [] : LivestockUnit::query()->where('form', $form)->where(fn ($q) => $q->whereNull('sex')->orWhere('sex', 'female'))->when($unit, fn ($q) => $q->whereKeyNot($unit->getKey()))
            ->join('assets', 'assets.id', '=', 'livestock_units.asset_id')->where(fn ($q) => $q->where('assets.status', Asset::ACTIVE)->when($unit?->mother_unit_id, fn ($w, $id) => $w->orWhere('livestock_units.id', $id)))->orderBy('assets.name')->select('livestock_units.*')->with('asset')->limit(300)->get()
            ->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => $u->label()])->all();

        return ['kinds' => $kinds, 'mothers' => $mothers, 'parties' => $form === LivestockUnit::POND ? $this->parties() : []];
    }
}
