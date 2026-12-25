<?php

namespace App\Modules\MessMoney\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Support\Display;

/**
 * M54.06 The account of one member for a month: his meals, the rate, his parts,
 * what he gave and what he gets or owes. Only his own figures leave this
 * class; of the others there are the number of meals of the whole mess and
 * the bazar by day, without any name, so that he can check the rate.
 * Added by hand (batch 33).
 */
final class MemberAccount
{
    /**
     * @return array{month: string, label: string, closed: bool, rate_paisa: ?int, units: int, meal_costs: int, row: ?array<string, mixed>, parts: list<array{name: string, paisa: int, way: string}>, bazar: list<array{day: string, paisa: int}>, moves: list<array{day: string, type: string, paisa: int}>}
     */
    public static function of(Business $business, MessMember $member, string $month): array
    {
        $book = MonthBook::read($business, $month);
        $row = collect($book['people'])->firstWhere('party_id', (string) $member->party_id);
        [$from, $until] = Mess::days($month);
        $parts = [];

        foreach ($book['costs'] as $cost) {
            if (($paisa = $row['parts'][$cost['id']] ?? 0) !== 0) {
                $parts[] = ['name' => MonthBook::head($cost), 'paisa' => $paisa, 'way' => $cost['way']];
            }
        }

        return ['month' => $month, 'label' => Months::label($month), 'closed' => $book['closed'] !== null, 'rate_paisa' => $book['rate_paisa'], 'units' => $book['units'], 'meal_costs' => $book['meal_costs'],
            'row' => $row, 'parts' => $parts, 'bazar' => MessCosts::bazarDays($business, $from, $until), 'moves' => self::moves($business, $member, $from, $until)];
    }

    /** Closed months in which he had a part or an account, newest first. @return list<string> */
    public static function closedMonths(Business $business, MessMember $member, int $limit = 12): array
    {
        return Months::all($business)->filter(fn ($row) => collect($row->figures['people'])->contains(fn (array $p) => $p['party_id'] === (string) $member->party_id))->take($limit)->map(fn ($row) => trim($row->month))->values()->all();
    }

    /** Few words to copy into a message to him. @param array<string, mixed> $account of() */
    public static function text(Business $business, array $account): string
    {
        return $account['row'] === null ? '' : (string) __('mess_money.mine.text', ['mess' => $business->name, 'month' => $account['label'], 'meals' => self::meals($account['row']['units']), 'rate' => $account['rate_paisa'] === null ? '-' : Money::show($account['rate_paisa']),
            'share' => Money::signed($account['row']['share']), 'given' => Money::signed($account['row']['given'] + $account['row']['own_cost']), 'balance' => self::said((int) $account['row']['balance'])]);
    }

    /** "৳250 দিতে হবে", "৳100 পাবেন" or "সমান সমান" */
    public static function said(int $paisa): string
    {
        return $paisa === 0 ? (string) __('mess_money.even') : (string) __($paisa > 0 ? 'mess_money.gets_sum' : 'mess_money.owes_sum', ['sum' => Money::show($paisa)]);
    }

    /** 1050 = "১০.৫" meals */
    public static function meals(int $hundredths): string
    {
        return Display::number($hundredths % 100 === 0 ? intdiv($hundredths, 100) : rtrim(number_format($hundredths / 100, 2, '.', ''), '0'));
    }

    /** What he gave, paid himself or got back, one by one. @return list<array{day: string, type: string, paisa: int}> */
    private static function moves(Business $business, MessMember $member, string $from, string $until): array
    {
        return \Illuminate\Support\Facades\DB::table('vouchers')->where('business_id', $business->getKey())->where('party_id', $member->party_id)->whereIn('voucher_type', ['mess_give', 'mess_own_cost', 'mess_back'])->where('status', 'posted')
            ->whereBetween('voucher_date', [$from, $until])->orderBy('voucher_date')->orderBy('created_at')->get(['voucher_date', 'voucher_type', 'total_paisa'])
            ->map(fn ($v) => ['day' => substr((string) $v->voucher_date, 0, 10), 'type' => (string) $v->voucher_type, 'paisa' => (int) $v->total_paisa])->all();
    }
}
