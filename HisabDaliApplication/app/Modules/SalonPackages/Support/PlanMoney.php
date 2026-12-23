<?php

namespace App\Modules\SalonPackages\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Support\CreditLimit;
use App\Modules\Pos\Support\PosSale;
use App\Modules\Sales\Support\SaleBuilder;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\SalonPackages\Support\Types\SalonPlanType;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Carbon;

/** M42.03 The vouchers of packages and cards; Packages and Cards say when. Added by hand (batch 26). */
final class PlanMoney
{
    public static function today(): string
    {
        return Carbon::now('Asia/Dhaka')->toDateString();
    }

    /**
     * Something sold (PK or MF): money now, the rest on the customer's
     * account within the credit limit. A row without a sum, or auto_pay,
     * means "all of it"; what is handed over too much is change.
     *
     * @param  array<string, mixed>  $data  payments [account_id, amount], auto_pay, override_reason, notes
     * @return array{0: Voucher, 1: int} voucher, change
     *
     * @throws PlanException|\App\Modules\Sales\Support\SalesException|\Throwable
     */
    public static function sold(Business $business, string $type, string $code, int $paisa, string $partyId, array $data, string $key, string $userId): array
    {
        $rows = array_values((array) ($data['payments'] ?? []));

        if (! empty($data['auto_pay']) && count($rows) === 1) {
            $rows[0]['amount'] = Money::toTaka($paisa);
        }

        [$rows, , $change] = PosSale::payments($rows, $paisa, (string) SalesBook::cashAccountId($business));
        $lines = SaleBuilder::moneyLines($business, $rows);
        $due = $paisa - array_sum(array_column($lines, 'amount_paisa'));
        $header = ['voucher_date' => self::today(), 'party_id' => $partyId, 'notes' => $data['notes'] ?? null, 'client_uuid' => $key];

        if (($credit = CreditLimit::check($business, $partyId, $due, $userId, $data['override_reason'] ?? null)) !== null) {
            $header += ['flags' => [CreditLimit::FLAG], 'meta' => [CreditLimit::FLAG => $credit]];
        }

        return [Vouchers::create($business, $type, $header, [self::line($business, $code, 'credit', $paisa), ...$lines], $userId), $change];
    }

    /**
     * What is taken out of 2160 or 4958 again: money back, set against dues,
     * and what the salon keeps.
     *
     * @throws PlanException|\Throwable
     */
    public static function out(Business $business, string $type, string $code, int $paisa, string $partyId, int $back, ?string $accountId, int $kept, ?string $notes, string $userId): Voucher
    {
        $lines = [self::line($business, $code, 'debit', $paisa)];
        $kept > 0 && $lines[] = self::line($business, SalonPlanType::KEPT, 'credit', $kept);

        if ($back > 0) {
            $lines = [...$lines, ...SaleBuilder::moneyLines($business, [['account_id' => $accountId, 'amount' => Money::toTaka($back)]], 'back')];
        }

        return Vouchers::create($business, $type, ['voucher_date' => self::today(), 'party_id' => $partyId, 'notes' => $notes], $lines, $userId);
    }

    /** What the customer owes now (never below zero). */
    public static function due(Business $business, string $partyId): int
    {
        return max(0, SalesBook::receivable((string) $business->getKey(), $partyId));
    }

    /** @return array<string, mixed> */
    public static function line(Business $business, string $code, string $side, int $paisa): array
    {
        return ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => (string) SystemAccounts::ensure($business, $code)->getKey(), 'side' => $side, 'amount_paisa' => $paisa];
    }
}
