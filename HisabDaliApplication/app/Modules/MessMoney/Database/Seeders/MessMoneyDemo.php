<?php

namespace App\Modules\MessMoney\Database\Seeders;

use App\Models\Account;
use App\Models\Business;
use App\Models\User;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\MessMoney\Support\MessCash;
use App\Modules\MessMoney\Support\MessCosts;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\Months;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local demo for M54.03 to M54.05: last month and this one with money of the
 * members, bazar by turns, rent and bills; last month is closed. Sums are
 * invented. Called by Mess\Database\Seeders\MessDemoSeeder. Added by hand
 * (batch 33).
 */
final class MessMoneyDemo
{
    private const BAZAR = [1240_00, 860_00, 1575_50, 990_00, 1120_00, 745_00, 1385_00, 910_00, 1060_25, 1490_00];

    private const WORDS = ['চাল ও ডাল', 'মাছ ও সবজি', 'মুরগি, তেল', 'সবজি ও ডিম', 'মাছ, আলু, পেঁয়াজ'];

    /** @param list<MessMember> $members */
    public static function fill(Business $business, User $owner, array $members): void
    {
        $by = (string) $owner->getKey();
        $today = Mess::today();
        $head = Account::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('code', ['1010', '5130', '5100', '5110', '5140', '5150'])->pluck('id', 'code')->map(strval(...))->all();
        $last = CarbonImmutable::parse(Mess::thisMonth().'-01')->subMonth()->format('Y-m');
        $spend = function (string $day, string $code, int $paisa, ?MessMember $who = null, bool $pocket = false, ?string $words = null) use ($business, $head, $by, $today) {
            $day > $today || MessCosts::write($business, ['head' => $head[$code], 'paisa' => $paisa, 'day' => $day, 'words' => $words, 'key' => (string) Str::uuid(), 'who' => $who === null ? null : (string) $who->getKey(), 'from' => $pocket ? MessCosts::POCKET : $head['1010']], $by);
        };

        foreach ([$last, Mess::thisMonth()] as $m => $month) {
            $sums = [];

            foreach ($members as $i => $member) {
                $sums[(string) $member->getKey()] = [7000_00, 6500_00, 7500_00, 6000_00, 7000_00][$i % 5];
            }

            MessCash::give($business, $sums, ['account' => $head['1010'], 'day' => $month.'-01', 'words' => null, 'key' => (string) Str::uuid()], $by);
            $spend($month.'-05', '5100', 14000_00, null, false, 'বাসাভাড়া');
            $spend($month.'-07', '5150', 1000_00);
            $spend($month.'-10', '5110', 1860_00, $members[2]);
            $m === 0 && $spend($month.'-28', '5140', 4500_00);

            foreach (self::BAZAR as $n => $paisa) {
                $day = $month.'-'.sprintf('%02d', 2 + 2 * $n + intdiv($n, 3));
                $day > $today || $spend($day, '5130', $paisa, MessCosts::shopperOn($business, $day) ?? $members[$n % count($members)], $n % 4 === 3, self::WORDS[$n % count(self::WORDS)]);
            }
        }

        Months::close($business, $last, Months::seen(MonthBook::of($business, $last)), true, $by);
    }
}
