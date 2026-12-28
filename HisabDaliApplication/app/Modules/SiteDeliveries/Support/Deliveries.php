<?php

namespace App\Modules\SiteDeliveries\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\BuildGoods\Support\GoodsChoices;
use App\Modules\Challans\Models\Challan;
use App\Modules\Challans\Support\Challans;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Purchases\Support\Suppliers;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SiteCredits\Models\CustomerSite;
use App\Modules\SiteCredits\Support\Sites;
use App\Modules\SiteCredits\Support\SiteSales;
use App\Modules\SiteDeliveries\Models\SiteDelivery;
use App\Modules\Stock\Support\StockAccounts;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M64.03 The only writer of site_deliveries. The goods stand on an ordinary
 * challan made from the sale (never more than is left of it); a straight
 * delivery is an ordinary purchase and an ordinary sale written with it in one
 * go. The hire: borne by the shop it is an expense; on the bill of the customer
 * it is a small sale of the service, and what the vehicle gets stays an
 * expense; paid by the customer himself it is only words. All of it is undone
 * together. Added by hand (batch 38).
 */
final class Deliveries
{
    /** Its papers are being taken back from here, so DeliveryKeeper lets them go. */
    public static bool $undoing = false;

    /** @return Builder<SiteDelivery> */
    public static function query(Business $b): Builder
    {
        return SiteDelivery::query()->withoutGlobalScope('business')->where('site_deliveries.business_id', $b->getKey());
    }

    /** One, or 404. */
    public static function find(Business $b, string $id): SiteDelivery
    {
        Str::isUuid($id) || abort(404);

        return self::query($b)->with(['challan.lines.unit', 'site.party', 'site.receiver', 'sale', 'purchase.party', 'hireVoucher.party', 'hireSale', 'driver'])->find($id) ?? abort(404);
    }

