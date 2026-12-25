<?php

namespace App\Modules\MessMoney\Tests;

use App\Models\Voucher;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Tests\MessSetup;
use App\Modules\MessMoney\Support\MessCash;
use App\Modules\MessMoney\Support\MessCosts;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\Months;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M54.03 to M54.06 Costs, meals and money for the tests of a mess, on top of MessSetup. Added by hand (batch 33). */
trait MoneySetup
{
    use MessSetup;

    /** Every day of a time is checked; $meals: name in $this->mate => lunches of each day in hundredths. @param array<string, int> $meals */
    protected function eaten(string $from, string $until, array $meals, int $guestOfKarim = 0): void
    {
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $until; $d = $d->addDay()) {
            DB::table('mess_days')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->mess->getKey(), 'day' => $d->toDateString(), 'checked_at' => now(), 'checked_by' => $this->messUserId, 'created_at' => now(), 'updated_at' => now()]);

            foreach ($meals as $who => $n) {
                $n === 0 || DB::table('mess_meals')->insert(['id' => (string) Str::uuid7(), 'business_id' => $this->mess->getKey(), 'member_id' => $this->mate[$who]->getKey(), 'day' => $d->toDateString(), 'lunch' => $n, 'guest_lunch' => $who === 'karim' && $d->toDateString() === $from ? $guestOfKarim : 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    protected function spend(string $code, int $paisa, string $day, ?string $who = null, bool $pocket = false, ?string $words = null): Voucher
    {
        return MessCosts::write($this->mess, ['head' => $this->messAccount($code), 'paisa' => $paisa, 'day' => $day, 'words' => $words, 'key' => (string) Str::uuid(), 'who' => $who === null ? null : (string) $this->mate[$who]->getKey(), 'from' => $pocket ? MessCosts::POCKET : $this->messAccount('1010')], $this->messUserId);
    }

    /** @param array<string, int> $sums name => paisa */
    protected function give(array $sums, string $day): array
    {
        return MessCash::give($this->mess, collect($sums)->mapWithKeys(fn (int $p, string $who) => [(string) $this->mate[$who]->getKey() => $p])->all(), ['account' => $this->messAccount('1010'), 'day' => $day, 'words' => null, 'key' => (string) Str::uuid()], $this->messUserId);
    }

    protected function close(string $month, bool $anyway = true): \App\Modules\MessMoney\Models\MessMonth
    {
        return Months::close($this->mess, $month, Months::seen(MonthBook::of($this->mess, $month)), $anyway, $this->messUserId);
    }

    /** @return array<string, mixed> the row of a member in a month */
    protected function row(array $book, MessMember $member): array
    {
        return collect($book['people'])->firstWhere('party_id', (string) $member->party_id);
    }
}
