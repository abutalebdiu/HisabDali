<?php

namespace App\Modules\VehicleCosts\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Items\Models\Item;
use App\Modules\Lots\Support\LotException;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\StockQty;
use App\Modules\Stock\Support\Stores;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Requests\UndoJobRequest;
use App\Modules\VehicleCosts\Requests\VehicleJobRequest;
use App\Modules\VehicleCosts\Support\Parts;
use App\Modules\VehicleCosts\Support\VehicleCostException;
use App\Modules\VehicleCosts\Support\VehicleCostSettings;
use App\Modules\VehicleCosts\Support\VehicleJobs;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** M37.05 Writing a repair of a vehicle, its page, taking it back. Added by hand (batch 24). */
class VehicleJobController extends Controller
{
    /** Money or stock goes back only with this, as for an expense. */
    public const UNDO_KEY = 'core.ledger.expense.reverse';

    public function create(Request $request): View
    {
        $business = CurrentBusiness::get();
        $all = Vehicles::query($business)->orderBy('name')->orderBy('code')->get();
        $wanted = old('asset_id', $request->query('asset'));
        $vehicle = is_string($wanted) ? $all->firstWhere('id', $wanted) : null;
        // Somebody with one vehicle is not asked which.
        $vehicle ??= $all->count() === 1 ? $all->first() : null;

        if ($vehicle === null) {
            return view('vehicle_costs::jobs.pick', ['vehicles' => $all]);
        }

        $stock = VehicleJobRequest::takesStock();
        $stores = $stock ? Stores::options($business, false) : [];
        $pays = MoneyAccounts::options();

        return view('vehicle_costs::jobs.create', [
            'vehicle' => $vehicle, 'many' => $all->count() > 1, 'meter' => Readings::of($vehicle)['km'] ?? null, 'parties' => $this->parties(), 'mayParty' => Access::allows(VehicleJobRequest::PARTY_KEY), 'mayPaper' => Access::allows(VehicleJobRequest::PAPER_KEY),
            'services' => Access::allows(VehicleJobRequest::SERVICE_KEY) ? AssetService::query()->active()->where('asset_id', $vehicle->getKey())->orderBy('name')->get() : collect(), 'service' => $request->query('service'),
            'names' => Parts::names($business), 'items' => $stock ? $this->items($business) : [], 'stores' => $stores, 'payments' => $pays,
            'payment' => Account::query()->pickable()->where('code', '1010')->value('id') ?? array_key_first($pays), 'formKey' => (string) Str::uuid(),
            'rows' => ['bought' => (int) VehicleCostSettings::get('part_rows'), 'stock' => (int) VehicleCostSettings::get('stock_rows'), 'open' => (int) VehicleCostSettings::get('open_rows')],
        ]);
    }

    public function store(VehicleJobRequest $request): RedirectResponse
    {
        $vehicle = Asset::query()->ofType(Vehicles::TYPE)->findOrFail((string) $request->validated('asset_id'));

        return $this->doing(function () use ($request, $vehicle) {
            $job = VehicleJobs::write($vehicle, $request->details(), (string) $request->user()->getKey());
            $back = redirect()->route('panel.vehicle_costs.jobs.show', $job);

            if ($job->wasRecentlyCreated && $request->hasFile('paper')) {
                try {
                    VehicleJobs::bill($job, $request->file('paper'));
                } catch (\Throwable $e) {
                    // The repair is written; only the picture is missing.
                    $e instanceof VehicleCostException || report($e);
                    $back->with('error', __('vehicle_costs.errors.'.($e instanceof VehicleCostException ? $e->reason : 'paper')));
                }
            }

            return $back->with('success', __('vehicle_costs.done.created', ['vehicle' => Vehicles::label($vehicle)]));
        });
    }

    public function show(VehicleJob $job): View
    {
        $job->load(['lines.item.baseUnit', 'asset', 'party', 'expenseVoucher', 'partsVoucher', 'serviceLog.service', 'document', 'creator:id,name', 'undoer:id,name']);

        return view('vehicle_costs::jobs.show', ['job' => $job, 'mayUndo' => ! $job->isUndone() && $this->mayUndo($job), 'kindName' => Vehicles::label($job->asset)]);
    }

    public function undo(UndoJobRequest $request, VehicleJob $job): RedirectResponse
    {
        if ($job->hasVouchers() && ($no = VoucherAccess::stopTakeBack()) !== null) {
            return $no;
        }

        abort_unless($this->mayUndo($job), 403);

        return $this->doing(function () use ($request, $job) {
            VehicleJobs::undo($job->load(['asset', 'expenseVoucher', 'partsVoucher', 'serviceLog']), (string) $request->validated('reason'), (string) $request->user()->getKey());

            return redirect()->route('panel.vehicle_costs.jobs.show', $job)->with('success', __('vehicle_costs.done.undone'));
        });
    }

    private function mayUndo(VehicleJob $job): bool
    {
        return Access::allows('transport.vehicle.cost.manage') && (! $job->hasVouchers() || Access::allows(self::UNDO_KEY));
    }

    /** Items of the own stock with what is there, those that are there first. @return array<string, string> */
    private function items(Business $business): array
    {
        $held = DB::table('stock_balances')->where('business_id', $business->getKey())->groupBy('item_id')->selectRaw('item_id, sum(qty_base) as qty')->pluck('qty', 'item_id');

        return Item::query()->with(['baseUnit', 'packUnit'])->where('track_stock', true)->where('item_type', '!=', 'service')->where('status', Item::ACTIVE)->orderBy('name')->limit((int) VehicleCostSettings::get('items_max'))->get()
            ->reject(fn (Item $i) => StockAccounts::kindOf($i) === 'produce')->sortBy(fn (Item $i) => (float) ($held[$i->getKey()] ?? 0) > 0 ? 0 : 1)
            ->mapWithKeys(fn (Item $i) => [(string) $i->getKey() => __('vehicle_costs.item_held', ['item' => $i->name, 'qty' => StockQty::text($i, $held[$i->getKey()] ?? 0, $business)])])->all();
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->where('status', Party::ACTIVE)->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }

    private function doing(Closure $do): RedirectResponse
    {
        $keep = request()->except('paper');

        try {
            return $do();
        } catch (VehicleCostException|AssetCareException $e) {
            return back()->withInput($keep)->withErrors([$e->field => $e->userMessage()]);
        } catch (LotException $e) {
            return back()->withInput($keep)->withErrors(['stock' => $e->userMessage()]);
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput($keep)->with('error', $message);
        }
    }
}