    /**
     * Goods of a sale go out. $data: form_key, day, lines (sale line id =>
     * qty), site_id (when the sale has none yet), vehicle, vehicle_number,
     * driver_name, driver_party_id, note, and what hire() takes when hire_by is
     * told.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DeliveryException sale, site, driver and those of Challans, SiteCredits and Vouchers
     */
    public static function create(Business $b, string $saleId, array $data, ?string $userId): SiteDelivery
    {
        return DB::transaction(function () use ($b, $saleId, $data, $userId) {
            // Batch 39 (M64.05): the order behind the bill first, as taking a bill back does.
            \App\Modules\BuildQuotes\Support\QuoteSite::lockOrder($saleId);
            $sale = Str::isUuid($saleId) ? Voucher::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('voucher_type', 'sale')->lockForUpdate()->find($saleId) : null;
            $sale !== null && $sale->isPosted() && $sale->party_id !== null || throw new DeliveryException('sale', [], 'sale');

            if (($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again;
            }

            $site = SiteSales::siteOf($saleId);

            if ($site === null) {
                $site = Sites::lock($b, $data['site_id'] ?? null);
                (string) $site->party_id === (string) $sale->party_id || throw new DeliveryException('site', [], 'site_id');
                SiteSales::tie($b, $site, [$saleId], $userId);
            }

            $delivery = self::write($b, $site, $sale, null, $data, (array) ($data['lines'] ?? []), $userId);
            self::audit('created', $delivery, $b);
            filled($data['hire_by'] ?? null) && self::hire($b, $delivery, $data, $userId);

            return $delivery;
        });
    }

    /**
     * Straight from the company to the site: bought and sold in the same go.
     * $data: form_key, day, site_id, supplier_id or supplier_name, lines (what,
     * qty, buy, rate), memo_no, bought_pay (full, part, none), bought_paid,
     * bought_account_id, paid, payment_account_id, over, override_reason and
     * what create() takes of the vehicle and the hire.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DeliveryException supplier, account and those of BuildGoods, SiteCredits, Purchases, Sales, Challans and Vouchers
     */
    public static function straight(Business $b, array $data, ?string $userId): SiteDelivery
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            $site = Sites::lock($b, $data['site_id'] ?? null);

            if (($again = self::query($b)->where('form_key', $data['form_key'])->first()) !== null) {
                return $again;
            }

            StockAccounts::ensureBooks($b);
            $supplier = self::someone($b, $data['supplier_id'] ?? null, $data['supplier_name'] ?? null) ?? throw new DeliveryException('supplier', [], 'supplier_id');
            $lines = GoodsChoices::lines($b, $data['lines'], buying: true);
            $store = (string) Stores::ensureDefault($b)->getKey();
            $pay = (string) ($data['bought_pay'] ?? 'none');
            $pay !== 'none' && blank($data['bought_account_id'] ?? null) && throw new DeliveryException('account', [], 'bought_account_id');
            $pay === 'part' && blank($data['bought_paid'] ?? null) && throw new DeliveryException('bought_paid', [], 'bought_paid');

            $purchase = PurchaseBook::purchase($b, [
                'voucher_date' => $data['day'], 'party_id' => (string) $supplier->getKey(), 'store_id' => $store, 'pay_mode' => $pay, 'supplier_memo_no' => $data['memo_no'] ?? null, 'notes' => ($data['note'] ?? null) ?: null,
                'payments' => $pay === 'none' ? [] : [['account_id' => $data['bought_account_id'], 'amount' => $pay === 'part' ? (string) $data['bought_paid'] : null]],
                'lines' => array_map(fn (array $l) => ['item_id' => $l['item_id'], 'unit_id' => $l['unit_id'], 'qty' => $l['qty'], 'rate' => $l['buy'], 'store_id' => $store], $lines),
            ], $userId, ['site_straight' => (string) $data['form_key']]);
            $sale = SiteSales::give($b, $site, ['done_on' => $data['day'], 'extra_meta' => ['site_straight' => (string) $data['form_key']], 'form_key' => $data['form_key'], 'lines' => $data['lines']] + array_intersect_key($data, array_flip(['paid', 'payment_account_id', 'note', 'over', 'override_reason'])), $userId);
            $delivery = self::write($b, $site, $sale, $purchase, $data, SalesBook::lines($sale, 'item')->mapWithKeys(fn ($l) => [(string) $l->id => (string) $l->qty])->all(), $userId);
            self::audit('straight', $delivery, $b);
            filled($data['hire_by'] ?? null) && self::hire($b, $delivery, $data, $userId);

            return $delivery;
        });
    }

    /** Vehicle, driver, day and note, while it is not there yet. @param array<string, mixed> $data @throws DeliveryException over */
    public static function change(Business $b, SiteDelivery $delivery, array $data, ?string $userId): void
    {
        DB::transaction(function () use ($b, $delivery, $data, $userId) {
            $row = self::lock($delivery);
            $row->isRunning() || throw new DeliveryException('over');
            $row->forceFill(self::words($b, $data) + ['day' => $data['day']]);
            $changed = array_keys($row->getDirty());
            $row->save();
            Challans::update($row->challan, ['challan_date' => $data['day'], 'vehicle_note' => self::vehicleNote($row->load('driver')), 'notes' => $row->note], $userId);
            $changed === [] || self::audit('updated', $row, $b, ['fields' => $changed]);
        });
    }

    /** The vehicle has left. @throws DeliveryException over */
    public static function leave(Business $b, SiteDelivery $delivery): void
    {
        DB::transaction(function () use ($b, $delivery) {
            $row = self::lock($delivery);
            $row->state === SiteDelivery::PLANNED || throw new DeliveryException('over');
            $row->forceFill(['state' => SiteDelivery::ON_WAY, 'left_at' => now()])->save();
            self::audit('left', $row, $b);
        });
    }

    /** The goods are there: the challan is delivered, with who took them and a photo when there is one. @throws DeliveryException over and those of Challans */
    public static function arrive(Business $b, SiteDelivery $delivery, ?string $receivedBy, ?UploadedFile $proof, ?string $userId): void
    {
        // Challans keeps the picture and calls followed(), which moves the delivery on.
        self::query($b)->findOrFail($delivery->getKey())->isRunning() || throw new DeliveryException('over');
        Challans::deliver($b, $delivery->challan, $receivedBy, $proof, $userId);
    }

    /** From Challans: a challan was delivered on whatever page; its delivery to a site is there too. */
    public static function followed(Challan $challan): void
    {
        SiteDelivery::query()->withoutGlobalScope('business')->where('challan_id', $challan->getKey())->whereIn('state', [SiteDelivery::PLANNED, SiteDelivery::ON_WAY])->update(['state' => SiteDelivery::ARRIVED, 'arrived_at' => now(), 'updated_at' => now()]);
    }

    /** From Challans: may this one be cancelled on its own page? Not when a vehicle, a hire or a purchase hangs on it. */
    public static function holds(Challan $challan): bool
    {
        return ! self::$undoing && SiteDelivery::query()->withoutGlobalScope('business')->where('challan_id', $challan->getKey())->where('state', '!=', SiteDelivery::CANCELLED)->exists();
    }

    /**
     * What the vehicle costs and who bears it; once for a delivery. $data:
     * hire_by, hire (taka: what the vehicle gets), charge (taka: what the
     * customer pays, with hire_by bill), hire_pay (now, owed), hire_account_id,
     * hire_party_id or hire_party_name (needed when owed), over,
     * override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws DeliveryException hire_twice, hire, charge, account, owner and those of Vouchers
     */
    public static function hire(Business $b, SiteDelivery $delivery, array $data, ?string $userId): void
    {
        DB::transaction(function () use ($b, $delivery, $data, $userId) {
            $row = self::lock($delivery);
            $row->state !== SiteDelivery::CANCELLED || throw new DeliveryException('over');
            $row->hire_voucher_id === null && $row->hire_sale_id === null || throw new DeliveryException('hire_twice', [], 'hire_by');
            $by = (string) $data['hire_by'];
            $hire = Money::toPaisa((string) (($data['hire'] ?? null) ?: '0'));
            $charge = $by === 'bill' ? Money::toPaisa((string) (($data['charge'] ?? null) ?: '0')) : 0;
            $by === 'bill' ? ($charge > 0 || throw new DeliveryException('charge', [], 'charge')) : ($hire > 0 || $by === 'customer' || throw new DeliveryException('hire', [], 'hire'));
            // Books are written for a day that has come; a vehicle planned for later is paid today.
            $day = min($row->day->toDateString(), Sites::today());
            $out = ['hire_by' => $by, 'hire_paisa' => $hire, 'charge_paisa' => $charge];

            if ($by !== 'customer' && $hire > 0) {
                $out['hire_voucher_id'] = (string) self::expense($b, $row, $hire, $day, $data, $userId)->getKey();
            }
            if ($by === 'bill') {
                $day = max($day, $row->sale->voucher_date->toDateString());
                [$sale] = SalesService::createSale($b, [
                    'voucher_date' => $day, 'party_id' => (string) $row->site->party_id, 'items' => [['item_id' => (string) HireItem::of($b)->getKey(), 'unit_id' => (string) HireItem::of($b)->base_unit_id, 'qty' => '1', 'rate' => Money::toTaka($charge)]], 'override_reason' => ($data['override_reason'] ?? null) ?: null,
                    'extra_meta' => array_filter(['site_id' => (string) $row->customer_site_id, 'site_hire' => (string) $row->getKey(), 'site_over' => ($data['over'] ?? null) ?: null]),
                ], $userId);
                $out['hire_sale_id'] = (string) $sale->getKey();
            }

            $row->forceFill($out)->save();
            $delivery->forceFill($out)->syncOriginal();
            self::audit('hire', $row, $b, ['by' => $by]);
        });
    }

    /** The hire was written wrong: both papers are taken back, it can be written again. @throws DeliveryException no_hire */
    public static function unhire(Business $b, SiteDelivery $delivery, string $why, ?string $userId): void
    {
        DB::transaction(function () use ($b, $delivery, $why, $userId) {
            $row = self::lock($delivery);
            $row->hire_by !== null || throw new DeliveryException('no_hire');
            self::takeBackHire($row, $why, $userId);
            $row->forceFill(['hire_by' => null, 'hire_paisa' => 0, 'charge_paisa' => 0])->save();
            self::audit('unhired', $row, $b);
        });
    }

    /**
     * Called off: the challan is cancelled, so the goods can go another time;
     * the hire is taken back. A straight one takes its sale and its purchase
     * along: the goods were never in the shop.
     *
     * @throws DeliveryException cancelled and those of Sales, Purchases and Vouchers
     */
    public static function cancel(Business $b, SiteDelivery $delivery, string $why, ?string $userId): void
    {
        DB::transaction(function () use ($b, $delivery, $why, $userId) {
            $row = self::lock($delivery);
            $row->state !== SiteDelivery::CANCELLED || throw new DeliveryException('cancelled');
            self::$undoing = true;

            try {
                self::takeBackHire($row, $why, $userId);
                $row->challan->status === Challan::CANCELLED || Challans::cancel($row->challan, $why, $userId);

                if ($row->isStraight()) {
                    $row->sale->isPosted() && SalesService::reverseSale($row->sale, $why, $userId);
                    $row->purchase?->isPosted() && PurchaseBook::reverse($row->purchase, $why, $userId);
                }
            } finally {
                self::$undoing = false;
            }

            $row->forceFill(['state' => SiteDelivery::CANCELLED, 'cancelled_word' => mb_substr($why, 0, 200)])->save();
            self::audit('cancelled', $row, $b, ['straight' => $row->isStraight()]);
        });
    }

    /** May this person take back papers of it: whoever may take back entries at all, or who wrote it today. */
    public static function mayUndo(SiteDelivery $d, ?string $userId): bool
    {
        if ($d->hire_voucher_id === null && $d->hire_sale_id === null && ! $d->isStraight()) {
            return true; // no money in it
        }
        if (VoucherAccess::ownerOnlyReverse() && ! VoucherAccess::isOwner()) {
            return false;
        }

        return Access::allows('core.ledger.voucher.reverse') || ((string) $d->created_by === $userId && $d->created_at?->copy()->timezone('Asia/Dhaka')->toDateString() === Sites::today());
    }

    /** Names of drivers, numbers of vehicles and words of the businesses this owner had; the books stay. */
    public static function forget(string $userId): void
    {
        $closed = DB::table('businesses')->where('owner_id', $userId)->where('status', 'closed')->select('id');
        // The challans these pages made carry the driver and who took the goods.
        DB::table('challans')->whereIn('id', DB::table('site_deliveries')->whereIn('business_id', $closed)->whereNotNull('challan_id')->select('challan_id'))->update(['vehicle_note' => null, 'notes' => null, 'delivered_to_name' => '-']);
        DB::table('site_deliveries')->whereIn('business_id', $closed)->update(['vehicle_number' => null, 'driver_name' => null, 'driver_party_id' => null, 'note' => null, 'cancelled_word' => null]);
    }

    // ------------------------------------------------------------------ steps

    /** @param array<string, mixed> $data @param array<string, string> $lines sale line id => qty */
    private static function write(Business $b, CustomerSite $site, Voucher $sale, ?Voucher $purchase, array $data, array $lines, ?string $userId): SiteDelivery
    {
        $delivery = new SiteDelivery;
        $delivery->forceFill(['business_id' => $b->getKey(), 'customer_site_id' => $site->getKey(), 'sale_voucher_id' => $sale->getKey(), 'purchase_voucher_id' => $purchase?->getKey(), 'day' => $data['day'], 'source' => $purchase === null ? 'store' : 'straight', 'form_key' => $data['form_key'], 'created_by' => $userId] + self::words($b, $data));
        // The place stays with the site, encrypted: the slip of the delivery shows it, the challan has only a name.
        $challan = Challans::create($b, Challan::FROM_SALE, (string) $sale->getKey(), ['challan_date' => $data['day'], 'delivered_to_name' => $site->receiverLabel() ?: $site->party->name, 'vehicle_note' => self::vehicleNote($delivery), 'notes' => $delivery->note, 'lines' => $lines], $userId);
        $delivery->forceFill(['challan_id' => $challan->getKey()])->save();

        return $delivery->setRelation('challan', $challan)->setRelation('site', $site)->setRelation('sale', $sale);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> @throws DeliveryException driver */
    private static function words(Business $b, array $data): array
    {
        $driver = filled($data['driver_party_id'] ?? null) ? (Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->find($data['driver_party_id']) ?? throw new DeliveryException('driver', [], 'driver_party_id')) : null;

        return ['vehicle' => ($data['vehicle'] ?? null) ?: null, 'vehicle_number' => ($data['vehicle_number'] ?? null) ?: null, 'driver_party_id' => $driver?->getKey(), 'driver_name' => $driver === null ? (($data['driver_name'] ?? null) ?: null) : null, 'note' => ($data['note'] ?? null) ?: null];
    }

    private static function vehicleNote(SiteDelivery $d): ?string
    {
        return mb_substr(implode(' · ', array_filter([$d->vehicle === null ? '' : (string) __('site_deliveries.vehicles.'.$d->vehicle, [], 'bn'), (string) $d->vehicle_number, $d->driverLabel()])), 0, 80) ?: null;
    }

    /** @param array<string, mixed> $data @throws DeliveryException account, owner */
    private static function expense(Business $b, SiteDelivery $row, int $paisa, string $day, array $data, ?string $userId): Voucher
    {
        $owed = ($data['hire_pay'] ?? 'now') === 'owed';
        $to = self::someone($b, ($data['hire_party_id'] ?? null) ?: ($row->driver_party_id === null ? null : (string) $row->driver_party_id), $data['hire_party_name'] ?? null);
        $owed && $to === null && throw new DeliveryException('owner', [], 'hire_party_id');
        ! $owed && blank($data['hire_account_id'] ?? null) && throw new DeliveryException('account', [], 'hire_account_id');

        return CategoryVouchers::record($b, 'expense', [
            'voucher_date' => $day, 'party_id' => $to === null ? null : (string) $to->getKey(), 'site_hire' => (string) $row->getKey(), 'notes' => (string) __('site_deliveries.hire.words', ['number' => $row->challan->number], 'bn'), // no name of the site: the books are seen by more people and stay
            'lines' => [['account_id' => (string) Suppliers::accountId($b, LivestockBooksSettings::account($b, 'transport')), 'amount_paisa' => $paisa, 'description' => (string) __('site_deliveries.hire.item', [], 'bn')]],
            'payments' => $owed ? [] : [['account_id' => (string) $data['hire_account_id'], 'amount_paisa' => $paisa]],
        ], $userId);
    }

    private static function takeBackHire(SiteDelivery $row, string $why, ?string $userId): void
    {
        $was = self::$undoing;
        self::$undoing = true;

        try {
            foreach ([$row->hireSale, $row->hireVoucher] as $voucher) {
                if ($voucher !== null && $voucher->isPosted()) {
                    $voucher->voucher_type === 'sale' ? SalesService::reverseSale($voucher, $why, $userId) : \App\Modules\Vouchers\Support\Vouchers::reverse($voucher, $why, $userId);
                }
            }
        } finally {
            self::$undoing = $was;
        }

        $row->forceFill(['hire_voucher_id' => null, 'hire_sale_id' => null]);
    }

    /** A party of the shop, or a new one by the name; null when neither is told. */
    private static function someone(Business $b, ?string $id, ?string $name): ?Party
    {
        $mine = Party::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->where('status', Party::ACTIVE);

        if (filled($id)) {
            return $mine->find($id) ?? throw new DeliveryException('owner', [], 'hire_party_id');
        }

        $name = trim((string) $name);

        return $name === '' ? null : ($mine->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first() ?? Suppliers::quickAdd($b, $name));
    }

    private static function lock(SiteDelivery $delivery): SiteDelivery
    {
        return SiteDelivery::query()->withoutGlobalScope('business')->lockForUpdate()->findOrFail($delivery->getKey())->load(['challan', 'site.party', 'site.receiver', 'sale', 'purchase', 'hireSale', 'hireVoucher', 'driver']);
    }

    /** @param array<string, mixed> $meta */
    private static function audit(string $what, SiteDelivery $d, Business $b, array $meta = []): void
    {
        Audit::record('commerce.hardware.delivery.'.$what, $d, summary: (string) __('site_deliveries.audit.'.$what, ['number' => $d->challan->number, 'site' => $d->site->name], 'bn'), meta: $meta, business: $b);
    }
}
