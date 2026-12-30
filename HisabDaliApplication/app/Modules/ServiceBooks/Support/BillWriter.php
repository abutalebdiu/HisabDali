<?php

namespace App\Modules\ServiceBooks\Support;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\Voucher;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\Posting;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\OnlinePayments\Support\Holds;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Modules\ServiceBills\Models\ServiceBill;
use App\Modules\ServiceBills\Models\ServiceBillLine;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBooks\Models\BookEntry;
use App\Modules\ServiceBooks\Models\JobBook;
use App\Modules\Stock\Models\StockBalance;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Stock\Support\Num;
use App\Modules\Stock\Support\Stores;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Carbon;
use Ramsey\Uuid\Uuid;

/**
 * M81.11 How a service bill becomes vouchers of the provider (JobBooks says
 * when). All of it goes through the services everybody uses:
 *
 *  sale     the bill without HisabDali's fee: one sale (SalesService) on the
 *           buyer's name, every line with the job card. Work, visit and the
 *           charge of a late cancel are income of services; a part out of the
 *           business's own stock leaves the store at its cost; any other part
 *           is income of goods. The buyer pays the agreed sum, so where the
 *           business charges VAT it is inside of it.
 *  fee      HisabDali's fee for the buyer: Dr the buyer / Cr owed to
 *           HisabDali (2130). Never income of the provider.
 *  payment  a collection against that sale, into the account of the way it
 *           was paid; what is over the sale is that fee.
 *  let off  Dr let off (4970, job card) / Cr the buyer.
 *
 * What the provider owes HisabDali is not written here: it becomes an expense
 * when it is paid (SellerPayments::writeExpense, Holds::write). Every voucher
 * has a client_uuid made from what it is for, so the same thing is never
 * written twice, whatever happens to our own rows. Added by hand (batch 23).
 */
final class BillWriter
{
    /** Items that stand for a line which is no item of the business: work, and parts that are not in its stock. */
    private const OWN_ITEMS = [
        'work' => ['item_type' => 'service', 'name' => 'সেবার কাজ (বুকিং থেকে)', 'name_en' => 'Service work (from bookings)'],
        'parts' => ['item_type' => 'goods', 'name' => 'কাজে লাগা মাল, মজুদ ছাড়া (বুকিং থেকে)', 'name_en' => 'Parts not from stock (from bookings)'],
    ];

    public function __construct(private readonly Business $business, private readonly ServiceBooking $booking, private readonly JobBook $book, private readonly string $userId) {}

    /** Is there anything to sell? A bill of nothing still takes parts out of the stock. */
    public static function sellable(ServiceBill $bill): bool
    {
        return $bill->total_paisa > $bill->service_fee_paisa || $bill->lines()->where('kind', 'part')->whereNotNull('item_id')->exists();
    }

    /** @throws \Throwable what the engines refuse */
    public function sale(ServiceBill $bill, BookEntry $entry): Voucher
    {
        $lines = $bill->lines()->whereNotIn('kind', ['fee', 'less'])->get();
        $items = Item::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->whereIn('id', $lines->pluck('item_id')->filter()->unique()->all())->get()->keyBy('id');
        $less = $this->less($bill, $lines->all());
        $rows = $lines->map(fn (ServiceBillLine $l) => $this->row($l, $l->kind === 'part' && $l->item_id !== null ? $items->get($l->item_id) : null) + (isset($less[$l->position]) ? ['discount_type' => 'amount', 'discount_value' => Money::toTaka($less[$l->position])] : []))->all();

        [$sale] = SalesService::createSale($this->business, [
            'voucher_date' => $this->day($bill->issued_at),
            'party_id' => $this->party(),
            'items' => array_values($rows),
            'notes' => __('service_books.notes.sale', ['number' => $this->booking->number, 'bill' => $bill->number], 'bn'),
            'vat_inside' => true,
            // The owner agreed to that discount when it was typed (M81.16), whoever ends the job.
            'discount_by' => $less === [] ? null : (string) $this->business->owner_id,
            'job_operation_id' => (string) $this->book->operation_id,
            'client_uuid' => self::uuid($entry),
            'extra_meta' => ['service_bill' => ['id' => (string) $bill->getKey(), 'number' => (string) $bill->number, 'booking' => (string) $this->booking->number]],
        ], $this->userId, 'system', Posting::ONLINE);

        if ((int) $sale->total_paisa !== $bill->total_paisa - $bill->service_fee_paisa) {
            throw new BooksException('differs', Money::show((int) $sale->total_paisa));
        }

        return $sale;
    }

