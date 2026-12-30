<?php

namespace App\Modules\UsedPhones\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Ledger\Support\BooksLock;
use App\Modules\Ledger\Support\Money;
use App\Modules\Parties\Models\Party;
use App\Modules\Purchases\Support\PurchaseBook;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesService;
use App\Modules\SetOffs\Support\SetOffs;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Models\UsedPhoneExchange;
use App\Support\Audit\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M63.04 An old phone in, a new or used one out, on one form: an ordinary
 * purchase from the customer on credit, an ordinary sale with its IMEI, a
 * set-off for the part both have in common, and the money that is left either
 * way. All of it in one transaction. It is taken back whole (undo()); one part
 * alone is refused from whatever page (UsedKeeper). Added by hand (batch 38).
 */
final class Exchanges
{
    /** The exchange that is being taken back now: its own vouchers may go. */
    private static ?string $undoing = null;

    /**
     * $data as UsedBook::buy() takes it (price = value of the old phone), and
     * out: number, item_id, qty, price of what goes out; money (taka the
     * customer pays now, empty = all that is left), back (taka the customer
     * gets now, empty = all), account_id, override_reason.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws PhoneShopException and those of Vouchers, Purchases, Sales, SetOffs and Serials
     */
    public static function make(Business $b, array $data, string $userId, ?UploadedFile $photo = null): UsedPhoneExchange
    {
        $path = SellerPapers::keepPhoto($b, $photo);

        try {
            return DB::transaction(function () use ($b, $data, $userId, $path) {
                if (($again = UsedBook::sent($b, $data)) !== null) {
                    SellerPapers::drop($path);

                    return $again->exchange ?? throw new PhoneShopException('used_phones.form');
                }

                $party = UsedBook::seller($b, $data, 'customer');
                BooksLock::take((string) $b->getKey());
                // The person before the rest, as SetOffs does.
                Party::query()->withoutGlobalScope('business')->whereKey($party->getKey())->lockForUpdate()->first();
                $out = SellRow::of($b, (array) $data['out'], 'out');
                $phone = UsedBook::take($b, $party, $data, $userId, 'exchange', [], $path);
                $value = (int) $phone->voucher->total_paisa;
                $day = $phone->bought_on->toDateString();
                $sale = self::sell($b, $party, $out, $value, $data, $day, $userId);
                $common = min($value, (int) $sale->due_paisa);
                $open = SetOffs::open($b, (string) $party->getKey(), $day);
                $common = min($common, $open['owed'], $open['goods']);
                $setOff = $common <= 0 ? null : SetOffs::write($b, (string) $party->getKey(), ['form_key' => (string) Str::uuid(), 'done_on' => $day, 'goods_paisa' => $common, 'note' => __('used_phones.exchange.paper', [], 'bn')], $userId);
                $row = new UsedPhoneExchange;
                $row->forceFill([
                    'business_id' => $b->getKey(), 'used_phone_id' => $phone->getKey(), 'party_id' => $party->getKey(), 'done_on' => $day, 'purchase_voucher_id' => $phone->voucher_id, 'sale_voucher_id' => $sale->getKey(),
                    'set_off_voucher_id' => $setOff?->getKey(), 'money_voucher_id' => self::back($b, $party, $phone, $value - (int) $sale->total_paisa, $data, $day, $userId)?->getKey(), 'form_key' => strtolower((string) $data['form_key']), 'created_by' => $userId,
                ])->save();
                Audit::record('commerce.phone_shop.used.exchanged', $phone, summary: (string) __('used_phones.audit.exchanged', ['name' => $phone->label()], 'bn'), meta: ['sale' => (string) $sale->getKey()], business: $b);

                return $row;
            }, 2);
        } catch (\Throwable $e) {
            SellerPapers::drop($path);

            throw $e;
        }
    }

