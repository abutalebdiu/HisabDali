<?php

namespace App\Modules\Hatchery\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Livestock\Support\Records;
use App\Modules\LivestockBooks\Models\LivestockTrade;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\LivestockBooks\Support\Trades;
use App\Modules\Vouchers\Support\Vouchers;

/**
 * M85.05 The one voucher of what a hatchery sells: livestock_sale (LS, 4985),
 * a line for each row with the round (or the pond of the brood fish) on it;
 * carriage paid by oneself is shared over the rounds by worth, to the paisa.
 * A walk-in pays all; what is owed needs a name. Added by hand (batch 47).
 */
final class HatchMoney
{
    /**
     * $rows: amount_paisa, words, operation_id or asset_id. $data: day,
     * party_id or party_name, pay (now|part|due), paid_paisa,
     * payment_account_id, carriage_paisa, note, meta.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $data
     *
     * @throws HatchException amount, paid, party, account
     */
    public static function sale(Business $business, array $rows, array $data, ?string $userId): Voucher
    {
        $total = array_sum(array_column($rows, 'amount_paisa'));
        ($rows === [] || min(array_column($rows, 'amount_paisa')) <= 0) && throw new HatchException('amount', [], 'rate');
        $carriage = (int) ($data['carriage_paisa'] ?? 0);
        $paid = match ($data['pay'] ?? 'now') {
            'due' => 0, 'part' => (int) ($data['paid_paisa'] ?? 0), default => $total
        };
        $paid > $total && throw new HatchException('paid', ['total' => Money::show($total)], 'paid');
        $party = Trades::party($business, LivestockTrade::SALE, $data);
        $paid < $total && $party === null && throw new HatchException('party', [], 'party_id');
        ($paid > 0 || $carriage > 0) && blank($data['payment_account_id'] ?? null) && throw new HatchException('account', [], 'payment_account_id');
        $sold = (string) SystemAccounts::ensure($business, HatchSettings::SOLD)->getKey();
        $dims = fn (array $r) => array_filter(['operation_id' => $r['operation_id'] ?? null, 'asset_id' => $r['asset_id'] ?? null]);
        $lines = array_map(fn (array $r) => ['line_kind' => 'account', 'account_id' => $sold, 'amount_paisa' => (int) $r['amount_paisa'], 'description' => mb_substr((string) $r['words'], 0, 200)] + $dims($r), $rows);
        $paid > 0 && $lines[] = ['line_kind' => 'payment', 'account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $paid];

        foreach ($carriage > 0 ? self::shared($rows, $carriage) : [] as $r) {
            $lines[] = ['line_kind' => 'charge', 'account_id' => (string) SystemAccounts::ensure($business, LivestockBooksSettings::account($business, 'transport'))->getKey(), 'amount_paisa' => $r['paisa'], 'paid_from_account_id' => (string) $data['payment_account_id'],
                'description' => (string) __('livestock_books.fields.transport', [], 'bn')] + $dims($r);
        }

        $first = $rows[0];
        $same = count(array_unique(array_map(fn (array $r) => ($r['operation_id'] ?? '').'|'.($r['asset_id'] ?? ''), $rows))) === 1;
        $voucher = Vouchers::create($business, 'livestock_sale', [
            'voucher_date' => $data['day'], 'party_id' => $party, 'meta' => (array) ($data['meta'] ?? []),
            'notes' => mb_substr(implode(', ', array_filter([implode('; ', array_column($rows, 'words')), $data['note'] ?? null])), 0, 300),
        ] + ($same ? $dims($first) : []), $lines, $userId);
        $party !== null && $voucher->duePaisa() > 0 && CategoryVouchers::giveRole($party, 'customer');

        return $voucher;
    }

    /** Carriage by round, by worth. @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private static function shared(array $rows, int $carriage): array
    {
        $by = [];

        foreach ($rows as $r) {
            $key = ($r['operation_id'] ?? '').'|'.($r['asset_id'] ?? '');
            $by[$key] ??= $r;
            $by[$key]['weight'] = ($by[$key]['weight'] ?? 0) + (int) $r['amount_paisa'];
        }

        $by = array_values($by);

        return array_values(array_filter(array_map(fn (array $r, int $paisa) => ['paisa' => $paisa] + $r, $by, Records::split($carriage, array_column($by, 'weight'))), fn (array $r) => $r['paisa'] > 0));
    }
}
