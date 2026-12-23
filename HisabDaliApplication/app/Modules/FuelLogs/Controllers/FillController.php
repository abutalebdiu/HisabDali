<?php

namespace App\Modules\FuelLogs\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Drivers\Models\Driver;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\FuelLogs\Requests\FillRequest;
use App\Modules\FuelLogs\Requests\UndoFillRequest;
use App\Modules\FuelLogs\Support\Fills;
use App\Modules\FuelLogs\Support\FuelException;
use App\Modules\FuelLogs\Support\FuelSettings;
use App\Modules\FuelLogs\Support\FuelTrips;
use App\Modules\FuelLogs\Support\FuelWatch;
use App\Modules\FuelLogs\Support\Rounds;
use App\Modules\FuelLogs\Support\WrittenCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\LotException;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\Stores;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\TripException;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M40.02 Writing a fill of a vehicle, its page, naming the expense of it, taking it back. Added by hand (batch 25). */
class FillController extends Controller
{
    /** Money or stock goes back only with this, as for an expense. */
    public const MONEY_KEY = 'core.ledger.expense.reverse';

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $all = Vehicles::query($business)->orderBy('name')->orderBy('code')->get();
        $wanted = old('asset_id', $request->query('asset'));
        $vehicle = is_string($wanted) ? $all->firstWhere('id', $wanted) : null;
        // Somebody with one vehicle is not asked which.
        $vehicle ??= $all->count() === 1 ? $all->first() : null;

        if ($vehicle === null) {
            return view('fuel_logs::fills.pick', ['vehicles' => $all, 'trip' => $request->query('trip')]);
        }

        // From the page of a trip: what was written there is offered, not typed again.
        $trip = is_string($request->query('trip')) && Str::isUuid($request->query('trip')) ? Trip::query()->where('asset_id', $vehicle->getKey())->find($request->query('trip')) : null;
        $now = CarbonImmutable::now('Asia/Dhaka');
        $day = $trip !== null ? min($now->toDateString(), ($trip->to_on ?? $trip->from_on)->toDateString()) : $now->toDateString();
        $lines = WrittenCosts::near($business, $vehicle, $day)->take((int) FuelSettings::get('link_shown'));
        $line = is_string($request->query('line')) ? $lines->firstWhere('id', $request->query('line')) : ($trip !== null ? $lines->firstWhere('operation_id', (string) $trip->getKey()) : null);
        $last = FuelFill::query()->standing()->where('asset_id', $vehicle->getKey())->with('party')->orderByDesc('filled_at')->orderByDesc('created_at')->first();
        $typed = $trip?->fuel_litres !== null && FuelTrips::sums((string) $trip->getKey())['count'] === 0 ? $trip->fuel_litres : null;
        $stock = FillRequest::takesStock();
        $pays = MoneyAccounts::options();