    /** All its vouchers go, the last one first. @throws PhoneShopException undone_already and those of Vouchers and Sales */
    public static function undo(Business $b, UsedPhoneExchange $exchange, string $reason, string $userId): void
    {
        DB::transaction(function () use ($b, $exchange, $reason, $userId) {
            UsedBook::lock($b);
            $row = UsedPhoneExchange::query()->withoutGlobalScope('business')->where('business_id', $b->getKey())->lockForUpdate()->findOrFail($exchange->getKey());
            $row->state === 'open' || throw new PhoneShopException('used_phones.undone_already');
            self::$undoing = (string) $row->getKey();

            try {
                foreach (['money', 'setOff', 'sale', 'purchase'] as $part) {
                    $voucher = $row->{$part}()->first();

                    if ($voucher === null || $voucher->status !== Voucher::POSTED) {
                        continue;
                    }

                    match ($part) {
                        'sale' => SalesService::reverseSale($voucher, $reason, $userId), 'setOff' => SetOffs::undo($voucher, $reason, $userId), default => PurchaseBook::reverse($voucher, $reason, $userId)
                    };
                }
            } finally {
                self::$undoing = null;
            }

            $row->forceFill(['state' => 'undone', 'undone_at' => now(), 'undone_reason' => mb_substr($reason, 0, 200)])->save();
            $exchange->setRawAttributes($row->getAttributes(), true);
            Audit::record('commerce.phone_shop.used.exchange_undone', $row->phone, summary: (string) __('used_phones.audit.exchange_undone', ['name' => $row->phone->label()], 'bn'), business: $b);
        });
    }

    /** The exchange a voucher is a part of and that stands, unless it is being taken back just now. */
    public static function holding(Voucher $voucher): ?UsedPhoneExchange
    {
        $id = (string) $voucher->getKey();
        $column = ['purchase' => 'purchase_voucher_id', 'sale' => 'sale_voucher_id', 'party_set_off' => 'set_off_voucher_id', 'supplier_payment' => 'money_voucher_id'][$voucher->voucher_type] ?? null;
        $row = $column === null ? null : UsedPhoneExchange::query()->withoutGlobalScope('business')->where($column, $id)->where('state', 'open')->first();

        return $row === null || self::$undoing === (string) $row->getKey() ? null : $row;
    }

    /** The common sale; what the old phone pays is no new credit (settled_paisa). @param array<string, mixed> $out @param array<string, mixed> $data */
    private static function sell(Business $b, Party $party, array $out, int $value, array $data, string $day, string $userId): Voucher
    {
        $input = ['voucher_date' => $day, 'party_id' => (string) $party->getKey(), 'items' => [$out], 'override_reason' => $data['override_reason'] ?? null, 'settled_paisa' => $value, 'extra_meta' => ['used_phone_exchange' => true]];
        // With VAT on top the total is known only once it is built.
        $total = SaleBuilder::build($b, $input)['totals'];
        $rest = max(0, (int) ($total['total'] ?? 0) - $value);
        $pays = filled($data['money'] ?? null) ? Money::toPaisa((string) $data['money']) : $rest;
        $pays <= $rest || throw new PhoneShopException('used_phones.too_much', ['left' => Money::show($rest)], 'money');
        $input['payments'] = $pays > 0 ? [['account_id' => $data['account_id'] ?? null, 'amount' => Money::toTaka($pays)]] : [];

        return SalesService::createSale($b, $input, $userId)[0];
    }

    /** The old phone was worth more: money to the customer, or it stays owed to him. @param array<string, mixed> $data */
    private static function back(Business $b, Party $party, UsedPhone $phone, int $over, array $data, string $day, string $userId): ?Voucher
    {
        if ($over <= 0) {
            return null;
        }

        $gives = filled($data['back'] ?? null) ? Money::toPaisa((string) $data['back']) : $over;
        $gives <= $over || throw new PhoneShopException('used_phones.too_much', ['left' => Money::show($over)], 'back');

        return $gives <= 0 ? null : PurchaseBook::payment($b, ['party_id' => (string) $party->getKey(), 'voucher_date' => $day, 'payments' => [['account_id' => $data['account_id'] ?? null, 'amount' => Money::toTaka($gives)]], 'purchase_ids' => [(string) $phone->voucher_id]], $userId);
    }
}
