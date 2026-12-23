<?php

namespace App\Modules\AirTickets\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\AirTickets\Models\AirTicketSale;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** M44.04 The vouchers of air tickets (TT, TU); Tickets and TicketChanges say when. Added by hand (batch 27). */
final class TicketMoney
{
    /** Customer, supplier, earned on tickets, loss on tickets, charges for cancelled ones. */
    public const DUE = '1100';

    public const PAYABLE = '2010';

    public const EARNED = '4956';

    public const LOSS = '5990';

    public const CHARGE = '4959';

    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    /**
     * Something the customer pays for (TT): the tickets of a sale, or other days. A row without a sum, or auto_pay,
     * means "all of it"; what is handed over too much is change.
     *
     * @param  array<string, mixed>  $data  payments [account_id, amount], auto_pay, override_reason, notes, day, key, ref
     * @param  list<array{0: int, 1: int}>  $sums  price and cost of every ticket: what one earns never hides what another one loses
     * @return array{0: Voucher, 1: int} voucher, change
     *
     * @throws \Throwable
     */
    public static function sold(Business $business, AirTicketSale $sale, array $sums, array $data, string $userId): array
    {
        [$price, $about] = self::about($sale, $sums);
        [$lines, $change, $paid] = self::moneyIn($business, $price, $data);
        $header = self::header($sale, ['notes' => $data['notes'] ?? null, 'voucher_date' => $data['day'], 'client_uuid' => $data['key'] ?? null, 'ref_voucher_id' => $data['ref'] ?? null], $about);

        if (($credit = CreditLimit::check($business, $sale->party_id, $price - $paid, $userId, $data['override_reason'] ?? null)) !== null) {
            $header['flags'] = [CreditLimit::FLAG];
            $header['meta'][CreditLimit::FLAG] = $credit;
        }

        return [Vouchers::create($business, 'air_ticket', $header, [self::customerLine($business, 'debit', $price), ...$lines], $userId), $change];
    }

    /**
     * The voucher of a sale again without one of its tickets; money over the new sum goes back.
     *
     * @param  list<array{0: int, 1: int}>  $sums  of the tickets that stay
     * @return array{0: Voucher, 1: int} the new voucher, money to hand back
     *
     * @throws \Throwable
     */
    public static function less(Business $business, AirTicketSale $sale, Voucher $old, array $sums, string $reason, string $userId): array
    {
        [$price, $about] = self::about($sale, $sums);
        $rows = $old->lines()->where('line_kind', VoucherLine::PAYMENT)->get()->map(fn (VoucherLine $l) => ['account_id' => (string) $l->account_id, 'amount' => Money::toTaka((int) $l->amount_paisa)])->all();
        [$rows, , $back] = PosSale::payments($rows, $price, (string) SalesBook::cashAccountId($business));
        $header = self::header($sale, ['voucher_date' => $old->voucher_date->toDateString(), 'notes' => $old->notes, 'flags' => (array) $old->flags], $about
            + array_intersect_key((array) $old->meta, [CreditLimit::FLAG => 1]));

        return [Vouchers::correct($old, $reason, $header, [self::customerLine($business, 'debit', $price), ...self::rows($rows)], $userId), $back];
    }

    /**
     * Something given back (TU).
     *
     * @param  array<string, int>  $sums  airline_paisa, charge_paisa, earned_back_paisa, loss_paisa, customer_paisa
     *
     * @throws \Throwable
     */
    public static function refunded(Business $business, AirTicketSale $sale, array $sums, int $money, ?string $accountId, ?string $notes, string $userId): Voucher
    {
        $lines = $money > 0 ? SaleBuilder::moneyLines($business, [['account_id' => $accountId, 'amount' => Money::toTaka($money)]], 'money') : [];
        $meta = ['supplier_id' => (string) $sale->supplier_id] + array_diff_key($sums, ['customer_paisa' => 1]);

        return Vouchers::create($business, 'air_ticket_refund', self::header($sale, ['voucher_date' => self::today(), 'notes' => $notes, 'ref_voucher_id' => $sale->voucher_id], $meta), [self::customerLine($business, 'credit', $sums['customer_paisa']), ...$lines], $userId);
    }

    /** What the customer owes now for whatever reason (never below zero). */
    public static function due(Business $business, ?string $partyId): int
    {
        return $partyId === null ? 0 : max(0, SalesBook::receivable((string) $business->getKey(), $partyId));
    }

    public static function isParty(string $businessId, string $partyId): bool
    {
        return Str::isUuid($partyId) && Party::query()->withoutGlobalScope('business')->where('business_id', $businessId)->whereKey($partyId)->exists();
    }

    public static function accountId(Business|string $business, string $code): string
    {
        return (string) SystemAccounts::ensure($business, $code)->getKey();
    }

    /** The whole price, and what the voucher keeps in its meta. @param list<array{0: int, 1: int}> $sums @return array{0: int, 1: array<string, mixed>} */
    private static function about(AirTicketSale $sale, array $sums): array
    {
        return [(int) array_sum(array_column($sums, 0)), [
            'supplier_id' => (string) $sale->supplier_id, 'cost_paisa' => (int) array_sum(array_column($sums, 1)),
            'earned_paisa' => (int) array_sum(array_map(fn (array $s) => max(0, $s[0] - $s[1]), $sums)), 'loss_paisa' => (int) array_sum(array_map(fn (array $s) => max(0, $s[1] - $s[0]), $sums)),
        ]];
    }

    /** @return array{0: list<array<string, mixed>>, 1: int, 2: int} lines, change, paid */
    private static function moneyIn(Business $business, int $price, array $data): array
    {
        $rows = array_values((array) ($data['payments'] ?? []));

        if (! empty($data['auto_pay']) && count($rows) === 1) {
            $rows[0]['amount'] = Money::toTaka($price);
        }

        [$rows, , $change] = PosSale::payments($rows, $price, (string) SalesBook::cashAccountId($business));
        $lines = SaleBuilder::moneyLines($business, $rows);

        return [$lines, $change, (int) array_sum(array_column($lines, 'amount_paisa'))];
    }

    /** Money that was taken before goes on standing on its own accounts, also when one is closed since. @return list<array<string, mixed>> */
    private static function rows(array $rows): array
    {
        return array_map(fn (array $r) => ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $r['account_id'], 'amount_paisa' => Money::toPaisa($r['amount'])], $rows);
    }

    /** @return array<string, mixed> */
    private static function customerLine(Business $business, string $side, int $paisa): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => self::accountId($business, self::DUE), 'side' => $side, 'amount_paisa' => $paisa];
    }

    /** @return array<string, mixed> */
    private static function header(AirTicketSale $sale, array $header, array $meta): array
    {
        return array_filter($header, fn ($v) => $v !== null) + ['party_id' => $sale->party_id, 'operation_id' => $sale->group?->operation_id, 'meta' => $meta + ['sale_id' => (string) $sale->getKey()]];
    }
}
