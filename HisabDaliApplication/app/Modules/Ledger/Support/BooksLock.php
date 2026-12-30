<?php

namespace App\Modules\Ledger\Support;

use Illuminate\Database\DeadlockException;
use Illuminate\Support\Facades\DB;
use PDOException;
use Throwable;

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
 *
 * Batch 48: whoever takes papers back holds the paper and the business
 * together or none of the two (papers()), so nobody waits for the business
 * with a paper in the hand that another, who has the business, asks for next.
 * What is left (two modules with their own papers in another order) PostgreSQL
 * ends for one of the two: isBusy() knows it, and that person reads a calm
 * sentence, from Vouchers::message() or from bootstrap/app.php.
 */
final class BooksLock
{
    public const MODE = 'for no key update';

    /**
     * How often a sale, a purchase, money or a taking back is tried when PostgreSQL still ends it for another's sake (40P01).
     * Only the outermost transaction tries again, all of it from the start: what it wrote is gone, SMS and notices wait for the commit.
     */
    public const ATTEMPTS = 3;

    /** How often papers() looks again before it waits in the order above. */
    private const ROUNDS = 25;

    /**
     * Inside a transaction: these vouchers and the business they are in, all
     * at once. When somebody else has one of them, what was taken is given
     * back, we wait with empty hands and look again.
     *
     * @param  list<string>  $voucherIds
     * @param  list<string>  $businessIds
     */
    public static function papers(array $voucherIds, array $businessIds): void
    {
        $sets = [['vouchers', array_values(array_unique($voucherIds)), 'for update'], ['businesses', array_values(array_unique($businessIds)), self::MODE]];
        $lock = fn (array $set, string $how = '') => DB::table($set[0])->whereIn('id', $set[1])->orderBy('id')->lock($set[2].$how)->get(['id'])->count() === count($set[1]);

        for ($i = 0; $i < self::ROUNDS; $i++) {
            // A savepoint: rolling back to it lets go of what was taken after it, and of nothing else.
            DB::beginTransaction();
            $taken = array_filter($sets, fn (array $set) => ! $lock($set, ' skip locked'));

            if ($taken === []) {
                DB::commit();

                return;
            }

            DB::rollBack();
            DB::beginTransaction();
            $there = $lock(reset($taken));
            DB::rollBack();

            if (! $there) {
                return; // one of them is not there at all: the caller says so
            }
        }

        array_map($lock, $sets);
    }

    /** Did PostgreSQL end this because two people waited for each other, or because a row was not to be had? */
    public static function isBusy(?Throwable $e): bool
    {
        for (; $e !== null; $e = $e->getPrevious()) {
            if ($e instanceof DeadlockException || ($e instanceof PDOException && in_array((string) $e->getCode(), ['40P01', '40001', '55P03'], true))) {
                return true;
            }
        }

        return false;
    }

    /** Inside a transaction. Several businesses are always taken in the order of their ids. */
    public static function take(string ...$businessIds): void
    {
        DB::table('businesses')->whereIn('id', array_values(array_unique($businessIds)))->orderBy('id')->lock(self::MODE)->get(['id']);
    }
}
