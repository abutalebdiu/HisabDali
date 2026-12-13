<?php

namespace App\Modules\Vouchers\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Ledger\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * M13.08 Opening balances of money accounts (SRS R1 Part 4b FR-M13.08-04,
 * -05, -06, BR-M13.08-02, -04, -05). The person types what each account
 * really held at the end of a day; the books may already hold entries up
 * to that day, so only real − book is posted, as one opening_balance
 * voucher balanced on 3030.
 *
 *     OpeningBalances::preview($business, '2026-11-30');   // rows with the book figure
 *     OpeningBalances::save($business, '2026-11-30', [
 *         ['account_id' => $cash, 'actual_side' => 'debit', 'actual_paisa' => 1000000, 'book_seen_paisa' => -130000],
 *     ], 'নভেম্বরের শেষের হিসাব', $userId);
 *
 * Figures are signed debit-positive (money held, পাবো) and credit-negative
 * (an overdraft, দেবো). A row whose figure matches the books makes no line
 * (MSG-M13.08-03); when none makes a line nothing is saved (MSG-M13.08-04).
 * The book figures are read again under a lock at save; a change since the
 * page was shown refuses the save (book_changed, MSG-M13.08-09).
 *
 * Party rows (1100, 2010 …) are accepted by the type, but the panel page
 * sends money accounts only: a party's opening due is typed on the party
 * form and kept on the party row (Parties, BN-09) until party openings are
 * posted through this service.
 */
final class OpeningBalances
{
    /** The last day of last month (BR-M13.08-05). */
    public static function defaultDate(): string
    {
        return Carbon::now('Asia/Dhaka')->startOfMonth()->subDay()->toDateString();
    }

    /** Σ (debit − credit) on an account (and party) up to the end of a date, in paisa. */
    public static function book(string $businessId, string $accountId, ?string $partyId, string $date): int
    {
        $row = DB::table('ledger_lines')
            ->where('business_id', $businessId)->where('account_id', $accountId)
            ->when($partyId !== null, fn ($q) => $q->where('party_id', $partyId))
            ->where('entry_date', '<=', $date)
            ->selectRaw('COALESCE(SUM(debit), 0) AS d, COALESCE(SUM(credit), 0) AS c')
            ->first();

        return (int) ($row->d ?? 0) - (int) ($row->c ?? 0);
    }

    /**
     * One row per active payment account with its book figure, and the
     * earlier opening vouchers of the business.
     *
     * @return array{rows: list<array{account: Account, book: int}>, earlier: \Illuminate\Support\Collection}
     */
    public static function preview(Business $business, string $date): array
    {
        $accounts = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->where('is_payment_account', true)->where('status', Account::ACTIVE)->orderBy('code')->get();

        $rows = $accounts->map(fn (Account $a) => ['account' => $a, 'book' => self::book($business->getKey(), $a->getKey(), null, $date)])->all();

        $earlier = Voucher::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->ofType('opening_balance')->posted()->orderByDesc('voucher_date')->limit(10)->get();

        return ['rows' => $rows, 'earlier' => $earlier];
    }

    /**
     * Post the differences. Returns the voucher, and the count of rows that matched the books.
     *
     * @param  list<array{account_id: string, party_id?: ?string, actual_side: string, actual_paisa: int, book_seen_paisa: int, note?: ?string}>  $rows
     * @return array{0: Voucher, 1: int}
     */
    public static function save(Business $business, string $date, array $rows, ?string $notes = null, ?string $userId = null): array
    {
        if (count($rows) > (int) VoucherSettings::get('opening_rows_max')) {
            throw new VoucherException('too_many_lines', __('vouchers.errors.too_many_lines', ['max' => VoucherSettings::get('opening_rows_max')]));
        }

        return DB::transaction(function () use ($business, $date, $rows, $notes, $userId) {
            // One opening at a time per business (FR-M13.08-04): the second recomputes and sees the first.
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['opening:'.$business->getKey()]);
            } else {
                Business::query()->whereKey($business->getKey())->lockForUpdate()->first();
            }

            $lines = [];
            $changed = [];
            $same = 0;

            foreach (array_values($rows) as $i => $row) {
                $partyId = $row['party_id'] ?? null;
                $book = self::book($business->getKey(), (string) $row['account_id'], $partyId, $date);

                if ($book !== (int) $row['book_seen_paisa']) {
                    $changed[$i] = $book;

                    continue;
                }

                $actual = ($row['actual_side'] === 'credit' ? -1 : 1) * abs((int) $row['actual_paisa']);
                $d = $actual - $book;

                if ($d === 0) {
                    $same++;

                    continue;
                }

                $lines[] = [
                    'line_kind' => VoucherLine::ACCOUNT,
                    'account_id' => $row['account_id'],
                    'party_id' => $partyId,
                    'side' => $d > 0 ? 'debit' : 'credit',
                    'amount_paisa' => abs($d),
                    'description' => $row['note'] ?? null,
                    'meta' => ['actual_amount' => Money::toTaka($actual), 'book_amount' => Money::toTaka($book)],
                ];
            }

            if ($changed !== []) {
                throw new VoucherException('book_changed', __('opening_balances.errors.book_changed', ['n' => count($changed)]), ['changed' => $changed]);
            }

            if ($lines === []) {
                throw new VoucherException('nothing_to_post', __('opening_balances.errors.nothing_to_post'));
            }

            $voucher = Vouchers::create($business, 'opening_balance', [
                'voucher_date' => $date,
                'notes' => $notes,
                'meta' => ['rows_unchanged' => $same],
            ], $lines, $userId);

            return [$voucher, $same];
        });
    }

    /** The 3030 balancing amount of an opening voucher: positive credit, negative debit. */
    public static function equity(Voucher $voucher): int
    {
        $net = 0;

        foreach ($voucher->lines as $line) {
            $net += $line->side === 'debit' ? (int) $line->amount_paisa : -(int) $line->amount_paisa;
        }

        return $net;
    }
}