    /**
     * The discount agreed at the booking or in a yearly contract (M81.16) on the lines it was worked out from, labour and parts each its share, exact in all: so it is the discount of the sale, like any other.
     *
     * @param  list<ServiceBillLine>  $lines
     * @return array<int, int> paisa by position
     */
    private function less(ServiceBill $bill, array $lines): array
    {
        $out = [];

        foreach ([[['work', 'labour'], $bill->less_paisa - $bill->less_parts_paisa], [['part'], $bill->less_parts_paisa]] as [$kinds, $less]) {
            $on = array_filter($lines, fn (ServiceBillLine $l) => in_array($l->kind, $kinds, true));
            $base = array_sum(array_map(fn (ServiceBillLine $l) => $l->amount_paisa, $on));
            [$sum, $given] = [0, 0];

            foreach ($less > 0 && $base > 0 ? $on : [] as $line) {
                $sum += $line->amount_paisa;
                $share = Num::mulDiv($less, $sum, $base) - $given;
                $given += $share;
                $share > 0 && $out[$line->position] = $share;
            }
        }

        return $out;
    }

    public function fee(ServiceBill $bill, BookEntry $entry): Voucher
    {
        return $this->move('service_fee', BooksSettings::FEE_ACCOUNT, 'credit', $bill->service_fee_paisa, $this->day($bill->issued_at), __('service_books.notes.fee', ['number' => $this->booking->number, 'bill' => $bill->number], 'bn'), $entry);
    }

    public function payment(ServiceBill $bill, BookEntry $entry, ?Voucher $sale): Voucher
    {
        $payment = $entry->payment;
        $account = $payment->method === 'online' ? Holds::accountId($this->business) : (BooksSettings::accountId($this->business, $payment->method) ?? throw new BooksException('account'));
        $input = [
            'party_id' => $sale?->party_id ?? $this->party(),
            'voucher_date' => $this->day($payment->taken_at),
            'payments' => [['account_id' => $account, 'amount' => Money::toTaka($payment->amount_paisa)]],
            'notes' => __('service_books.notes.payment', ['number' => $this->booking->number, 'bill' => $bill->number], 'bn'),
            'meta' => ['service_bill' => ['id' => (string) $bill->getKey(), 'number' => (string) $bill->number], 'service_bill_payment_id' => (string) $payment->getKey()],
            'client_uuid' => self::uuid($entry),
        ];
        $on = self::shareOf($sale, $payment->amount_paisa);

        return SalesService::createCollection($this->business, $input + ($on > 0 ? ['allocations' => [(string) $sale->getKey() => Money::toTaka($on)]] : ['allocate' => false]), $this->userId, 'system', Posting::ONLINE);
    }

    public function letOff(ServiceBill $bill, BookEntry $entry, ?Voucher $sale): Voucher
    {
        $on = self::shareOf($sale, $entry->amount_paisa);

        return $this->move('service_let_off', BooksSettings::LET_OFF_ACCOUNT, 'debit', $entry->amount_paisa, $this->day($bill->let_off_at ?? now()), __('service_books.notes.let_off', ['number' => $this->booking->number, 'bill' => $bill->number], 'bn'), $entry, [
            'operation_id' => $this->book->operation_id,
            'meta' => ['allocations' => $on > 0 ? [['voucher_id' => (string) $sale->getKey(), 'number' => (string) $sale->number, 'amount_paisa' => $on]] : []],
        ]);
    }

    // -------------------------------------------------------------- inside

    /** @param array<string, mixed> $header */
    private function move(string $type, string $code, string $side, int $paisa, string $day, string $notes, BookEntry $entry, array $header = []): Voucher
    {
        $account = SystemAccounts::ensure($this->business, $code);

        return Vouchers::create($this->business, $type, $header + ['voucher_date' => $day, 'party_id' => $this->party(), 'notes' => $notes, 'client_uuid' => self::uuid($entry)],
            [['line_kind' => 'account', 'account_id' => $account->getKey(), 'side' => $side, 'amount_paisa' => $paisa]], $this->userId, 'system', Posting::ONLINE);
    }

    /** One line of the bill as a line of the sale. @return array<string, mixed> */
    private function row(ServiceBillLine $line, ?Item $item): array
    {
        $qty = Num::parse((string) $line->qty, Num::QTY);
        // As it was worked out in the bill; rounded in another way there, the sum is the one that counts.
        $whole = Num::mulDiv($qty, $line->unit_paisa, 1000) === $line->amount_paisa;
        $usable = $item !== null && $item->status === Item::ACTIVE;
        $stocked = $usable && $item->item_type !== 'service' && $item->track_stock;

        if ($stocked && ! $this->book->without_stock) {
            $whole || throw new BooksException('differs', $line->name_bn);

            return ['item_id' => (string) $item->getKey(), 'stock_location_id' => $this->store($item, $qty), 'unit_id' => (string) $item->base_unit_id, 'qty' => Num::format($qty, 3), 'rate' => Money::toTaka($line->unit_paisa), 'line_name' => $line->name_bn];
        }

        // No stock is kept of it, or the owner chose to leave the stock alone.
        $item = $usable && ! $stocked ? $item : $this->ownItem($line->kind === 'part' ? 'parts' : 'work');

        return ['item_id' => (string) $item->getKey(), 'unit_id' => (string) $item->base_unit_id, 'qty' => $whole ? Num::format($qty, 3) : '1', 'rate' => Money::toTaka($whole ? $line->unit_paisa : $line->amount_paisa), 'line_name' => $line->name_bn];
    }

