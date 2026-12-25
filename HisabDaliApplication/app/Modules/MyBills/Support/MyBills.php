<?php

namespace App\Modules\MyBills\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\RecurringBills\Models\RecurringBill;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Modules\RecurringBills\Support\Bills;
use App\Modules\RecurringBills\Support\BillScheduler;
use App\Modules\RecurringBills\Support\BillSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M56.01 The simple front of the recurring bills of M13.13. There is no
 * table here: a bill of a person is a RecurringBill whose date is the last
 * day to pay (due_after_days 0), made and reminded ahead_days before it.
 * Everything is written by RecurringBills\Support\Bills. Added by hand
 * (batch 34).
 */
final class MyBills
{
    /** The big buttons, in this order. */
    public const KINDS = ['electricity', 'gas', 'water', 'internet', 'mobile', 'school', 'instalment', 'rent', 'card', 'other'];

    /** How often; "every so many days" stays with the page of M13.13. */
    public const FREQUENCIES = ['monthly', 'quarterly', 'yearly'];

    private const DEFAULTS = ['remind_start' => 3, 'early_pay_days' => 62, 'history' => 24];

    public static function get(string $key): mixed
    {
        return config('hisabdali.my_bills.'.$key, self::DEFAULTS[$key] ?? null);
    }

    /** A bill the simple form can change; another one is changed on the page of M13.13. */
    public static function isSimple(RecurringBill $bill): bool
    {
        return ! $bill->isPayable() && in_array($bill->frequency, self::FREQUENCIES, true) && (int) $bill->due_after_days === 0 && (int) $bill->remind_before_days === 0;
    }

    /**
     * @param  array<string, mixed>  $data  name, kind, amount_kind, paisa (or null), day, remind, frequency, month_of_year, expense_account_id, payment_account_id, ends_on, this_month
     */
    public static function save(Business $business, ?RecurringBill $bill, array $data, string $userId): RecurringBill
    {
        $made = DB::transaction(function () use ($business, $bill, $data, $userId) {
            $fixed = $data['amount_kind'] === 'fixed';

            return Bills::save($business, $bill, [
                'name' => $data['name'], 'bill_kind' => $data['kind'],
                'expense_account_id' => $data['expense_account_id'] ?? Bills::defaultAccountId($business, $data['kind']) ?? Bills::defaultAccountId($business, 'other'),
                'party_id' => $bill?->party_id, 'frequency' => $data['frequency'], 'day_of_month' => (int) $data['day'], 'month_of_year' => $data['month_of_year'] ?? null,
                'starts_on' => self::start($bill, $data), 'ends_on' => $data['ends_on'] ?? null,
                'amount_kind' => $data['amount_kind'], 'amount_paisa' => $fixed ? $data['paisa'] : null, 'estimated_paisa' => $fixed ? null : $data['paisa'],
                'due_after_days' => 0, 'remind_before_days' => 0, 'ahead_days' => (int) $data['remind'], 'auto_create' => 'draft',
                'payment_account_id' => $data['payment_account_id'] ?? null, 'active' => $bill === null || $bill->active,
            ], $userId);
        });
        BillScheduler::makeRuns($made);

        return $made;
    }

    /** Stop a bill, or start it again from today. */
    public static function active(Business $business, RecurringBill $bill, bool $on, string $userId): RecurringBill
    {
        $data = $bill->only(['name', 'bill_kind', 'expense_account_id', 'party_id', 'frequency', 'interval_days', 'day_of_month', 'month_of_year', 'amount_kind', 'amount_paisa', 'estimated_paisa', 'due_after_days', 'remind_before_days', 'auto_create', 'payment_account_id', 'ahead_days'])
            + ['starts_on' => $bill->starts_on->toDateString(), 'ends_on' => $bill->ends_on?->toDateString(), 'active' => $on];
        // What passed while it was stopped is not made up for; every n days and every three months count from the old start.
        $on && in_array($bill->frequency, ['monthly', 'yearly'], true) && $data['starts_on'] = max($data['starts_on'], BillSettings::today());
        $made = Bills::save($business, $bill, $data, $userId);
        $on && BillScheduler::makeRuns($made);

        return $made;
    }

    /** The bill of a day that is still to come, made now so that it can be paid or left out; null when that day is not its next one. */
    public static function early(RecurringBill $bill, string $day): ?RecurringBillRun
    {
        $next = BillList::next([$bill], CarbonImmutable::parse(BillSettings::today())->addYear()->toDateString())[(string) $bill->getKey()][0] ?? null;

        if ($next !== null && $next === $day) {
            BillScheduler::makeRuns($bill, CarbonImmutable::parse($day)->subDays((int) $bill->ahead_days)->toDateString());
        }

        return RecurringBillRun::query()->withoutGlobalScope('business')->where('recurring_bill_id', $bill->getKey())->where('bill_date', $day)->first();
    }

    /** Is there another running bill with this name? */
    public static function nameTaken(string $name, ?RecurringBill $but): bool
    {
        return RecurringBill::query()->active()->when($but, fn ($q) => $q->whereKeyNot($but->getKey()))->whereRaw('lower(name) = ?', [mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)))])->exists();
    }

    /** Where the money can come from, by name alone. @return array<string, string> */
    public static function places(): array
    {
        return Account::query()->whereIn('id', array_keys(\App\Modules\Cashbook\Support\MoneyAccounts::options()))->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [(string) $a->id => (string) $a->label()])->all();
    }

    /** What the cost is written under. @return array<string, string> */
    public static function headings(): array
    {
        return Account::query()->pickable()->headings('expense')->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [(string) $a->id => (string) $a->label()])->all();
    }

    /** @param array<string, mixed> $data */
    private static function start(?RecurringBill $bill, array $data): string
    {
        $today = CarbonImmutable::parse(BillSettings::today());
        $month = $today->startOfMonth()->toDateString();

        if ($bill === null) {
            // The day of this month is over: it counts from the next one, unless the person says that it is still to pay.
            return ($data['this_month'] ?? false) ? $month : $today->toDateString();
        }

        $start = $bill->starts_on->toDateString();
        $step = (int) $bill->day_of_month !== (int) $data['day'] ? (['monthly' => 1, 'quarterly' => 3][$data['frequency']] ?? null) : null;
        // Another day must not bring a second bill in a month (or three) that has one, also one that was paid ahead.
        $last = $step === null ? null : RecurringBillRun::query()->withoutGlobalScope('business')->where('recurring_bill_id', $bill->getKey())->max('bill_date');

        return $last === null ? $start : max($start, CarbonImmutable::parse((string) $last)->startOfMonth()->addMonths($step)->toDateString());
    }
}
