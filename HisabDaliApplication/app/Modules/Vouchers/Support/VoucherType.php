<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Voucher;
use Illuminate\Support\Collection;

/**
 * M13.12 One kind of voucher (sale, purchase, transfer ...). The engine
 * (Vouchers) computes the totals, numbers, saves, moves stock and posts;
 * the type says what is allowed and what the voucher does to the books.
 *
 * Register a type in VoucherSettings::DEFAULTS['types'] (config
 * hisabdali.vouchers.types). Extend BaseVoucherType for the defaults and
 * the optional hooks (postingRule, subtotalMode, numberPrefix, auditPrefix).
 */
interface VoucherType
{
    /** The voucher_type value, e.g. 'sale'. */
    public function key(): string;

    /** Number prefix, e.g. 'SL' (FR-M13.12-06). */
    public function prefix(): string;

    /**
     * Throw VoucherException(code, Bangla message) when the voucher breaks a
     * rule. Lines are already numbered (line_no) but not saved; the voucher
     * has its totals, date, party and business_id, but no number or id yet.
     *
     * @param  Collection<int, \App\Models\VoucherLine>  $lines
     */
    public function check(Voucher $voucher, Collection $lines): void;

    /**
     * Ledger lines in Posting::post format: [accountCodeOrId => ['debit' => paisa] | ['credit' => paisa], …]
     * or the list form [['account' => '5140', 'debit' => 50000, 'party_id' => …], …].
     * Return [] when the voucher posts nothing.
     *
     * @param  Collection<int, \App\Models\VoucherLine>  $lines  saved lines
     */
    public function ledgerLines(Voucher $voucher, Collection $lines): array;

    /**
     * StockService::move rows for this voucher, [] when it moves no stock.
     *
     * @param  Collection<int, \App\Models\VoucherLine>  $lines  saved lines
     */
    public function stockMoves(Voucher $voucher, Collection $lines): array;
}
