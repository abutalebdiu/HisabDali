<?php

namespace App\Modules\FuelLogs\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Drivers\Models\Driver;
use App\Modules\FuelLogs\Models\FuelFill;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Trips\Models\Trip;
use App\Modules\Trips\Support\Trips;
use App\Modules\Trips\Support\TripSettings;
use App\Modules\VehicleCosts\Support\Parts;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M40.02 The only writer of fuel_fills. How the cost of a fill gets into the
 * books, always once:
 *
 *  - now, credit: an expense voucher on the fuel heading with the vehicle
 *    and the trip (paid, or owed to the pump on 2010);
 *  - stock: a vehicle_fuel voucher out of the own stock;
 *  - road, driver: nothing is written. Road money becomes a cost when it is
 *    settled on the trip (RoadMoney) or as an advance (PettyCash); what the
 *    driver pays himself is no cost of the business. link() names that
 *    voucher later;
 *  - written: the line of an expense that is there already.
 *
 * A new cost that looks like one that is there is asked about first
 * (WrittenCosts::twin). undo() takes the fill, its own voucher and its km
 * back together; a voucher named by it stays. Lock order: the trip, the
 * vehicle, the fill, the voucher. Added by hand (batch 25).
 */
final class Fills
{
    /**
     * $data: form_key, at (CarbonImmutable in Dhaka), kind, qty, rate, amount
     * (thousandths and paisa, or null), is_full, missed_before, meter_broken,
     * value (km), driver_id (auto, none, id), operation_id (auto, none, id),
     * paid_by, payment_account_id, party_id, pump_name, item_id,
     * stock_location_id, voucher_line_id, note, confirm (it is another one).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FuelException and those of AssetCare, Vouchers, Stock and Trips
     */
    public static function write(Asset $vehicle, array $data, ?string $userId): FuelFill
    {
        return DB::transaction(function () use ($vehicle, $data, $userId) {
            $business = Business::query()->findOrFail($vehicle->business_id);
            $paid = (string) $data['paid_by'];
            /** @var CarbonImmutable $at */
            $at = $data['at'];
            $day = $at->toDateString();
            $costs = ! in_array($paid, FuelFill::ELSEWHERE, true);
            $for = FuelTrips::find($vehicle, (string) ($data['operation_id'] ?? 'auto'), $day, $costs);

            if ($for instanceof Trip) {
                Trips::lock($for);
            }

            $asset = Readings::lock($vehicle);
            $again = FuelFill::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }
            if ($asset->asset_type !== Vehicles::TYPE) {
                throw new FuelException('vehicle', [], 'asset_id');
            }
            if (! $asset->isActive()) {
                throw new FuelException('closed', ['vehicle' => Vehicles::label($asset)], 'filled_on');
            }
            if ($at->greaterThan(CarbonImmutable::now('Asia/Dhaka')->addMinutes(5))) {
                throw new FuelException('future', [], 'filled_time');
            }

            $kind = (string) $data['kind'];
            $line = $paid === FuelFill::WRITTEN ? WrittenCosts::take($business, $asset, $day, (string) ($data['voucher_line_id'] ?? '')) : null;
            $sum = match (true) {
                $paid === FuelFill::STOCK => ($data['qty'] ?? 0) > 0 ? ['qty' => (int) $data['qty'], 'rate' => 0, 'amount' => 0] : throw new FuelException('qty', [], 'qty'),
                // Without a sum of its own it is all that is left of that expense.
                $line !== null => FuelSum::of($data['qty'] ?? null, $data['rate'] ?? null, $data['amount'] ?? (isset($data['qty'], $data['rate']) ? null : $line->left)),
                default => FuelSum::of($data['qty'] ?? null, $data['rate'] ?? null, $data['amount'] ?? null, self::lastRate($business, $kind), $paid === FuelFill::DRIVER),
            };

            if ($sum['qty'] > (int) FuelSettings::get('qty_max') * 1000) {
                throw new FuelException('too_much', [], 'qty');
            }
            if ($line !== null && $sum['amount'] > $line->left) {
                throw new FuelException('line_less', ['left' => Money::show($line->left)], 'amount');
            }

            $qty = Num::format($sum['qty'], Num::QTY);

            if (! ($data['confirm'] ?? false) && ($twin = WrittenCosts::twin($business, $asset, $day, $kind, $qty, $sum['amount'], in_array($paid, [FuelFill::NOW, FuelFill::CREDIT], true))) !== null) {
                throw new FuelException('maybe_double', ['what' => $twin], 'confirm');
            }

            $party = self::pump($business, $data, $paid);
            $driver = self::driver($asset, (string) ($data['driver_id'] ?? 'auto'), $at, $for);
            $reading = self::reading($asset, $data, $at, $userId);
            $fill = new FuelFill;
            $fill->forceFill([
                'business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'form_key' => $data['form_key'], 'filled_on' => $day, 'filled_at' => $at->utc(), 'kind' => $kind, 'tank' => FuelSettings::tankOf($kind),
                'qty' => $qty, 'rate_paisa' => $sum['rate'], 'amount_paisa' => $sum['amount'], 'is_full' => (bool) $data['is_full'], 'missed_before' => (bool) ($data['missed_before'] ?? false), 'meter_broken' => $reading === null, 'value' => $reading?->value,
                'asset_reading_id' => $reading?->getKey(), 'driver_id' => $driver, 'operation_id' => $for?->getKey() ?? $line?->operation_id, 'paid_by' => $paid, 'party_id' => $party, 'pump_name' => $name = $party === null ? self::name($data) : null,
                'pump_key' => $name === null ? null : mb_substr(Parts::key($name), 0, 100), 'note' => $data['note'] ?? null, 'created_by' => $userId,
            ]);

            if ($line !== null) {
                $fill->forceFill(['voucher_id' => $line->voucher_id, 'voucher_line_id' => $line->id, 'voucher_whole' => $line->whole]);
            } elseif ($costs) {
                $voucher = $paid === FuelFill::STOCK ? self::fromStock($business, $asset, $fill, $data, $userId) : self::expense($business, $asset, $fill, $data, $userId);
                $fill->forceFill(['voucher_id' => $voucher->getKey(), 'voucher_own' => true, 'voucher_whole' => true]);
            }

            $fill->save();
            $fill->setRelation('asset', $asset)->load('voucher');
            Audit::record('transport.fleet.fuel.created', $fill, summary: self::said('created', $fill),
                meta: array_filter(['day' => $day, 'qty' => $qty, 'amount_paisa' => $fill->amount_paisa, 'paid_by' => $paid, 'voucher' => $fill->voucher?->number]), business: $business);

            return $fill;
        });
    }

    /** It was written wrongly: its own voucher and its km go back; an expense it only named stays. @throws FuelException undone, and those of Vouchers */
    public static function undo(FuelFill $fill, string $reason, ?string $userId): void
    {
        self::held($fill, function (FuelFill $row, Asset $asset) use ($reason, $userId) {
            if ($row->isUndone()) {
                throw new FuelException('undone', [], 'reason');
            }

            // First the mark: FuelKeeper lets the voucher go only of a fill that is undone.
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => $reason])->save();

            if ($row->voucher_own && $row->voucher !== null && $row->voucher->status === Voucher::POSTED) {
                Vouchers::reverse($row->voucher, $reason, $userId);
            }

            $reading = $row->asset_reading_id === null ? null : AssetReading::withoutGlobalScope('business')->find($row->asset_reading_id);

            if ($reading !== null && $reading->cancelled_at === null) {
                Readings::cancel($reading->setRelation('asset', $asset), $reason, $userId, true);
            }

            Audit::record('transport.fleet.fuel.undone', $row, summary: self::said('undone', $row), meta: array_filter(['reason' => $reason, 'voucher' => $row->voucher_own ? $row->voucher?->number : null]), business: (string) $row->business_id);
        });
    }

    /**
     * The cost of road money (or of what the driver was paid back) is in the
     * books now: this line of it.
     *
     * @throws FuelException linked, line, line_less
     */
    public static function link(FuelFill $fill, string $lineId, ?string $userId): void
    {
        self::held($fill, function (FuelFill $row, Asset $asset) use ($lineId) {
            if (! $row->mayLink()) {
                throw new FuelException('linked', [], 'voucher_line_id');
            }

            // It named something that was taken back since: that hold is given up first.
            $row->forceFill(['voucher_id' => null, 'voucher_line_id' => null, 'voucher_whole' => false])->save();
            $line = WrittenCosts::take(Business::query()->findOrFail($row->business_id), $asset, $row->filled_on->toDateString(), $lineId);

            if ($row->amount_paisa > $line->left) {
                throw new FuelException('line_less', ['left' => Money::show($line->left)], 'voucher_line_id');
            }
            if ($row->amount_paisa === 0) {
                $row->forceFill(['amount_paisa' => $line->left, 'rate_paisa' => Num::mulDiv($line->left, 1000, Num::parse((string) $row->getRawOriginal('qty'), Num::QTY))]);
            }

            $row->forceFill(['voucher_id' => $line->voucher_id, 'voucher_line_id' => $line->id, 'voucher_whole' => $line->whole, 'operation_id' => $row->operation_id ?? $line->operation_id])->save();
            Audit::record('transport.fleet.fuel.linked', $row, summary: self::said('linked', $row), meta: ['voucher' => $line->number, 'amount_paisa' => $row->amount_paisa], business: (string) $row->business_id);
        });
    }

    /** Somebody looked at what seemed unusual about it. */
    public static function checked(FuelFill $fill, ?string $userId): void
    {
        self::held($fill, function (FuelFill $row) use ($userId) {
            if ($row->checked_at === null && ! $row->isUndone()) {
                $row->forceFill(['checked_at' => now(), 'checked_by' => $userId])->save();
                Audit::record('transport.fleet.fuel.checked', $row, summary: self::said('checked', $row), business: (string) $row->business_id);
            }
        });
    }

    /** The picture of the bill, as a paper of the vehicle (M34.01). After write(): a picture that fails does not undo the fill. */
    public static function bill(FuelFill $fill, UploadedFile $file): void
    {
        $business = Business::query()->findOrFail($fill->business_id);

        if (DocumentStore::wouldOverflow($business, (int) $file->getSize())) {
            throw new FuelException('paper_full', [], 'paper');
        }

        $title = mb_substr(__('fuel_logs.bill_title', ['qty' => FuelSettings::qty($fill->qty, $fill->kind)]), 0, 100);
        $paper = DocumentStore::store($file, $fill->asset, ['kind' => 'other', 'title' => $title, 'taken_on' => $fill->filled_on->toDateString()], $business);
        $fill->forceFill(['document_id' => $paper->getKey()])->save();
    }

    /** What this kind cost the business the last time, in paisa for one; null = never bought. */
    public static function lastRate(Business $business, string $kind): ?int
    {
        return self::lastRates($business)[$kind] ?? null;
    }

    /** @return array<string, int> kind => paisa */
    public static function lastRates(Business $business): array
    {
        return FuelFill::query()->withoutGlobalScope('business')->standing()->where('business_id', $business->getKey())->where('rate_paisa', '>', 0)->where('paid_by', '!=', FuelFill::STOCK)->toBase()
            ->selectRaw('distinct on (kind) kind, rate_paisa')->orderBy('kind')->orderByDesc('filled_at')->orderByDesc('created_at')->pluck('rate_paisa', 'kind')->map(fn ($r) => (int) $r)->all();
    }

    // ------------------------------------------------------------------ steps

    /** The fill with the vehicle and itself held, in that order. */
    private static function held(FuelFill $fill, \Closure $do): void
    {
        DB::transaction(function () use ($fill, $do) {
            $asset = Readings::lock($fill->asset);
            $row = FuelFill::query()->withoutGlobalScope('business')->whereKey($fill->getKey())->lockForUpdate()->with('voucher')->firstOrFail()->setRelation('asset', $asset);
            $do($row, $asset);
            $fill->setRawAttributes($row->getAttributes(), true);
            $fill->unsetRelation('voucher');
        });
    }

    /**
     * The km of the meter, into the readings of the vehicle (M33.03).
     *
     * @param  array<string, mixed>  $data
     */
    private static function reading(Asset $asset, array $data, CarbonImmutable $at, ?string $userId): ?AssetReading
    {
        if (! isset($data['value']) || ($data['meter_broken'] ?? false)) {
            return null;
        }

        $day = $at->toDateString();
        $reading = Readings::write($asset, AssetReading::KM, $day, (float) $data['value'], $userId, 'fuel');
        // Of one day only the readings of other pages may stand in any order; two fills have their time.
        $beside = fn (string $sign, string $worse) => FuelFill::query()->withoutGlobalScope('business')->standing()->where('fuel_fills.asset_id', $asset->getKey())->where('filled_on', $day)->where('filled_at', $sign, $at->utc())
            ->join('asset_readings as r', 'r.id', '=', 'fuel_fills.asset_reading_id')->whereNull('r.cancelled_at')->where('r.total', $worse, $reading->total)->exists();

        if ($beside('<=', '>') || $beside('>', '<')) {
            throw new FuelException('meter_order', [], 'value');
        }

        return $reading;
    }

    private static function driver(Asset $asset, string $choice, CarbonImmutable $at, Trip|Rental|null $for): ?string
    {
        if ($choice === 'none') {
            return null;
        }
        if ($choice === 'auto') {
            return FuelTrips::driverAt($asset, $at, $for);
        }

        return Driver::query()->withoutGlobalScope('business')->where('business_id', $asset->business_id)->whereKey($choice)->exists() ? $choice : throw new FuelException('driver', [], 'driver_id');
    }

    /** @param array<string, mixed> $data */
    private static function name(array $data): ?string
    {
        $name = trim((string) ($data['pump_name'] ?? ''));

        return $name === '' ? null : mb_substr($name, 0, 100);
    }

    /**
     * The pump as a party: chosen, or one who has exactly this name. A new
     * party is only made when it is owed something.
     *
     * @param  array<string, mixed>  $data
     */
    private static function pump(Business $business, array $data, string $paid): ?string
    {
        if ($paid === FuelFill::STOCK) {
            return null;
        }
        if (filled($data['party_id'] ?? null)) {
            return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereKey($data['party_id'])->exists() ? (string) $data['party_id'] : throw new FuelException('party', [], 'party_id');
        }

        $name = self::name($data);

        if ($name !== null) {
            $same = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->with('roles')->get()
                ->first(fn (Party $p) => in_array(Suppliers::ROLE, $p->roleKeys(), true));

            if ($same !== null) {
                return (string) $same->getKey();
            }
        }

        if ($paid !== FuelFill::CREDIT) {
            return null;
        }

        return $name === null ? throw new FuelException('due_party', [], 'party_id') : (string) Suppliers::quickAdd($business, $name)->getKey();
    }

    /** @param array<string, mixed> $data */
    private static function expense(Business $business, Asset $asset, FuelFill $fill, array $data, ?string $userId): Voucher
    {
        $what = __('fuel_logs.voucher_line', ['kind' => __('fuel_logs.kinds.'.$fill->kind, [], 'bn'), 'qty' => Display::quantity((string) $fill->getAttributes()['qty']), 'unit' => __('fuel_logs.units.'.FuelSettings::UNITS[$fill->tank], [], 'bn'), 'rate' => Money::show($fill->rate_paisa)], 'bn');

        return CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $fill->filled_on->toDateString(), 'asset_id' => (string) $asset->getKey(), 'operation_id' => $fill->operation_id, 'party_id' => $fill->party_id,
            'notes' => mb_substr(implode(' · ', array_filter([Vehicles::label($asset), $fill->pump_name])), 0, 500),
            'lines' => [['account_id' => self::heading($business)['id'], 'amount_paisa' => $fill->amount_paisa, 'description' => mb_substr($what, 0, 200)]],
            'payments' => $fill->paid_by === FuelFill::CREDIT ? [] : [['account_id' => (string) ($data['payment_account_id'] ?? '') ?: throw new FuelException('account', [], 'payment_account_id'), 'amount_paisa' => $fill->amount_paisa]],
        ], $userId);
    }

    /** Out of the own stock, at what it cost there; the fill gets its sum from that. @param array<string, mixed> $data */
    private static function fromStock(Business $business, Asset $asset, FuelFill $fill, array $data, ?string $userId): Voucher
    {
        if (FuelSettings::UNITS[$fill->tank] !== 'litre') {
            throw new FuelException('stock_kind', [], 'paid_by');
        }

        $item = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['item_id'] ?? null)->with('baseUnit')->first();

        if ($item === null || $item->item_type === 'service' || ! $item->track_stock || $item->baseUnit?->key !== 'litre') {
            throw new FuelException('item', [], 'item_id');
        }

        $store = StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->active()->whereKey($data['stock_location_id'] ?? null)->value('id') ?? throw new FuelException('store', [], 'stock_location_id');
        StockAccounts::ensureBooks($business);
        $size = Num::parse((string) $fill->getAttributes()['qty'], Num::QTY);
        $cost = OutCosts::preview($business, [['item_id' => (string) $item->getKey(), 'qty_base' => $size]])[0];
        $voucher = Vouchers::create($business, 'vehicle_fuel', [
            'voucher_date' => $fill->filled_on->toDateString(), 'asset_id' => (string) $asset->getKey(), 'operation_id' => $fill->operation_id, 'notes' => mb_substr(Vehicles::label($asset), 0, 500),
        ], [[
            'line_kind' => VoucherLine::ITEM, 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) $store, 'asset_id' => (string) $asset->getKey(), 'qty' => Num::format($size, Num::QTY), 'unit_id' => $item->base_unit_id,
            'factor' => Num::format(Num::parse('1', Num::FACTOR), Num::FACTOR), 'qty_base' => Num::format($size, Num::QTY), 'amount_paisa' => $cost, 'rate_paisa' => OutCosts::rate($cost, $size),
            'meta' => ['expense_code' => self::heading($business)['code'], 'confirm_expired' => true],
        ]], $userId);
        $amount = (int) collect($voucher->getRelation('movements') ?? [])->sum(fn ($m) => abs((int) $m->total_cost_paisa));
        $fill->forceFill(['item_id' => $item->getKey(), 'stock_location_id' => $store, 'amount_paisa' => $amount, 'rate_paisa' => Num::mulDiv($amount, 1000, $size)]);

        return $voucher;
    }

    /** The fuel heading of the business's own chart, the same as the costs of a trip take. @return array{id: string, code: string} */
    private static function heading(Business $business): array
    {
        $head = TripSettings::heads($business)['fuel'] ?? throw new FuelException('heading', [], 'paid_by');

        return ['id' => (string) $head->getKey(), 'code' => (string) $head->code];
    }

    private static function said(string $what, FuelFill $fill): string
    {
        return (string) __('fuel_logs.audit.'.$what, ['qty' => Display::quantity($fill->qty), 'kind' => __('fuel_logs.kinds.'.$fill->kind, [], 'bn'), 'unit' => __('fuel_logs.units.'.FuelSettings::UNITS[$fill->tank], [], 'bn'), 'vehicle' => Vehicles::label($fill->asset)], 'bn');
    }
}
