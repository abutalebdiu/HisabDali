<?php

namespace App\Modules\MessPeople\Support;

use App\Models\Account;
use App\Models\Business;
use App\Modules\HomeMoney\Support\HomeBook;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\RecurringBills\Models\RecurringBillRun;
use App\Support\Display;
use Carbon\CarbonImmutable;

/**
 * M54.06 What stands open when the manager changes, read from the other parts
 * of the mess: cash and accounts by the books, what each member gets or owes,
 * days whose meals nobody has checked, months not closed, bills not paid.
 * Reading only. The same shape is kept (encrypted) as the paper of the
 * handover. Added by hand (batch 33).
 */
final class Handover
{
    /** How many months back it looks for what is not closed. */
    private const MONTHS = 12;

    /** @return array{money: list<array{id: string, name: string, kind: string, book: int}>, members: list<array{name: string, paisa: int, here: bool}>, open_days: list<string>, open_months: list<string>, bills: list<string>} */
    public static function now(Business $business): array
    {
        return ['money' => self::money($business), 'members' => self::members($business), ...self::openMeals($business), 'bills' => self::bills($business)];
    }

    /** @return list<array{id: string, name: string, kind: string, book: int}> */
    public static function money(Business $business): array
    {
        return array_map(fn (array $row) => ['id' => (string) $row['account']->getKey(), 'name' => self::name($row['account']), 'kind' => (string) $row['account']->subtype, 'book' => (int) $row['balance']], HomeBook::accounts($business));
    }

    /** Everybody here, and who left with a sum still open. @return list<array{name: string, paisa: int, here: bool}> */
    public static function members(Business $business): array
    {
        $sums = Members::accounts($business);
        $row = fn (MessMember $m, bool $here) => ['name' => $m->name(), 'paisa' => (int) ($sums[(string) $m->party_id] ?? 0), 'here' => $here];

        return [...Members::now($business)->map(fn (MessMember $m) => $row($m, true))->all(), ...Members::gone($business)->filter(fn (MessMember $m) => ($sums[(string) $m->party_id] ?? 0) !== 0)->map(fn (MessMember $m) => $row($m, false))->values()->all()];
    }

    /** Months of the mess that are over and not closed, and the days of these and of the running month without checked meals. @return array{open_days: list<string>, open_months: list<string>} */
    private static function openMeals(Business $business): array
    {
        $first = Members::query($business)->min('joined_on');
        $at = CarbonImmutable::parse(Mess::thisMonth().'-01');
        $months = $days = [];

        if ($first === null) {
            return ['open_days' => [], 'open_months' => []];
        }

        [$closed, $meals] = [\App\Modules\MessMoney\Support\Months::class, \App\Modules\MessMeals\Support\Meals::class];

        for ($i = 0; $i <= self::MONTHS && $at->format('Y-m') >= substr((string) $first, 0, 7); $i++, $at = $at->subMonth()) {
            $month = $at->format('Y-m');

            if (class_exists($closed) && $closed::isClosed($business, $month)) {
                // Months are closed in their order: older ones are done.
                break;
            }

            $month !== Mess::thisMonth() && $months[] = $month;
            class_exists($meals) && $days = [...$meals::totals($business, $month)['open_days'], ...$days];
        }

        return ['open_days' => array_values(array_filter($days, fn (string $d) => $d >= substr((string) $first, 0, 10))), 'open_months' => array_reverse($months)];
    }

    /** "ওয়াইফাই · ০৫/১২/২০২৬" @return list<string> */
    private static function bills(Business $business): array
    {
        return RecurringBillRun::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->open()->where('bill_date', '<=', Mess::today())->orderBy('bill_date')->limit(20)->get()
            ->map(fn (RecurringBillRun $run) => $run->optionLabel())->all();
    }

    private static function name(Account $account): string
    {
        return app()->getLocale() === 'en' && filled($account->name_en) ? (string) $account->name_en : (string) $account->name_bn;
    }

    /** "৩, ৪ ও ৭ ডিসেম্বর" is too clever for a phone: "০৩/১২, ০৪/১২, ০৭/১২". @param list<string> $days */
    public static function days(array $days, int $most = 15): string
    {
        $text = implode(', ', array_map(fn (string $d) => Display::digits(substr($d, 8, 2).'/'.substr($d, 5, 2)), array_slice($days, 0, $most)));

        return count($days) > $most ? $text.' …' : $text;
    }
}
