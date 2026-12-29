<?php

namespace App\Modules\MosquePay\Support;

use App\Models\Business;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M48.03 Reading the pay of the khatib, imam, muazzin and khadem: who is
 * there, what was written, given and is owed. While M79 (HR) is on, pay is
 * kept there and nowhere else (plan, M79): then only what is still owed here
 * can be given. A school or madrasa (M73.04, batch 43) keeps it the same way: PayHouses. What somebody is owed is never more than the ledger says
 * (2020 of the party): what was paid from another page counts too. Added by
 * hand (batch 30).
 */
final class MosquePay
{
    public const COST = '5140';

    public const OWED = '2020';

    /** Is the pay kept here? No while M79 is on. */
    public static function own(Business $business): bool
    {
        $on = $business->enabledModules();

        return array_intersect(array_map(fn (string $h) => PayHouses::get($h)['module'], PayHouses::keys()), $on) !== [] && ! in_array('M79', $on, true);
    }

    /** @throws PayException hr_on */
    public static function mustBeOwn(Business $business): void
    {
        self::own($business) || throw new PayException('hr_on');
    }

    /** What is owed to the people of these pages, in paisa. */
    public static function owed(Business $business): int
    {
        return (int) array_sum(array_column(self::balances((string) $business->getKey()), 'owed'));
    }

    /**
     * What each is owed for months written here, and all the books owe that person on 2020.
     *
     * @param  iterable<MosqueStaff>|null  $people  null: everybody of the business
     * @return array<string, array{owed: int, earned: int, paid: int, books: int}> by id
     */
    public static function balances(string $businessId, ?iterable $people = null): array
    {
        $people = $people === null ? self::staff($businessId)->get() : collect($people)->values();
        $ids = $people->map(fn (MosqueStaff $s) => (string) $s->getKey())->all();

        if ($ids === []) {
            return [];
        }

        $earned = MosqueWage::query()->withoutGlobalScope('business')->whereIn('staff_id', $ids)->standing()->groupBy('staff_id')->selectRaw('staff_id, sum(total_paisa) as n')->pluck('n', 'staff_id');
        $paid = MosquePayment::query()->withoutGlobalScope('business')->whereIn('staff_id', $ids)->standing()->groupBy('staff_id')->selectRaw('staff_id, sum(amount_paisa) as n')->pluck('n', 'staff_id');
        $books = DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $businessId)->where('a.code', self::OWED)->whereIn('l.party_id', $people->pluck('party_id')->map(strval(...))->all())
            ->groupBy('l.party_id')->selectRaw('l.party_id, coalesce(sum(l.credit), 0) - coalesce(sum(l.debit), 0) as n')->pluck('n', 'party_id');

        return $people->mapWithKeys(function (MosqueStaff $s) use ($earned, $paid, $books) {
            $id = (string) $s->getKey();
            [$in, $out, $all] = [(int) ($earned[$id] ?? 0), (int) ($paid[$id] ?? 0), (int) ($books[(string) $s->party_id] ?? 0)];

            return [$id => ['owed' => max(0, min($in - $out, $all)), 'earned' => $in, 'paid' => $out, 'books' => $all]];
        })->all();
    }

    public static function owedTo(MosqueStaff $staff): int
    {
        return self::balances((string) $staff->business_id, [$staff])[(string) $staff->getKey()]['owed'];
    }

    /** @return Builder<MosqueStaff> */
    public static function staff(string $businessId): Builder
    {
        return MosqueStaff::query()->withoutGlobalScope('business')->where('mosque_staff.business_id', $businessId);
    }

    /** The last month that was written, as 2026-11. */
    public static function lastMonth(string $businessId): ?string
    {
        return MosqueWage::query()->withoutGlobalScope('business')->where('business_id', $businessId)->standing()->max('month');
    }

    /** "নভেম্বর ২০২৬". */
    public static function month(string $month, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $words = CarbonImmutable::parse($month.'-01')->locale($locale)->translatedFormat('F Y');

        return $locale === 'bn' ? \App\Modules\Notifications\Support\Render::digits($words, 'bn') : $words;
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    public static function n(int $n): string
    {
        return Display::number((string) $n);
    }
}
