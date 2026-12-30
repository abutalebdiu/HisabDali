<?php

namespace App\Modules\FishSales\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\FishSales\Models\FishSale;
use App\Modules\FishSales\Models\FishSaleCost;
use App\Modules\FishSales\Models\FishSaleRow;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\ChartTemplates;
use App\Modules\LivestockBooks\Support\LivestockBooksSettings;
use App\Modules\Stock\Support\Num;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Support\Facades\DB;

/**
 * M85.04 Net, labour, ice, carriage and other costs of a harvest that the
 * farmer paid himself: one ordinary expense for each cycle, shared by the
 * kilos that came out of it (the price may not be known yet). The only writer
 * of fish_sale_costs; whether one stands is read from its voucher, so taking
 * it back on the page of expenses is enough. Added by hand (batch 47).
 */
final class HarvestCosts
{
    /**
     * $data: form_key, day, parts [net|labour|ice|carriage|other => paisa], account_id. Nothing is written when there is no sum.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FishSaleException cost_account, undone, before_sent
     */
    public static function write(Business $business, FishSale $sale, array $data, ?string $userId): void
    {
        $parts = array_filter(array_map('intval', array_intersect_key((array) $data['parts'], FishSaleSettings::COSTS)), fn (int $p) => $p > 0);

        if ($parts === []) {
            return;
        }
        if (blank($data['account_id'] ?? null)) {
            throw new FishSaleException('cost_account', [], 'cost_account_id');
        }

        DB::transaction(function () use ($business, $sale, $data, $userId, $parts) {
            $row = FishSales::hold($sale);
            $row->isUndone() && throw new FishSaleException('undone');

            if ($row->costs()->where('form_key', $data['form_key'])->exists()) {
                return;
            }

            $of = $row->rows()->with('batch')->get()->groupBy(fn (FishSaleRow $r) => (string) $r->livestock_batch_id);
            $kilos = $of->map(fn ($rows) => $rows->sum(fn (FishSaleRow $r) => Num::parse((string) $r->kg, Num::QTY)))->all();
            $shares = array_map(fn (int $total) => Parts::split($total, $kilos), $parts);
            $accounts = array_map(fn (string $code) => self::account($business, $code), array_intersect_key(FishSaleSettings::COSTS, $parts));

            foreach ($of as $batchId => $rows) {
                $mine = array_filter(array_map(fn (array $s) => $s[$batchId], $shares));

                if ($mine === []) {
                    continue;
                }

                $voucher = CategoryVouchers::record($business, 'expense', [
                    'voucher_date' => $data['day'], 'operation_id' => $rows->first()->batch->operation_id, 'notes' => (string) __('fish_sales.cost_note', ['n' => $row->serial], 'bn'),
                    'lines' => array_map(fn (string $part, int $paisa) => ['account_id' => $accounts[$part], 'amount_paisa' => $paisa, 'description' => (string) __('fish_sales.costs.'.$part, [], 'bn')], array_keys($mine), $mine),
                    'payments' => [['account_id' => $data['account_id'], 'amount_paisa' => array_sum($mine)]],
                ], $userId);
                (new FishSaleCost)->forceFill(['business_id' => $row->business_id, 'fish_sale_id' => $row->getKey(), 'form_key' => $data['form_key'], 'livestock_batch_id' => $batchId, 'voucher_id' => $voucher->getKey(), 'parts' => $mine])->save();
            }
        });
    }

    /** Costs that stand, with the voucher that holds now (one put right on the page of expenses counts in place of the first). @param list<string> $saleIds @return list<array{sale_id: string, batch_id: string, voucher: Voucher, parts: ?array<string, int>}> parts: null when it was put right */
    public static function standing(array $saleIds): array
    {
        $out = [];

        foreach ($saleIds === [] ? [] : FishSaleCost::query()->withoutGlobalScope('business')->whereIn('fish_sale_id', $saleIds)->with('voucher.lines')->orderBy('created_at')->get() as $cost) {
            $voucher = $cost->voucher;

            while ($voucher !== null && ! $voucher->isPosted()) {
                $voucher = Voucher::query()->withoutGlobalScope('business')->where('ref_voucher_id', $voucher->getKey())->where('voucher_type', 'expense')->with('lines')->first();
            }

            $voucher === null || $out[] = ['sale_id' => (string) $cost->fish_sale_id, 'batch_id' => (string) $cost->livestock_batch_id, 'voucher' => $voucher, 'parts' => $voucher->is($cost->voucher) ? $cost->parts : null];
        }

        return $out;
    }

    /** For FishSales::release(), inside its transaction. */
    public static function release(FishSale $sale, string $reason, ?string $userId): void
    {
        foreach (self::standing([(string) $sale->getKey()]) as $cost) {
            Vouchers::reverse($cost['voucher'], $reason, $userId);
        }
    }

    /** The heading of a cost on the chart of this business: wages have one only on the chart of a farm, elsewhere they stand with other costs. */
    private static function account(Business $business, string $code): string
    {
        $farm = ChartTemplates::templateFor($business->type) === 'farm';
        $code = in_array($code, ['commission', 'transport'], true) || ! $farm ? LivestockBooksSettings::account($business, $code === 'transport' ? 'transport' : 'commission') : $code;

        return (string) Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', $code)->value('id');
    }
}
