<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\Cashbook\Support\BookChanged;
use App\Modules\Cashbook\Support\CashbookSettings;
use App\Modules\Cashbook\Support\CashCounts;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Vouchers\Support\OpeningBalances;
use App\Modules\Vouchers\Support\Vouchers;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * M52.05 "কোথায় কত টাকা": what a home does with its cash, banks and wallets.
 * The accounts are written by MoneyAccounts, what was in them at the start by
 * OpeningBalances, moving money by the voucher account_transfer, a count of
 * cash by CashCounts; and a bank or wallet that holds something else than the
 * book says is put right by an expense or income under the heading the person
 * picks. Added by hand (batch 32).
 */
final class Places
{
    /** Ways of moving money, in the words people use: from which kind to which. */
    public const WAYS = ['withdraw' => ['bank', 'cash'], 'cash_out' => ['mobile_wallet', 'cash'], 'cash_in' => ['cash', 'mobile_wallet'], 'deposit' => ['cash', 'bank'], 'send' => [null, null]];

    /** @param ?string $day the day the sum was there; null = nothing to write */
    public static function add(Business $business, string $kind, string $name, ?string $number, ?int $paisa, ?string $day, ?string $userId): Account
    {
        return DB::transaction(function () use ($business, $kind, $name, $number, $paisa, $day, $userId) {
            // A form pressed twice: the second waits here and then finds the name taken, so the sum is not there twice.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['home_money.place.'.$business->getKey()]);
            MoneyAccounts::nameTaken($business, $name) && throw new HomeMoneyException('name_taken', field: 'name');
            $account = MoneyAccounts::create($business, $kind, $name, null, $number, $userId) ?? throw new HomeMoneyException('accounts_full', field: 'name');

            if ($paisa !== null && $paisa > 0) {
                self::start($business, [(string) $account->getKey() => $paisa], $day ?? LedgerReport::today(), $userId);
            }

            return $account;
        });
    }

    /** A new name stands in both languages; the one it had stays when nothing was changed. */
    public static function rename(Account $account, string $name, ?string $number, bool $changeNumber): Account
    {
        $same = $name === $account->label();

        return MoneyAccounts::update($account, $same ? (string) $account->name_bn : $name, $same ? $account->name_en : $name, $number, $changeNumber);
    }

    /** What was in each at the end of a day: the difference to the book is written, as "what there was at the start". @param array<string, int> $sums account => paisa */
    public static function start(Business $business, array $sums, string $day, ?string $userId): Voucher
    {
        $open = array_map(fn (Account $a) => (string) $a->getKey(), self::unopened($business));
        $rows = [];

        foreach ($sums as $id => $paisa) {
            in_array((string) $id, $open, true) || throw new HomeMoneyException('has_start', field: 'sums');
            $rows[] = ['account_id' => (string) $id, 'actual_side' => 'debit', 'actual_paisa' => $paisa, 'book_seen_paisa' => OpeningBalances::book((string) $business->getKey(), (string) $id, null, $day)];
        }

        $rows === [] && throw new HomeMoneyException('nothing_typed', field: 'sums');

        return OpeningBalances::save($business, $day, $rows, null, $userId)[0];
    }

    /** Accounts whose start was not written yet. @return list<Account> */
    public static function unopened(Business $business): array
    {
        $done = VoucherLine::withoutGlobalScope('business')->where('business_id', $business->getKey())
            ->whereIn('voucher_id', Voucher::withoutGlobalScope('business')->select('id')->where('business_id', $business->getKey())->ofType('opening_balance')->posted())->pluck('account_id')->map(fn ($id) => (string) $id)->all();

        return MoneyAccounts::query($business)->get()->reject(fn (Account $a) => in_array((string) $a->getKey(), $done, true))->values()->all();
    }

