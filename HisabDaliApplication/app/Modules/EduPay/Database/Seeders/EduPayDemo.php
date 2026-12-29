<?php

namespace App\Modules\EduPay\Database\Seeders;

use App\Models\Business;
use App\Modules\EduBatches\Models\EduTeacher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduBatches\Support\Teachers;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EduPay\Support\Rates;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduPay\Support\Slips;
use App\Modules\Labour\Support\WageBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * M74.04 Demo rows for the coaching centre of CoachingDemoSeeder: the first
 * teacher by the class, the second by the student in one batch, the month
 * before written and part of it given. Sums are invented and marked নমুনা.
 * Called with the business open; safe to run again. Added by hand (batch 44).
 */
final class EduPayDemo
{
    public static function fill(Business $b, string $userId): void
    {
        $teachers = Teachers::all($b)->filter(fn (EduTeacher $t) => $t->isActive())->values();

        if ($teachers->isEmpty() || Rates::query($b)->exists()) {
            return;
        }

        $first = CarbonImmutable::parse(Reckon::today())->startOfMonth();
        $rate = fn (EduTeacher $t, string $kind, int $taka, ?string $group = null) => Rates::save($b, null, ['teacher_id' => (string) $t->getKey(), 'kind' => $kind, 'group_id' => $group, 'amount_paisa' => $taka * 100, 'starts_on' => $first->subMonths(2)->toDateString(), 'note' => 'নমুনা'], $userId);

        foreach ($teachers as $i => $t) {
            $rate($t, 'lesson', 400 + 50 * $i);
        }

        $two = $teachers->last();
        $group = Batches::query($b)->get()->first(fn ($x) => str_contains($x->name(), 'HSC'))?->group_id;
        $group === null || $rate($two, 'student', 200, (string) $group);

        $month = $first->subMonth()->format('Y-m');
        $rows = collect(Reckon::month($b, $month))->filter(fn (array $r) => $r['sum'] > 0)->mapWithKeys(fn (array $r) => [(string) $r['teacher']->getKey() => ['seen' => $r['seen']]])->all();

        if ($rows === []) {
            return;
        }

        $slips = Slips::write($b, $month, $rows, ['day' => $first->subDay()->toDateString(), 'key' => (string) Str::uuid()], $userId);
        $account = WageBook::defaultPaymentAccount(WageBook::paymentAccounts());
        $sum = intdiv($slips->first()->total_paisa, 20000) * 10000;

        if ($account !== null && $sum > 0) {
            Pays::give($b, [(string) $slips->first()->teacher_id => $sum], ['account_id' => (string) $account, 'day' => Reckon::today(), 'key' => (string) Str::uuid(), 'reference' => 'নমুনা'], $userId);
        }
    }
}
