<?php

namespace App\Modules\Vat\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\CoreReports\Support\Fmt;
use Illuminate\Support\Facades\DB;

/**
 * M13.18 The monthly VAT registers and summary, read from the posted
 * vouchers' line meta (meta.vat), never written:
 *  - sales register (Mushak 6.2 style): sales less sales returns;
 *  - purchase register (Mushak 6.1 style): purchases less purchase returns;
 *  - summary (Mushak 9.1 style, a summary for the owner's own return, not
 *    a filing): output VAT, input VAT, net payable, and the movement of
 *    the two VAT accounts in the ledger as a cross-check.
 * Only posted vouchers that carry VAT data count; a reversed voucher drops
 * out of every month (how a reversal in a later month is shown is to be
 * confirmed). Added by hand.
 */
final class VatRegisters
{
    public const TYPES = [
        'sales' => ['sale' => 1, 'sale_return' => -1],
        'purchase' => ['purchase' => 1, 'purchase_return' => -1],
    ];

    /**
     * Rows of one register between two dates (Y-m-d), oldest first.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array{taxable: int, exempt: int, zero: int, vat: int, total: int}}
     */
    public static function register(Business $business, string $side, string $from, string $to): array
    {
        $types = self::TYPES[$side];
        $vouchers = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('voucher_type', array_keys($types))->where('status', Voucher::POSTED)
            ->whereBetween('voucher_date', [$from, $to])
            ->with(['party' => fn ($q) => $q->withoutGlobalScope('business')])
            ->orderBy('voucher_date')->orderBy('number')->get();

        $lines = VoucherLine::withoutGlobalScope('business')->whereIn('voucher_id', $vouchers->pluck('id'))
            ->where('line_kind', VoucherLine::ITEM)->get()->groupBy('voucher_id');
        $bins = VatParties::bins($business, $vouchers->pluck('party_id')->filter()->map(fn ($id) => (string) $id)->all());

        $rows = [];
        $totals = ['taxable' => 0, 'exempt' => 0, 'zero' => 0, 'vat' => 0, 'total' => 0];
        foreach ($vouchers as $voucher) {
            $sum = ['taxable' => 0, 'exempt' => 0, 'zero' => 0, 'vat' => 0, 'total' => 0];
            $seen = false;
            foreach ($lines->get($voucher->id, collect()) as $line) {
                $vat = VatLines::of($line);
                if ($vat === null || $vat['kind'] === 'none') {
                    continue;
                }
                $seen = true;
                $net = $line->netPaisa();
                $value = VatMath::valueWithoutVat($net, (int) $vat['vat_paisa'], (bool) $vat['inclusive']);
                $bucket = match ($vat['kind']) {
                    'exempt' => 'exempt',
                    'zero' => 'zero',
                    default => 'taxable',
                };
                $sum[$bucket] += $value;
                $sum['vat'] += (int) $vat['vat_paisa'];
                $sum['total'] += VatMath::withVat($net, (int) $vat['vat_paisa'], (bool) $vat['inclusive']);
            }
            if (! $seen) {
                continue;
            }
            $sign = $types[$voucher->voucher_type];
            $row = [
                'voucher' => $voucher,
                'date' => $voucher->voucher_date->toDateString(),
                'number' => (string) $voucher->number,
                'type' => (string) $voucher->voucher_type,
                'party' => $voucher->party?->name,
                'bin' => $voucher->party_id ? ($bins[(string) $voucher->party_id] ?? null) : null,
            ];
            foreach ($sum as $key => $value) {
                $row[$key] = $sign * $value;
                $totals[$key] += $sign * $value;
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * The month's summary: output and input VAT from the registers, net
     * payable (a negative net is input VAT left over), and the ledger
     * movement of the VAT accounts in the same dates.
     *
     * @return array<string, int|bool>
     */
    public static function summary(Business $business, string $from, string $to): array
    {
        $sales = self::register($business, 'sales', $from, $to)['totals'];
        $purchases = self::register($business, 'purchase', $from, $to)['totals'];
        $ledger = self::ledger($business, $from, $to);
        $net = $sales['vat'] - $purchases['vat'];

        return [
            'sales_taxable' => $sales['taxable'],
            'sales_exempt' => $sales['exempt'],
            'sales_zero' => $sales['zero'],
            'output_vat' => $sales['vat'],
            'purchase_taxable' => $purchases['taxable'],
            'purchase_exempt' => $purchases['exempt'] + $purchases['zero'],
            'input_vat' => $purchases['vat'],
            'net' => $net,
            'payable' => max(0, $net),
            'carried' => max(0, -$net),
            'ledger_output' => $ledger['output'],
            'ledger_input' => $ledger['input'],
            'ledger_matches' => $ledger['output'] === $sales['vat'] && $ledger['input'] === $purchases['vat'],
        ];
    }

    /** Net credit on the output VAT account and net debit on the input VAT account between the dates. */
    public static function ledger(Business $business, string $from, string $to): array
    {
        $codes = [VatSettings::account('output') => 'output', VatSettings::account('input') => 'input'];
        $rows = DB::table('ledger_lines as ll')
            ->join('accounts as a', 'a.id', '=', 'll.account_id')
            ->where('ll.business_id', $business->getKey())
            ->whereIn('a.code', array_keys($codes))
            ->whereBetween('ll.entry_date', [$from, $to])
            ->groupBy('a.code')
            ->selectRaw('a.code, COALESCE(SUM(ll.debit), 0) AS dr, COALESCE(SUM(ll.credit), 0) AS cr')
            ->get();

        $out = ['output' => 0, 'input' => 0];
        foreach ($rows as $r) {
            $side = $codes[(string) $r->code];
            $out[$side] = $side === 'output' ? (int) $r->cr - (int) $r->dr : (int) $r->dr - (int) $r->cr;
        }

        return $out;
    }

    /** Report columns of a register (money columns hide without the money key). */
    public static function columns(string $side): array
    {
        $p = 'vat.registers.col.';

        return [
            ['key' => 'date', 'label' => __($p.'date')],
            ['key' => 'number', 'label' => __($p.($side === 'sales' ? 'invoice' : 'bill'))],
            ['key' => 'type', 'label' => __($p.'type')],
            ['key' => 'party', 'label' => __($p.($side === 'sales' ? 'buyer' : 'supplier'))],
            ['key' => 'bin', 'label' => __($p.'bin')],
            ['key' => 'taxable', 'label' => __($p.'taxable'), 'money' => true, 'align' => 'right'],
            ['key' => 'exempt', 'label' => __($p.'exempt'), 'money' => true, 'align' => 'right'],
            ['key' => 'zero', 'label' => __($p.'zero'), 'money' => true, 'align' => 'right'],
            ['key' => 'vat', 'label' => __($p.'vat'), 'money' => true, 'align' => 'right'],
            ['key' => 'total', 'label' => __($p.'total'), 'money' => true, 'align' => 'right'],
        ];
    }

    /** Display rows of a register, with a link to each voucher. */
    public static function present(array $rows): array
    {
        $routes = ['sale' => ['panel.sales.show', 'sale'], 'sale_return' => ['panel.sale_returns.show', 'saleReturn'],
            'purchase' => ['panel.purchases.show', 'purchase'], 'purchase_return' => ['panel.purchases.return_show', 'purchaseReturn']];

        return array_map(function (array $r) use ($routes) {
            [$route, $param] = $routes[$r['type']];

            return [
                'date' => Fmt::date($r['date']),
                'number' => \App\Support\Display::digits($r['number']),
                'type' => __('vat.registers.types.'.$r['type']),
                'party' => $r['party'] ?? __('vat.registers.cash'),
                'bin' => $r['bin'] ? \App\Support\Display::digits($r['bin']) : '—',
                'taxable' => Fmt::money($r['taxable']),
                'exempt' => Fmt::money($r['exempt']),
                'zero' => Fmt::money($r['zero']),
                'vat' => Fmt::money($r['vat']),
                'total' => Fmt::money($r['total']),
                'url' => route($route, [$param => $r['voucher']]),
            ];
        }, $rows);
    }

    /** The totals row of a register. */
    public static function presentTotals(array $totals): array
    {
        return [
            'date' => __('vat.registers.total'),
            'taxable' => Fmt::money($totals['taxable']),
            'exempt' => Fmt::money($totals['exempt']),
            'zero' => Fmt::money($totals['zero']),
            'vat' => Fmt::money($totals['vat']),
            'total' => Fmt::money($totals['total']),
        ];
    }

    /** The summary as report rows (line, amount), for the page and the file. */
    public static function summaryRows(array $s): array
    {
        $p = 'vat.summary.rows.';
        $rows = [
            ['line' => __($p.'sales_taxable'), 'amount' => Fmt::money($s['sales_taxable'])],
            ['line' => __($p.'sales_exempt'), 'amount' => Fmt::money($s['sales_exempt'])],
            ['line' => __($p.'sales_zero'), 'amount' => Fmt::money($s['sales_zero'])],
            ['line' => __($p.'output_vat'), 'amount' => Fmt::money($s['output_vat'])],
            ['line' => __($p.'purchase_taxable'), 'amount' => Fmt::money($s['purchase_taxable'])],
            ['line' => __($p.'purchase_exempt'), 'amount' => Fmt::money($s['purchase_exempt'])],
            ['line' => __($p.'input_vat'), 'amount' => Fmt::money($s['input_vat'])],
            ['line' => __($p.'payable'), 'amount' => Fmt::money($s['payable'])],
            ['line' => __($p.'carried'), 'amount' => Fmt::money($s['carried'])],
            ['line' => __($p.'ledger_output'), 'amount' => Fmt::money($s['ledger_output'])],
            ['line' => __($p.'ledger_input'), 'amount' => Fmt::money($s['ledger_input'])],
        ];

        return $rows;
    }
}