    /** @param array{from: string, to: string, paisa: int, charge: int, day: string, words: ?string, form_key: string} $data */
    public static function move(Business $business, array $data, ?string $userId): Voucher
    {
        $lines = [
            ['line_kind' => VoucherLine::ACCOUNT, 'account_id' => $data['to'], 'amount_paisa' => $data['paisa']],
            ['line_kind' => VoucherLine::PAYMENT, 'account_id' => $data['from'], 'amount_paisa' => $data['paisa']],
        ];

        if ($data['charge'] > 0) {
            $charges = Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('code', VoucherSettings::account('charges'))->value('id') ?? throw new HomeMoneyException('charge', field: 'charge');
            $lines[] = ['line_kind' => VoucherLine::CHARGE, 'account_id' => (string) $charges, 'paid_from_account_id' => $data['from'], 'amount_paisa' => $data['charge']];
        }

        return DB::transaction(function () use ($business, $data, $lines, $userId) {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['home_money.'.$data['form_key']]);

            return Vouchers::create($business, 'account_transfer', ['voucher_date' => $data['day'], 'notes' => $data['words'], 'client_uuid' => $data['form_key']], $lines, $userId);
        });
    }

    /**
     * What is really there is not what the book says: write the difference.
     * Cash through the count of cash; a bank or wallet as a cost or an income.
     *
     * @throws BookChanged when something was written since the person looked
     */
    public static function settle(Business $business, Account $account, int $actual, int $seen, ?string $headingId, ?string $words, ?string $userId): void
    {
        if ($account->subtype === 'cash') {
            CashCounts::save($business, $account, $actual, $seen, [], true, null, $userId);

            return;
        }

        DB::transaction(function () use ($business, $account, $actual, $seen, $headingId, $words, $userId) {
            $locked = Account::withoutGlobalScope('business')->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $book = CashCounts::book($locked);
            $book === $seen || throw new BookChanged($book);
            $gap = $actual - $book;

            if ($gap === 0) {
                return;
            }

            $kind = $gap < 0 ? Entries::EXPENSE : Entries::INCOME;
            $heading = $headingId ?? (string) self::usualHeading($business, $kind);

            CategoryVouchers::record($business, $kind, [
                'voucher_date' => LedgerReport::today(), 'notes' => $words ?? __('home_accounts.check.note'),
                'lines' => [['account_id' => $heading, 'amount_paisa' => abs($gap)]],
                'payments' => [['account_id' => (string) $locked->getKey(), 'amount_paisa' => abs($gap)]],
            ], $userId);
        });
    }

    /** The heading proposed for a difference: charges when there is less, other income when there is more. */
    public static function usualHeading(Business $business, string $kind): ?string
    {
        $code = (string) HomeMoneySettings::get($kind === Entries::EXPENSE ? 'less_heading' : 'more_heading');
        $all = Tiles::headings($business, $kind);

        return $all->firstWhere('code', $code)?->getKey() ?? $all->keys()->first();
    }

    /** Why it cannot be put away, or null. */
    public static function putAwayRefusal(Account $account): ?string
    {
        return $account->code === (string) CashbookSettings::get('main_cash') ? __('home_accounts.main_cash') : MoneyAccounts::archiveRefusal($account);
    }

    public static function putAway(Account $account): void
    {
        $account->isActive() && self::status($account, Account::ARCHIVED, now(), 'archived');
    }

    public static function bringBack(Account $account): void
    {
        if ($account->isActive()) {
            return;
        }

        MoneyAccounts::nameTaken((string) $account->business_id, (string) $account->name_bn, (string) $account->getKey()) && throw new HomeMoneyException('name_taken', field: 'name');
        self::status($account, Account::ACTIVE, null, 'restored');
    }

    private static function status(Account $account, string $status, mixed $at, string $event): void
    {
        $account->forceFill(['status' => $status, 'archived_at' => $at, 'version' => (int) $account->version + 1])->save();
        Audit::record('core.ledger.payment_account.'.$event, $account, summary: __('money_accounts.audit.'.$event, ['name' => $account->name_bn], 'bn'));
    }
}
