<?php

namespace App\Modules\Ledger\Support;

use Illuminate\Support\Facades\DB;

/**
 * M13.11 The one lock everybody waits for who writes in the books of a
 * business. Whoever creates, takes back or corrects takes the rows in this
 * order, so two people at once wait for each other and never in a circle:
 *
 *  1. the paper it is about (an order, a stay, a batch: the parent row),
 *  2. the voucher that is taken back or given back against,
 *  3. the business, here,
 *  4. the person (parties, labour_workers), when money of one is counted,
 *  5. the stock (item_costs, then stock_balances, by item and store),
 *  6. the ledger.
 *
 * A module may take the business before its own papers (many do), as long as
 * all of it does so.
 *
 * FOR NO KEY UPDATE: one writer at a time, as with FOR UPDATE, but a row that
 * only points to the business (each insert holds its key) does not stand in
 * the way. With FOR UPDATE two people who had each saved a row of their own
 * before the voucher waited for each other. Taking it twice in one
 * transaction does no harm. Added by hand (batch 47).
 */
final class BooksLock
{
    public const MODE = 'for no key update';

    /**
     * How often a sale, a purchase, money or a taking back is tried when PostgreSQL still ends it for another's sake (40P01).
     * Only the outermost transaction tries again, all of it from the start: what it wrote is gone, SMS and notices wait for the commit.
     */
    public const ATTEMPTS = 3;

    /** Inside a transaction. Several businesses are always taken in the order of their ids. */
    public static function take(string ...$businessIds): void
    {
        DB::table('businesses')->whereIn('id', array_values(array_unique($businessIds)))->orderBy('id')->lock(self::MODE)->get(['id']);
    }
}