    /** The main store, or the fullest other one when the main store has too little. */
    private function store(Item $item, int $qty): string
    {
        $main = Stores::ensureDefault($this->business);
        $have = StockBalance::withoutGlobalScope('business')->join('stock_locations as s', 's.id', '=', 'stock_balances.stock_location_id')
            ->where('stock_balances.business_id', $this->business->getKey())->where('item_id', $item->getKey())->where('s.status', StockLocation::ACTIVE)->where('s.kind', '!=', StockLocation::TRANSIT)
            ->orderByDesc('qty_base')->orderBy('s.id')->pluck('qty_base', 's.id')->map(fn ($q) => Num::parse((string) $q, Num::QTY));

        return ($have[(string) $main->getKey()] ?? 0) >= $qty || (int) $have->first() < $qty ? (string) $main->getKey() : (string) $have->keys()->first();
    }

    /** The item that stands for work or for parts of no stock; made at the first need. */
    private function ownItem(string $key): Item
    {
        $find = fn () => Item::withoutGlobalScope('business')->where('business_id', $this->business->getKey())->where('details->service_books', $key)->first();
        $item = $find();

        if ($item === null) {
            Business::query()->whereKey($this->business->getKey())->lockForUpdate()->first();
            $item = $find() ?? tap(new Item, fn (Item $i) => $i->forceFill(self::OWN_ITEMS[$key] + [
                'business_id' => $this->business->getKey(), 'base_unit_id' => Unit::query()->where('key', 'piece')->value('id'), 'track_stock' => false,
                'category_id' => ProductCategory::query()->where('key', 'other')->value('id') ?? ProductCategory::query()->value('id'), 'details' => ['service_books' => $key],
            ])->save());
        } elseif ($item->status !== Item::ACTIVE) {
            $item->forceFill(['status' => Item::ACTIVE, 'archived_at' => null])->save();
        }

        return $item;
    }

    /** Who owes it: the customer of the job card, or the one with the buyer's mobile, or a new one. */
    private function party(): string
    {
        $card = $this->book->operation;
        $party = self::customer($this->business, (string) $this->booking->buyer_mobile, (string) $this->booking->buyer_name, $card->party_id === null ? null : (string) $card->party_id);

        if ((string) $card->party_id !== (string) $party->getKey()) {
            $card->forceFill(['party_id' => $party->getKey()])->save();
        }

        return (string) $party->getKey();
    }

    /** The customer with this id, or the one with this mobile, or a new one. Also for yearly contracts (M81.16, batch 48). */
    public static function customer(Business $business, string $mobile, string $name, ?string $known = null): Party
    {
        $parties = Party::withoutGlobalScope('business')->where('business_id', $business->getKey());
        $party = $known === null ? null : (clone $parties)->find($known);
        $party ??= $mobile === '' ? null : (clone $parties)->where('status', Party::ACTIVE)->where('mobile', $mobile)->orderBy('created_at')->first();

        if ($party === null) {
            $party = new Party(['name' => mb_substr($name, 0, 100), 'mobile' => $mobile === '' ? null : $mobile]);
            $party->business_id = $business->getKey();
            $party->save();
            Audit::record('core.party.party.created', $party, summary: __('sales.audit.party_added', ['name' => $party->name], 'bn'), business: $business);
        }

        $party->roles()->firstOrCreate(['role_key' => 'customer']);

        return $party;
    }

    /** How much of a sum closes the sale; the rest is HisabDali's fee. */
    private static function shareOf(?Voucher $sale, int $paisa): int
    {
        return $sale === null ? 0 : min($paisa, SalesBook::openOn($sale));
    }

    /** The day it happened, or today when that day is closed and the owner chose so. */
    private function day(\DateTimeInterface $at): string
    {
        $day = Carbon::instance($at)->setTimezone('Asia/Dhaka')->toDateString();
        $closed = $this->business->getAttribute('lock_date');

        return $this->book->today && $closed !== null && $day <= Carbon::parse($closed)->toDateString() ? now('Asia/Dhaka')->toDateString() : $day;
    }

    private static function uuid(BookEntry $entry): string
    {
        $about = $entry->kind === BookEntry::LET_OFF ? $entry->getKey() : ($entry->service_bill_payment_id ?? $entry->service_bill_id.'.'.$entry->kind);

        return Uuid::uuid5(Uuid::uuid5(Uuid::NAMESPACE_URL, 'hisabdali.service_books'), (string) $about)->toString();
    }
}
