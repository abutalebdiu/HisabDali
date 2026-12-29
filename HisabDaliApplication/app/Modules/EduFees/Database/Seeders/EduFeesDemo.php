<?php

namespace App\Modules\EduFees\Database\Seeders;

use App\Models\Business;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduFees\Support\Terms;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Groups;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\SystemAccounts;
use App\Modules\Parties\Models\Party;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Local only: fees of the invented school and coaching centre (called by the
 * demo seeders of EduBatches after classes and students are there). Two
 * months are asked; some guardians paid all, some a part, some nothing. Every
 * sum is invented. A second run does nothing. Added by hand (batch 43).
 */
final class EduFeesDemo
{
    public static function fill(Business $business, string $house, string $userId): void
    {
        $students = Students::query($business, $house)->whereNull('left_on')->orderBy('number')->get();

        if (Heads::query($business, $house)->exists() || $students->isEmpty()) {
            return;
        }

        $now = CarbonImmutable::parse(Charges::thisMonth());
        $last = $now->subMonth()->toDateString();
        $head = fn (string $name, string $kind, int $taka, array $own = [], bool $all = true): EduFeeHead => Heads::save($business, $house, null, ['name' => $name, 'kind' => $kind, 'for_all' => $all], ['' => $taka * 100] + $own, $last, $userId);
        $school = $house === Houses::SCHOOL;
        // The last class or batch pays a little more.
        $dear = array_slice(array_keys(Groups::options($business, $house)), -1);
        $monthly = $head($school ? 'মাসিক বেতন' : 'মাসিক ফি', EduFeeHead::MONTHLY, $school ? 500 : 800, $dear === [] ? [] : [(string) $dear[0] => $school ? 70000 : 100000]);
        $exam = $head($school ? 'সাময়িক পরীক্ষা' : 'মডেল টেস্ট', EduFeeHead::EXAM, 200);
        $food = $school ? $head('আবাসিক খাবার', EduFeeHead::MONTHLY, 2000, all: false) : null;

        Terms::add($students->first(), ['head_id' => (string) $monthly->getKey(), 'kind' => 'discount', 'percent' => 20, 'from' => $last, 'why' => 'siblings'], $userId);
        $food !== null && $students->slice(2, 2)->each(fn (EduStudent $s) => Terms::add($s, ['head_id' => (string) $food->getKey(), 'kind' => 'takes', 'from' => $last], $userId));
        Charges::openMonth($business, $house, $last, $userId);
        Charges::openMonth($business, $house, $now->toDateString(), $userId);
        Charges::ask($business, $house, $exam, $students->take(6)->map(fn (EduStudent $s) => (string) $s->getKey())->all(), null, Charges::today(), '', $userId, (string) Str::uuid());
        $till = (string) SystemAccounts::ensure($business, '1010')->getKey();

        foreach (Party::query()->withoutGlobalScope('business')->whereIn('id', $students->pluck('party_id')->unique())->orderBy('created_at')->orderBy('id')->get() as $i => $guardian) {
            $owed = array_sum(array_column(Charges::ofGuardian($guardian, $house), 'owed'));
            // Every fourth has not come yet, every fourth paid half.
            $paid = [0, intdiv($owed, 20000) * 10000, $owed, $owed][$i % 4];

            if ($paid > 0) {
                Receipts::take($business, $house, $guardian, Receipts::spread($business, $house, $guardian, $paid), ['account_id' => $till, 'day' => Charges::today(), 'key' => (string) Str::uuid()], $userId);
            }
        }
    }
}
