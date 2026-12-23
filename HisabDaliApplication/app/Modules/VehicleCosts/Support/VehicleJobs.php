<?php

namespace App\Modules\VehicleCosts\Support;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Modules\AssetCare\Support\AssetServices;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\InputUse\Support\OutCosts;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\VehicleCosts\Models\VehicleJob;
use App\Modules\VehicleCosts\Models\VehicleJobLine;
use App\Modules\Vehicles\Support\Vehicles;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M37.05 The only writer of vehicle_jobs and vehicle_job_lines.
 *
 *  - Labour and parts bought are one expense voucher on the repair heading,
 *    with the vehicle on it: paid now, in part, or owed to the workshop (2010).
 *  - Parts out of the own stock are one vehicle_parts voucher: they leave
 *    the stock at its own cost and become a cost of the vehicle.
 *  - The km go into the readings of the vehicle; a planned service can be
 *    answered by the same entry, without a second cost.
 *  - undo() takes all of it back together. A voucher of a repair cannot be
 *    reversed alone (JobKeeper).
 *  - Lock order as in AssetServices: asset, plan, then the rest.
 *
 * Added by hand (batch 24).
 */
final class VehicleJobs
{
    /**
     * $data: form_key, done_on, title, note, value (km), party_id or
     * party_name (a new workshop), labour_paisa, bought (list of name, qty,
     * amount_paisa), stock (list of item_id, qty, stock_location_id),
     * service_id, pay (now|part|due), paid_paisa (with part),
     * payment_account_id.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws VehicleCostException and those of AssetCare, Vouchers and Stock
     */
    public static function write(Asset $vehicle, array $data, ?string $userId): VehicleJob
    {
        return DB::transaction(function () use ($vehicle, $data, $userId) {
            $asset = Readings::lock($vehicle);
            $business = Business::query()->findOrFail($asset->business_id);
            $again = VehicleJob::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }
            if ($asset->asset_type !== Vehicles::TYPE) {
                throw new VehicleCostException('vehicle', [], 'asset_id');
            }
            if (! $asset->isActive()) {
                throw new VehicleCostException('closed', ['vehicle' => Vehicles::label($asset)], 'done_on');
            }

            $lines = self::lines($business, $data);
            $party = self::party($business, $data);
            [$log, $reading] = self::care($asset, $data, $party, $userId);
            $title = (string) $data['title'];
            StockAccounts::ensureBooks($business);
            $expense = self::expense($business, $asset, $data, $lines, $party, $userId);
            $parts = self::parts($business, $asset, $data, $lines, $userId);

            $job = new VehicleJob;
            $job->forceFill([
                'business_id' => $business->getKey(), 'asset_id' => $asset->getKey(), 'form_key' => $data['form_key'], 'done_on' => $data['done_on'], 'title' => $title, 'note' => $data['note'] ?? null, 'party_id' => $party,
                'value' => $data['value'] ?? null, 'asset_reading_id' => $reading, 'asset_service_log_id' => $log, 'expense_voucher_id' => $expense?->getKey(), 'parts_voucher_id' => $parts?->getKey(), 'created_by' => $userId,
            ])->save();

            // What the parts cost is what the stock says.
            $moved = collect($parts?->getRelation('movements') ?? [])->values()->map(fn ($m) => abs((int) $m->total_cost_paisa))->all();

            foreach ($lines as $i => $line) {
                if ($line['kind'] === VehicleJobLine::STOCK) {
                    $line['amount_paisa'] = (int) array_shift($moved);
                }

                (new VehicleJobLine)->forceFill(['business_id' => $business->getKey(), 'vehicle_job_id' => $job->getKey(), 'line_no' => $i + 1, 'name_key' => Parts::key($line['name'])]
                    + array_intersect_key($line, array_flip(['kind', 'name', 'item_id', 'stock_location_id', 'qty', 'amount_paisa'])))->save();
            }

            $job->setRelation('asset', $asset)->load('lines');
            Audit::record('transport.vehicle.repair.created', $job, summary: self::said('created', $job),
                meta: array_filter(['day' => (string) $data['done_on'], 'cost_paisa' => $job->total(), 'vouchers' => array_values(array_filter([$expense?->number, $parts?->number]))]), business: $business);

            return $job;
        });
    }

    /**
     * It was written wrongly: money, stock, km and the planned service go back as they were.
     *
     * @throws VehicleCostException undone, and those of Vouchers
     */
    public static function undo(VehicleJob $job, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($job, $reason, $userId) {
            $asset = Readings::lock($job->asset);
            $row = VehicleJob::query()->withoutGlobalScope('business')->whereKey($job->getKey())->lockForUpdate()->firstOrFail();

            if ($row->isUndone()) {
                throw new VehicleCostException('undone', [], 'reason');
            }

            // First the mark: JobKeeper lets the vouchers go only of a repair that is undone.
            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => $reason])->save();
            $numbers = [];

            foreach ([$row->partsVoucher, $row->expenseVoucher] as $voucher) {
                if ($voucher !== null && $voucher->status === Voucher::POSTED) {
                    Vouchers::reverse($voucher, $reason, $userId);
                    $numbers[] = $voucher->number;
                }
            }

            if ($row->serviceLog !== null && ! $row->serviceLog->isUndone()) {
                AssetServices::undo($row->serviceLog, $reason, $userId);
            }

            $reading = $row->asset_reading_id === null ? null : AssetReading::withoutGlobalScope('business')->find($row->asset_reading_id);

            if ($reading !== null && $reading->cancelled_at === null) {
                Readings::cancel($reading->setRelation('asset', $asset), $reason, $userId, true);
            }

            Audit::record('transport.vehicle.repair.undone', $row, summary: self::said('undone', $row->setRelation('asset', $asset)), meta: array_filter(['reason' => $reason, 'day' => $row->done_on->toDateString(), 'vouchers' => $numbers]),
                business: (string) $row->business_id);
            $job->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** The picture of the bill, as a paper of the vehicle (M34.01). After write(): a picture that fails does not undo the repair. */
    public static function bill(VehicleJob $job, UploadedFile $file): void
    {
        $business = Business::query()->findOrFail($job->business_id);

        if (DocumentStore::wouldOverflow($business, (int) $file->getSize())) {
            throw new VehicleCostException('paper_full', [], 'paper');
        }

        $paper = DocumentStore::store($file, $job->asset, ['kind' => 'other', 'title' => mb_substr(__('vehicle_costs.bill_title', ['name' => $job->title]), 0, 100), 'taken_on' => $job->done_on->toDateString()], $business);
        $job->forceFill(['document_id' => $paper->getKey()])->save();
    }

    // ------------------------------------------------------------------ steps

    /**
     * The lines of the form, checked: labour first, then what was bought, then the own stock.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private static function lines(Business $business, array $data): array
    {
        $lines = [];

        if ((int) ($data['labour_paisa'] ?? 0) > 0) {
            $lines[] = ['kind' => VehicleJobLine::LABOUR, 'name' => (string) __('vehicle_costs.labour', [], 'bn'), 'qty' => null, 'amount_paisa' => (int) $data['labour_paisa']];
        }

        foreach ($data['bought'] ?? [] as $part) {
            $lines[] = ['kind' => VehicleJobLine::BOUGHT, 'name' => (string) $part['name'], 'qty' => $part['qty'] ?? null, 'amount_paisa' => (int) $part['amount_paisa']];
        }

        $rows = array_values($data['stock'] ?? []);
        $items = Item::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_column($rows, 'item_id'))->get()->keyBy(fn (Item $i) => (string) $i->getKey());
        $stores = StockLocation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', array_column($rows, 'stock_location_id'))->active()->pluck('id')->map(fn ($id) => (string) $id)->all();

        foreach ($rows as $i => $row) {
            $item = $items[(string) $row['item_id']] ?? null;

            if ($item === null || $item->item_type === 'service' || ! $item->track_stock) {
                throw new VehicleCostException('item', [], 'stock.'.$i.'.item_id');
            }
            if (! in_array((string) $row['stock_location_id'], $stores, true)) {
                throw new VehicleCostException('store', [], 'stock.'.$i.'.stock_location_id');
            }

            $lines[] = ['kind' => VehicleJobLine::STOCK, 'name' => mb_substr((string) $item->name, 0, 160), 'qty' => (string) $row['qty'], 'amount_paisa' => 0, 'item_id' => (string) $item->getKey(), 'stock_location_id' => (string) $row['stock_location_id'],
                'unit_id' => $item->base_unit_id];
        }

        return $lines;
    }

    /** The workshop: chosen, or a new name. A supplier who has exactly this name already is not made twice. @param array<string, mixed> $data */
    private static function party(Business $business, array $data): ?string
    {
        if (filled($data['party_id'] ?? null)) {
            return (string) $data['party_id'];
        }

        $name = trim((string) ($data['party_name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $same = Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('status', Party::ACTIVE)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->with('roles')->get()
            ->first(fn (Party $p) => in_array(Suppliers::ROLE, $p->roleKeys(), true));

        return (string) ($same ?? Suppliers::quickAdd($business, $name))->getKey();
    }

    /**
     * The planned service and the km. The service writes the km itself.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: ?string, 1: ?string} log id, reading id
     */
    private static function care(Asset $asset, array $data, ?string $party, ?string $userId): array
    {
        $value = isset($data['value']) ? (float) $data['value'] : null;

        if (filled($data['service_id'] ?? null)) {
            $service = AssetService::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->with('asset')->find($data['service_id']) ?? throw new VehicleCostException('service', [], 'service_id');
            $log = AssetServices::done($service, ['form_key' => $data['form_key'], 'done_on' => $data['done_on'], 'value' => $value, 'work' => __('vehicle_costs.service_work', ['title' => $data['title']], 'bn'), 'party_id' => $party, 'cost_paisa' => 0], $userId);

            return [(string) $log->getKey(), $log->asset_reading_id === null ? null : (string) $log->asset_reading_id];
        }

        $kind = AssetCareSettings::meterOf($asset);

        return [null, $value === null || $kind === null ? null : (string) Readings::write($asset, $kind, (string) $data['done_on'], $value, $userId, 'service')->getKey()];
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>> $lines */
    private static function expense(Business $business, Asset $asset, array $data, array $lines, ?string $party, ?string $userId): ?Voucher
    {
        $lines = array_values(array_filter($lines, fn (array $l) => $l['kind'] !== VehicleJobLine::STOCK && $l['amount_paisa'] > 0));
        $total = array_sum(array_column($lines, 'amount_paisa'));

        if ($total === 0) {
            return null;
        }

        $paid = match ($data['pay'] ?? 'now') {
            'due' => 0,
            'part' => (int) ($data['paid_paisa'] ?? 0),
            default => $total,
        };

        if ($paid > $total || (($data['pay'] ?? null) === 'part' && ($paid <= 0 || $paid === $total))) {
            throw new VehicleCostException('paid_part', ['total' => Money::show($total)], 'paid');
        }
        if ($paid < $total && $party === null) {
            throw new VehicleCostException('due_party', [], 'party_id');
        }

        $heading = self::heading($business);

        return CategoryVouchers::record($business, 'expense', [
            'voucher_date' => $data['done_on'],
            'party_id' => $party,
            'asset_id' => (string) $asset->getKey(),
            'notes' => self::note($asset, (string) $data['title']),
            'lines' => array_map(fn (array $l) => ['account_id' => $heading, 'amount_paisa' => $l['amount_paisa'], 'description' => $l['name'].(($l['qty'] ?? null) !== null && (float) $l['qty'] !== 1.0 ? ' × '.Display::quantity($l['qty']) : '')], $lines),
            'payments' => $paid === 0 ? [] : [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $paid]],
        ], $userId);
    }

    /** @param array<string, mixed> $data @param list<array<string, mixed>> $lines */
    private static function parts(Business $business, Asset $asset, array $data, array $lines, ?string $userId): ?Voucher
    {
        $lines = array_values(array_filter($lines, fn (array $l) => $l['kind'] === VehicleJobLine::STOCK));

        if ($lines === []) {
            return null;
        }

        $one = Num::parse('1', Num::FACTOR);
        $sizes = array_map(fn (array $l) => Num::parse($l['qty'], Num::QTY), $lines);
        $costs = OutCosts::preview($business, array_map(fn (array $l, int $size) => ['item_id' => $l['item_id'], 'qty_base' => $size], $lines, $sizes));
        $code = AssetCareSettings::repairCode($business);

        return Vouchers::create($business, 'vehicle_parts', [
            'voucher_date' => $data['done_on'], 'asset_id' => (string) $asset->getKey(), 'notes' => self::note($asset, (string) $data['title']),
        ], array_map(fn (array $l, int $size, int $cost) => [
            'line_kind' => VoucherLine::ITEM, 'item_id' => $l['item_id'], 'stock_location_id' => $l['stock_location_id'], 'asset_id' => (string) $asset->getKey(),
            'qty' => Num::format($size, Num::QTY), 'unit_id' => $l['unit_id'], 'factor' => Num::format($one, Num::FACTOR), 'qty_base' => Num::format($size, Num::QTY), 'amount_paisa' => $cost, 'rate_paisa' => OutCosts::rate($cost, $size),
            // The part is in the vehicle already: a lot past its day is written down all the same.
            'meta' => ['expense_code' => $code, 'confirm_expired' => true],
        ], $lines, $sizes, $costs), $userId);
    }

    /** The repair heading of the business's own chart. */
    private static function heading(Business $business): string
    {
        $id = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', AssetCareSettings::repairCode($business))->value('id');

        return $id === null ? throw new VehicleCostException('heading') : (string) $id;
    }

    private static function note(Asset $asset, string $title): string
    {
        return mb_substr(__('vehicle_costs.voucher_note', ['title' => $title, 'vehicle' => Vehicles::label($asset)], 'bn'), 0, 500);
    }

    private static function said(string $what, VehicleJob $job): string
    {
        return (string) __('vehicle_costs.audit.'.$what, ['title' => $job->title, 'vehicle' => Vehicles::label($job->asset)], 'bn');
    }
}
