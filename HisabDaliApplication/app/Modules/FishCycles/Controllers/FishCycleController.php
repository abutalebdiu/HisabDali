<?php

namespace App\Modules\FishCycles\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\FishCycles\Models\FishMove;
use App\Modules\FishCycles\Models\FishStocking;
use App\Modules\FishCycles\Requests\FishCycleRequest;
use App\Modules\FishCycles\Requests\MoveRequest;
use App\Modules\FishCycles\Requests\StockRequest;
use App\Modules\FishCycles\Support\CycleCards;
use App\Modules\FishCycles\Support\Cycles;
use App\Modules\FishCycles\Support\CycleSettings;
use App\Modules\FishCycles\Support\Moves;
use App\Modules\FishPonds\Controllers\FishPages;
use App\Modules\FishPonds\Support\Ponds;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Requests\ReasonRequest;
use App\Modules\Livestock\Support\Batches;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * M85.02 The cycles of a fish farm: the list, stocking a pond, the page of a
 * cycle, more fish, moving fish, the end and opening again. Written by hand
 * on the way of PoultryFlocks (batch 47): one form writes the pond, the
 * cycle, the fish and their price, and nothing is deleted.
 */
class FishCycleController extends Controller
{
    use FishPages;

    /** Fields of the engines that stand under another name on these forms. */
    private const FIELDS = ['size_unit' => 'pond_size', 'done_on' => 'starts_on', 'kind_name' => 'rows', 'heads' => 'rows', 'lines.0.amount' => 'amount', 'counted' => 'rows', 'lines' => 'rows'];

    public function index(): View
    {
        [$running, $done] = Cycles::all($this->business())->partition(fn (LivestockBatch $b) => $b->isRunning());
        $done = $done->sortByDesc(fn (LivestockBatch $b) => (string) $b->operation->ends_on?->toDateString())->take((int) CycleSettings::get('finished_shown'))->values();
        $running = $running->sortBy(fn (LivestockBatch $b) => $b->unit->asset->name, SORT_NATURAL)->values();

        return view('fish_cycles::fish_cycles.index', ['running' => $running, 'done' => $done, 'cards' => CycleCards::of($running->concat($done))]);
    }

