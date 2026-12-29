<?php

namespace App\Modules\EduTutor\Support;

use App\Models\Business;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\FeeList;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduMessages\Support\FeeDaySms;
use App\Modules\EduReports\Support\FeeReport;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\Labour\Support\WageBook;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * M75.02 The first page of a tutor's fees: every guardian who has to pay, how
 * much and since when, the oldest first, with one press for the whole sum;
 * below them who pays in the next days. Worked out from Charges, nothing is
 * stored. Added by hand (batch 44).
 */
final class FeeDesk
{
    /** @return array<string, mixed> what the page needs */
    public static function page(Business $b, bool $take, bool $names): array
    {
        $rows = self::rows($b);
        $accounts = $take ? MoneyAccounts::options() : [];

        return [
            'now' => $rows->reject(fn (object $r) => $r->soon)->values(), 'soon' => $rows->filter(fn (object $r) => $r->soon)->values(), 'total' => (int) $rows->reject(fn (object $r) => $r->soon)->sum('sum'), 'names' => $names, 'any' => Tuitions::query($b)->exists(),
            'account' => WageBook::defaultPaymentAccount($accounts), 'accounts' => $accounts, 'today' => Charges::today(), 'takings' => Receipts::takings($b, Houses::TUTOR, Charges::today()), 'came' => FeeReport::now($b, Houses::TUTOR)['taken'],
        ];
    }

    /**
     * One row for a guardian: what is due by today; where nothing is due yet,
     * what comes next (soon).
     *
     * @return Collection<int, object{party: \App\Modules\Parties\Models\Party, students: Collection<int, EduStudent>, sum: int, sums: array<string, int>, since: string, labels: list<string>, soon: bool, on: string, text: ?string, key: string}>
     */
    public static function rows(Business $b): Collection
    {
        $today = Charges::today();
        $states = array_filter(Charges::state($b, Houses::TUTOR), fn (array $s) => $s['owed'] > 0);
        $students = FeeList::byId($b, Houses::TUTOR, array_keys($states))->filter(fn (EduStudent $s) => $s->party !== null);

        return $students->sortBy('number')->groupBy(fn (EduStudent $s) => (string) $s->party_id)->map(function (Collection $own) use ($b, $states, $today) {
            $owed = $own->flatMap(fn (EduStudent $s) => array_filter($states[(string) $s->getKey()]['rows'], fn (array $r) => $r['owed'] > 0))->values();
            $due = $owed->filter(fn (array $r) => (string) $r['due_on'] <= $today)->values();
            $soon = $due->isEmpty();
            $rows = $soon ? $owed->where('due_on', $owed->min('due_on'))->values() : $due;
            $about = $own->filter(fn (EduStudent $s) => $rows->contains('student_id', (string) $s->getKey()))->values();
            $months = $rows->pluck('month')->filter()->unique()->sort()->values();

            return (object) [
                'party' => $own->first()->party, 'students' => $about->toBase(), 'sum' => (int) $rows->sum('owed'), 'sums' => $rows->mapWithKeys(fn (array $r) => [$r['id'] => (int) $r['owed']])->all(), 'since' => (string) $rows->min('due_on'), 'labels' => $rows->pluck('label')->unique()->values()->all(), 'soon' => $soon, 'on' => (string) $rows->min('due_on'),
                'text' => $soon ? null : FeeDaySms::text($b, $about->toBase(), (int) $rows->sum('owed'), $months->last(), $months->count() > 1 || ($months->isNotEmpty() && $rows->contains('month', null))), 'key' => (string) Str::uuid(),
            ];
        })->sortBy(fn (object $r) => [$r->since, (string) $r->party->name])->values()->toBase();
    }

    /** What is due by today and not paid: the same sum as on the first page of fees; what comes later is not called owed. */
    public static function due(Business $b): int
    {
        $today = Charges::today();

        return (int) collect(Charges::state($b, Houses::TUTOR))->flatMap(fn (array $s) => $s['rows'])->filter(fn (array $r) => $r['owed'] > 0 && (string) $r['due_on'] <= $today)->sum('owed');
    }

    /** At how many places a fee is due on a day and still owed. */
    public static function places(Business $b, string $day): int
    {
        return collect(Charges::state($b, Houses::TUTOR))->flatMap(fn (array $s) => array_filter($s['rows'], fn (array $r) => $r['month'] !== null && $r['owed'] > 0 && (string) $r['due_on'] === $day))->pluck('group_id')->unique()->count();
    }
}
