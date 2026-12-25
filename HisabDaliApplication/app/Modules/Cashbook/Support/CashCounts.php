<?php

namespace App\Modules\Cashbook\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Modules\Cashbook\Models\CashCount;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M13.02 Cash count "ক্যাশ মেলানো" (SRS R1 Part 4b M13.02, FR-M13.02-10 to
 * -13, BR-M13.02-05, -08).
 *
 *  - The book balance is the account's balance over all its lines dated on
 *    or before today, read under a row lock on the account (SELECT … FOR
 *    UPDATE), so two counts of one account run one after the other.
 *  - If it differs from the figure the form showed, nothing is saved
 *    (BookChanged, MSG-M13.02-15).
 *  - D = counted − book. D = 0: matched, no voucher. D ≠ 0 and "post" on:
 *    a cash_count voucher dated today (CashCountType: short Dr 5920 / Cr
 *    the account, over Dr the account / Cr 5920), status posted. D ≠ 0 and
 *    "post" off: recorded, no voucher.
 *  - A posted count is reversed through the voucher engine with a reason.
 */
final class CashCounts
{
    /** The book balance of the account today (the preview of "ক্যাশ মেলান"). */
    public static function book(Account $account): int
    {
        return $account->balance(LedgerReport::today());
    }

    /**
     * Save a count. $breakdown is a list of ['note' => int, 'count' => int].
     *
     * @throws BookChanged when the books moved since the preview
     */
    public static function save(Business $business, Account $account, int $countedPaisa, int $bookSeenPaisa, array $breakdown, bool $post, ?string $reason, ?string $userId): CashCount
    {
        return DB::transaction(function () use ($business, $account, $countedPaisa, $bookSeenPaisa, $breakdown, $post, $reason, $userId) {
            // FR-M13.02-10: the row lock on accounts serializes two counts of one account.
            $locked = Account::withoutGlobalScope('business')->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $book = self::book($locked);

            if ($book !== $bookSeenPaisa) {
                throw new BookChanged($book);
            }

            $difference = $countedPaisa - $book;
            $status = $difference === 0 ? CashCount::MATCHED : ($post ? CashCount::POSTED : CashCount::RECORDED);

            $count = new CashCount(['reason' => $difference === 0 ? null : ($reason !== null && $reason !== '' ? $reason : null)]);
            $count->forceFill([
                'business_id' => $business->getKey(),
                'account_id' => $locked->getKey(),
                'counted_on' => LedgerReport::today(),
                'book_balance_paisa' => $book,
                'counted_paisa' => $countedPaisa,
                'difference_paisa' => $difference,
                'breakdown' => array_values($breakdown),
                'post_difference' => $difference !== 0 && $post,
                // 'posted' needs its voucher (cash_counts_voucher_check), so that comes with the voucher below.
                'status' => $status === CashCount::POSTED ? CashCount::RECORDED : $status,
                'created_by' => $userId,
            ])->save();

            if ($status === CashCount::POSTED) {
                $differenceAccount = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
                    ->where('code', (string) CashbookSettings::get('difference_account'))->value('id');

                $voucher = Vouchers::create($business, (string) CashbookSettings::get('voucher_type'), [
                    'voucher_date' => LedgerReport::today(),
                    'notes' => $reason,
                    'meta' => ['cash_count_id' => (string) $count->getKey()],
                ], [
                    [
                        'line_kind' => 'payment',
                        'account_id' => (string) $locked->getKey(),
                        'amount_paisa' => abs($difference),
                    ],
                    [
                        'line_kind' => 'account',
                        'account_id' => $differenceAccount ? (string) $differenceAccount : null,
                        'amount_paisa' => abs($difference),
                        // BR-M13.02-05: debit 5920 when short, credit when over.
                        'side' => $difference < 0 ? 'debit' : 'credit',
                        'description' => $reason !== null ? mb_substr($reason, 0, 200) : null,
                    ],
                ], $userId);

                $count->forceFill(['voucher_id' => $voucher->getKey(), 'status' => CashCount::POSTED])->save();
                $count->setRelation('voucher', $voucher);
            }

            // Batch 32: in the log of a home stands that it was counted, not how much there was.
            $quiet = \App\Modules\Home\Support\Home::isPrivate($business);
            Audit::record('core.ledger.cashbook.counted', $count,
                summary: __($quiet ? 'cash_counts.audit.counted_quiet' : 'cash_counts.audit.counted', ['account' => $locked->name_bn, 'difference' => Money::signed($difference)], 'bn'),
                meta: ['status' => $status] + ($quiet ? [] : ['book_paisa' => $book, 'counted_paisa' => $countedPaisa, 'difference_paisa' => $difference]),
                business: $business);

            return $count;
        });
    }

    /** Reverse a posted count through M13.12 (FR-M13.02-13); its difference is back in the books. */
    public static function reverse(CashCount $count, string $reason, ?string $userId): CashCount
    {
        return DB::transaction(function () use ($count, $reason, $userId) {
            $locked = CashCount::withoutGlobalScope('business')->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->canReverse()) {
                throw new \LogicException('not_posted');
            }

            $voucher = Voucher::withoutGlobalScope('business')->findOrFail($locked->voucher_id);
            Vouchers::reverse($voucher, $reason, $userId);

            $locked->forceFill([
                'status' => CashCount::REVERSED,
                'reversal_reason' => $reason,
                'reversed_at' => now(),
                'reversed_by' => $userId,
            ])->save();

            Audit::record('core.ledger.cashbook.count_reversed', $locked,
                summary: __('cash_counts.audit.reversed', ['number' => $voucher->number], 'bn'),
                meta: ['reason' => $reason, 'voucher_id' => (string) $voucher->getKey()]);

            return $locked;
        });
    }
}