        return view('fuel_logs::fills.create', [
            'vehicle' => $vehicle, 'many' => $all->count() > 1, 'meter' => Readings::of($vehicle)['km'] ?? null, 'last' => $last, 'kind' => $last?->kind ?? FuelSettings::kindOf($vehicle), 'rates' => Fills::lastRates($business), 'day' => $day, 'now' => $now, 'trip' => $trip,
            'trips' => FuelTrips::options($vehicle), 'lines' => $lines, 'line' => $line, 'litres' => $typed, 'items' => $stock ? $this->items($business) : [], 'stores' => $stock ? Stores::options($business, false) : [], 'payments' => $pays,
            'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'parties' => $this->parties(), 'drivers' => Driver::query()->active()->with('party')->get()->mapWithKeys(fn (Driver $d) => [(string) $d->getKey() => $d->displayName()])->sort()->all(),
            'mayPaper' => Access::allows(FillRequest::PAPER_KEY), 'paid' => array_values(array_diff(FuelFill::PAID, $stock ? [] : [FuelFill::STOCK])), 'formKey' => (string) Str::uuid(),
        ]);
    }

    public function store(FillRequest $request): RedirectResponse
    {
        $vehicle = Asset::query()->ofType(Vehicles::TYPE)->findOrFail((string) $request->validated('asset_id'));

        return $this->doing(function () use ($request, $vehicle) {
            $fill = Fills::write($vehicle, $request->details(), (string) $request->user()->getKey());
            $back = redirect()->route('panel.fuel_logs.show', $fill);

            if ($fill->wasRecentlyCreated && $request->hasFile('paper')) {
                try {
                    Fills::bill($fill, $request->file('paper'));
                } catch (\Throwable $e) {
                    // The fill is written; only the picture is missing.
                    $e instanceof FuelException || report($e);
                    $back->with('error', __('fuel_logs.errors.'.($e instanceof FuelException ? $e->reason : 'paper')));
                }
            }

            return $back->with('success', __('fuel_logs.done.created', ['qty' => FuelSettings::qty($fill->qty, $fill->kind), 'vehicle' => Vehicles::label($vehicle)]));
        });
    }

    public function show(FuelFill $fill): View
    {
        $fill->load(['asset', 'voucher', 'party', 'driver.party', 'item', 'document', 'creator:id,name', 'checker:id,name', 'undoer:id,name']);
        $business = CurrentBusiness::get();
        $about = [];
        $round = null;

        if (! $fill->isUndone()) {
            $day = $fill->filled_on->toDateString();
            $fills = Rounds::fills([(string) $fill->asset_id], $day, $day);
            $rounds = Rounds::of($fills);
            $about = FuelWatch::of($business, $fills, $rounds)[(string) $fill->getKey()] ?? [];
            $round = collect($rounds)->firstWhere('fill_id', (string) $fill->getKey());
        }

        return view('fuel_logs::fills.show', [
            'fill' => $fill, 'name' => Vehicles::label($fill->asset), 'about' => $about, 'round' => $round, 'mayUndo' => ! $fill->isUndone() && $this->mayUndo($fill), 'for' => $fill->operation_id === null ? null : FuelTrips::names([(string) $fill->operation_id])[(string) $fill->operation_id] ?? null,
            'lines' => $fill->mayLink() && Access::allows('transport.fleet.fuel.create') ? WrittenCosts::near($business, $fill->asset, $fill->filled_on->toDateString())->take((int) FuelSettings::get('link_shown')) : collect(),
        ]);
    }

    public function link(Request $request, FuelFill $fill): RedirectResponse
    {
        $line = (string) $request->validate(['voucher_line_id' => ['required', 'uuid']], attributes: (array) __('fuel_logs.fields'))['voucher_line_id'];

        return $this->doing(function () use ($request, $fill, $line) {
            Fills::link($fill->load('asset'), $line, (string) $request->user()->getKey());

            return redirect()->route('panel.fuel_logs.show', $fill)->with('success', __('fuel_logs.done.linked'));
        });
    }

    public function checked(Request $request, FuelFill $fill): RedirectResponse
    {
        Fills::checked($fill->load('asset'), (string) $request->user()->getKey());

        return back(fallback: route('panel.fuel_logs.show', $fill))->with('success', __('fuel_logs.done.checked'));
    }

    public function undo(UndoFillRequest $request, FuelFill $fill): RedirectResponse
    {
        if ($fill->voucher_own && $fill->voucher?->isPosted() && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        abort_unless($this->mayUndo($fill), 403);

        return $this->doing(function () use ($request, $fill) {
            Fills::undo($fill->load('asset'), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.fuel_logs.show', $fill)->with('success', __('fuel_logs.done.undone'));
        });
    }

    private function mayUndo(FuelFill $fill): bool
    {
        return Access::allows('transport.fleet.fuel.reverse') && (! $fill->voucher_own || Access::allows(self::MONEY_KEY));
    }

    /** Items kept in litres, those that are there first. @return array<string, string> */
    private function items(Business $business): array
    {
        $held = DB::table('stock_balances')->where('business_id', $business->getKey())->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as qty')->pluck('qty', 'item_id');

        return Item::query()->with(['baseUnit', 'packUnit'])->where('track_stock', true)->where('item_type', '!=', 'service')->where('status', Item::ACTIVE)->whereHas('baseUnit', fn ($u) => $u->where('key', 'litre'))->orderBy('name')->limit((int) FuelSettings::get('items_max'))->get()
            ->sortBy(fn (Item $i) => (float) ($held[$i->getKey()] ?? 0) > 0 ? 0 : 1)->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => __('fuel_logs.item_held', ['item' => $i->name, 'qty' => StockQty::text($i, $held[$i->getKey()] ?? 0, $business)])])->all();
    }

    /** Parties, the pumps used before first. @return array<string, string> */
    private function parties(): array
    {
        $pumps = FuelFill::query()->standing()->whereNotNull('party_id')->groupBy('party_id')->selectRaw('party_id, count(*) as n')->pluck('n', 'party_id');

        return Party::query()->where('status', Party::ACTIVE)->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])->sortByDesc(fn (Party $p) => (int) ($pumps[$p->getKey()] ?? 0))
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }

    private function doing(Closure $do): RedirectResponse
    {
        $keep = request()->except('paper');

        try {
            return $do();
        } catch (FuelException|AssetCareException|TripException $e) {
            return back()->withInput($keep)->withErrors([$e->field => $e->userMessage()]);
        } catch (LotException $e) {
            return back()->withInput($keep)->withErrors(['item_id' => $e->userMessage()]);
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput($keep)->with('error', $message);
        }
    }
}