    public function create(Request $request): View
    {
        $business = $this->business();
        $busy = Cycles::running($business)->pluck('livestock_unit_id')->map(strval(...))->flip();
        $ponds = Ponds::all($business)->reject(fn (LivestockUnit $u) => isset($busy[(string) $u->getKey()]));
        $pond = $request->query('pond');
        $origin = $request->query('origin');

        return view('fish_cycles::fish_cycles.create', $this->fishForm($origin) + ['ponds' => $ponds->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => Ponds::name($u)])->all(), 'pond' => is_string($pond) ? $pond : null, 'anyBusy' => $busy->isNotEmpty(), 'seesMoney' => Access::allows('agri.livestock.profit.view')]);
    }

    public function store(FishCycleRequest $request): RedirectResponse
    {
        return $this->doing(function () use ($request) {
            $batch = Cycles::start($this->business(), $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $batch)->with('success', __('fish_cycles.done.new'));
        }, ['name' => 'pond', 'title' => 'starts_on'] + self::FIELDS);
    }

    public function show(string $cycle): View
    {
        $business = $this->business();
        $batch = Cycles::find($business, $cycle);
        $id = (string) $batch->getKey();
        $runs = $batch->isRunning();
        $stockings = FishStocking::query()->standing()->where('livestock_batch_id', $id)->with(['rows', 'trade'])->orderByDesc('done_on')->orderByDesc('created_at')->get();

        return view('fish_cycles::fish_cycles.show', [
            'batch' => $batch, 'cycle' => $batch->cycle, 'card' => CycleCards::of(collect([$batch]))[$id], 'feed' => CycleCards::feed($batch), 'moved' => CycleCards::moved($batch), 'caught' => CycleCards::caught($business, [$id])[$id] ?? null,
            'stockings' => $stockings, 'moves' => FishMove::query()->standing()->where(fn ($q) => $q->where('from_batch_id', $id)->orWhere('to_batch_id', $id))->with(['rows', 'from.unit.asset', 'from.operation', 'to.unit.asset', 'to.operation'])->orderByDesc('done_on')->get(),
            // Bought without a price: it can be written later.
            'unpriced' => $runs && Access::allows('agri.livestock.money.create') && $stockings->filter(fn (FishStocking $s) => $s->origin === FishStocking::BOUGHT && ($s->trade === null || $s->trade->isUndone()))->count() > Cycles::pricedLater($batch),
            'waiting' => Records::waiting($batch->unit, $batch), 'deaths' => $runs ? Records::manyDeaths($batch) : null, 'days' => CycleCards::days($batch), 'today' => CycleSettings::today(),
            'may' => ['manage' => Access::allows('agri.livestock.unit.manage'), 'write' => Access::allows('agri.livestock.record.create'), 'sell' => Access::allows('agri.livestock.money.create'), 'money' => Access::allows('agri.livestock.profit.view'), 'back' => Access::allows('agri.livestock.money.reverse')],
        ]);
    }

    public function edit(string $cycle): View
    {
        $batch = Cycles::find($this->business(), $cycle);

        return view('fish_cycles::fish_cycles.edit', ['batch' => $batch, 'cycle' => $batch->cycle, 'seesMoney' => Access::allows('agri.livestock.profit.view')]);
    }

    public function update(FishCycleRequest $request, string $cycle): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle) {
            $batch = Cycles::find($this->business(), $cycle);
            Cycles::update($batch, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $batch)->with('success', __('fish_cycles.done.updated'));
        });
    }

    /** More fish into a cycle that runs. */
    public function more(Request $request, string $cycle): View|RedirectResponse
    {
        $batch = Cycles::find($this->business(), $cycle);

        return $this->over($batch) ?? view('fish_cycles::fish_cycles.stock', $this->fishForm($request->query('origin')) + ['batch' => $batch]);
    }

    public function stock(StockRequest $request, string $cycle): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle) {
            $batch = Cycles::find($this->business(), $cycle);
            Cycles::stock($batch, $request->details(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $batch)->with('success', __('fish_cycles.done.stocked'));
        }, ['done_on' => 'done_on'] + self::FIELDS);
    }

    public function unstock(ReasonRequest $request, string $cycle, string $stocking): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle, $stocking) {
            $batch = Cycles::find($this->business(), $cycle);
            $row = FishStocking::query()->where('livestock_batch_id', $batch->getKey())->findOrFail($stocking);
            // Money goes back with it: that needs the key for it.
            $row->trade === null || $row->trade->isUndone() || abort_unless(Access::allows('agri.livestock.money.reverse'), 403);
            Cycles::unstock($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $batch)->with('success', __('fish_cycles.done.unstocked'));
        });
    }

    public function moving(string $cycle): View|RedirectResponse
    {
        $batch = Cycles::find($this->business(), $cycle);
        $running = Cycles::running($this->business())->keyBy(fn (LivestockBatch $b) => (string) $b->livestock_unit_id);
        $ponds = Ponds::all($this->business())->reject(fn (LivestockUnit $u) => (string) $u->getKey() === (string) $batch->livestock_unit_id)->mapWithKeys(fn (LivestockUnit $u) => [(string) $u->getKey() => isset($running[(string) $u->getKey()]) ? Cycles::name($running[(string) $u->getKey()]) : __('fish_cycles.move.empty_pond', ['pond' => Ponds::name($u)])])->all();

        return $this->over($batch) ?? view('fish_cycles::fish_cycles.move', ['batch' => $batch, 'card' => CycleCards::of(collect([$batch]))[(string) $batch->getKey()], 'ponds' => $ponds, 'waiting' => Records::waiting($batch->unit, $batch), 'today' => CycleSettings::today(), 'formKey' => (string) Str::uuid()]);
    }

    public function move(MoveRequest $request, string $cycle): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle) {
            $move = Moves::write(Cycles::find($this->business(), $cycle), $request->validated(), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $move->to_batch_id)->with('success', __('fish_cycles.done.moved'));
        }, ['heads' => 'rows', 'kind_id' => 'rows', 'batch' => 'to_unit_id']);
    }

    public function unmove(ReasonRequest $request, string $cycle, string $move): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle, $move) {
            $batch = Cycles::find($this->business(), $cycle);
            $row = FishMove::query()->where(fn ($q) => $q->where('from_batch_id', $batch->getKey())->orWhere('to_batch_id', $batch->getKey()))->findOrFail($move);
            Moves::undo($row, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $row->from_batch_id)->with('success', __('fish_cycles.done.unmoved'));
        });
    }

    public function finish(string $cycle): View|RedirectResponse
    {
        $batch = Cycles::find($this->business(), $cycle);

        return $this->over($batch) ?? view('fish_cycles::fish_cycles.finish', ['batch' => $batch, 'heads' => Heads::of($batch), 'maySell' => Access::allows('agri.livestock.money.create'), 'today' => CycleSettings::today()]);
    }

    public function close(Request $request, string $cycle): RedirectResponse
    {
        $request->merge(['on' => is_string($request->input('on')) ? trim((string) BanglaInput::digits($request->input('on'))) : null, 'dead' => BanglaInput::number($request->input('dead')), 'left_reason' => BanglaInput::text($request->input('left_reason'))]);
        $v = $request->validate(['on' => ['required', ...FieldRules::businessDate()], 'dead' => ['nullable', ...FieldRules::count(0)], 'left_reason' => ['nullable', 'min:3', ...FieldRules::shortText(200)]], attributes: (array) __('fish_cycles.fields'));

        return $this->doing(function () use ($request, $cycle, $v) {
            $batch = Cycles::find($this->business(), $cycle);
            Cycles::finish($batch, (string) $v['on'], $v, (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $batch)->with('success', __('fish_cycles.done.finished'));
        }, ['done_on' => 'on', 'heads' => 'dead']);
    }

    public function reopen(ReasonRequest $request, string $cycle): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle) {
            $batch = Cycles::find($this->business(), $cycle);
            Batches::reopen($batch, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.show', $batch)->with('success', __('fish_cycles.done.reopened'));
        });
    }

    /** Opened by mistake. */
    public function cancel(ReasonRequest $request, string $cycle): RedirectResponse
    {
        return $this->doing(function () use ($request, $cycle) {
            $batch = Cycles::find($this->business(), $cycle);
            FishStocking::query()->standing()->where('livestock_batch_id', $batch->getKey())->whereHas('trade', fn ($q) => $q->whereNull('undone_at'))->exists() && abort_unless(Access::allows('agri.livestock.money.reverse'), 403);
            Cycles::cancel($batch, (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fish_cycles.index')->with('success', __('fish_cycles.done.cancelled'));
        });
    }

    // ------------------------------------------------------------------ steps

    /** What the rows of fish and their price need on a form. @return array<string, mixed> */
    private function fishForm(mixed $origin): array
    {
        $business = $this->business();
        $lots = Access::allows('agri.fishery.hatchery.view') ? Cycles::lots($business) : [];
        $pays = MoneyAccounts::options();
        $said = old('origin', $origin);

        return [
            'origin' => in_array($said, FishStocking::ORIGINS, true) ? $said : FishStocking::BOUGHT, 'lots' => $lots, 'mayBuy' => FishCycleRequest::mayBuy(), 'mayParty' => Access::allows('core.party.party.create'),
            'parties' => FishCycleRequest::mayBuy() ? $this->parties() : [], 'payments' => $pays, 'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'today' => CycleSettings::today(), 'formKey' => (string) Str::uuid(),
            'names' => (array) __('fish_cycles.fish'), 'shown' => (int) CycleSettings::get('rows'), 'most' => (int) CycleSettings::get('rows_max'),
        ];
    }

    private function over(LivestockBatch $batch): ?RedirectResponse
    {
        return $batch->isRunning() ? null : redirect()->route('panel.fish_cycles.show', $batch)->with('error', __('fish_cycles.errors.over'));
    }
}
