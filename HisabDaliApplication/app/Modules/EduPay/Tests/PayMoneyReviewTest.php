<?php

namespace App\Modules\EduPay\Tests;

use App\Models\Voucher;
use App\Modules\EduBatches\Support\Batches;
use App\Modules\EduDays\Support\DayException;
use App\Modules\EduDays\Support\Sessions;
use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Support\Pays;
use App\Modules\EduPay\Support\Slips;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** M74.04 Review of the money: whatever is pressed one after the other, each class is paid once and the books say what the slips say. Added by hand (batch 44). */
class PayMoneyReviewTest extends TestCase
{
    use PaySetup;
    use RefreshDatabase;

    public function test_nothing_a_month_and_then_by_the_class_from_the_middle_of_it(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->admit($a->group);
        // He taught for nothing; from the 5th he gets ৳300 for a class.
        $this->rate($t, 0, 'student', $a);
        $this->rate($t, 300, 'lesson', $a, '2027-01-05');

        foreach (['2027-01-02', '2027-01-04', '2027-01-06', '2027-01-09'] as $day) {
            $this->held($a, $day);
        }

        $this->assertSame([60000, ['not_written 1']], [$this->look($t)['sum'], $this->openOf($this->look($t))]);
    }

    public function test_any_row_of_steps_pays_each_class_once(): void
    {
        [$a, $b, $t, $two] = [$this->batch(), $this->batch('Batch B'), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->lesson($b, ['sun', 'tue'], '09:00', '10:00', more: ['teacher' => (string) $two->party_id]);
        $this->rate($t, 333);
        $this->rate($t, 401, from: '2027-01-07');
        $this->rate($t, 77, 'lesson', $b);
        $this->rate($two, 250);
        $me = $this->eduUserId();
        $worth = fn ($x, string $day, bool $inB) => $x->is($t) ? ($inB ? 77 : ($day >= '2027-01-07' ? 401 : 333)) : 250;
        $days = [['2027-01-02', $a], ['2027-01-04', $a], ['2027-01-06', $a], ['2027-01-09', $a], ['2027-01-11', $a], ['2027-01-03', $b], ['2027-01-05', $b], ['2027-01-10', $b]];
        mt_srand(44);
        $held = [];

        for ($i = 0; $i < 70; $i++) {
            $who = mt_rand(0, 1) ? $t : $two;

            switch (mt_rand(0, 6)) {
                case 0:
                case 1:
                    [$day, $batch] = $days[$k = array_rand($days)];
                    $was = $held[$k] ?? null;

                    try {
                        $s = $this->held($batch, $day, ['from' => $batch->is($a) ? '17:00' : '09:00', 'teacher' => (string) $who->party_id] + ($was ? ['session' => (string) $was[0]->id] : []));
                        $held[$k] = [$s, $who, $worth($who, $day, $batch->is($b))];
                    } catch (DayException $e) {
                        $this->assertSame('paid', $e->reason);
                    }
                    break;
                case 2:
                    if ($held !== []) {
                        try {
                            Sessions::undo($held[$k = array_rand($held)][0], true);
                            unset($held[$k]);
                        } catch (DayException $e) {
                            $this->assertSame('paid', $e->reason);
                        }
                    }
                    break;
                case 3:
                    $this->no(fn () => $this->write($who, [[], ['more' => 777, 'more_why' => 'travel'], ['less' => 1001, 'less_why' => 'agreed']][mt_rand(0, 2)], until: mt_rand(0, 1) ? '2027-01-05' : null));
                    break;
                case 4:
                    $slip = EduPaySlip::query()->standing()->inRandomOrder(mt_rand(1, 99))->first();
                    $slip && (mt_rand(0, 1) ? $this->no(fn () => Slips::undo($slip, 'written by mistake', $me)) : $this->no(fn () => Vouchers::reverse($slip->voucher, 'written by mistake', $me)));
                    break;
                case 5:
                    $owed = Pays::owedTo($who);
                    $owed > 0 && Pays::give($this->coaching, [(string) $who->id => mt_rand(1, $owed)], ['account_id' => $this->cash, 'day' => '2027-01-12', 'key' => (string) \Illuminate\Support\Str::uuid()], $me);
                    break;
                case 6:
                    $p = EduPayPayment::query()->standing()->inRandomOrder(mt_rand(1, 99))->first();
                    $p && Vouchers::reverse($p->voucher, 'written by mistake', $me);
                    break;
            }

            $slips = (int) EduPaySlip::query()->standing()->sum('total_paisa');
            $given = (int) EduPayPayment::query()->standing()->sum('amount_paisa');
            $net = fn (string $code) => (int) \Illuminate\Support\Facades\DB::table('ledger_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('l.business_id', $this->coaching->getKey())->where('a.code', $code)->selectRaw('coalesce(sum(l.debit - l.credit), 0) as n')->value('n');
            $this->assertSame([$slips, $given - $slips, 5000000 - $given], [$net('5140'), $net('2020'), $net('1010')]);

            foreach ([$t, $two] as $x) {
                $this->assertGreaterThanOrEqual(0, $x->is($t) ? Pays::owedTo($t) : Pays::owedTo($two));
                $on = (int) EduPaySlip::query()->standing()->where('teacher_id', $x->id)->sum('lines_paisa');
                $this->assertSame(100 * array_sum(array_map(fn ($h) => $h[1]->is($x) ? $h[2] : 0, $held)), $on + $this->look($x)['sum'], 'each class once, step '.$i);
            }
        }

        $this->assertGreaterThan(0, Voucher::query()->withoutGlobalScope('business')->where('voucher_type', 'coaching_pay')->count());
    }

    public function test_a_batch_that_ended_and_a_teacher_who_changed_in_the_month(): void
    {
        [$a, $t, $two] = [$this->batch(), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $s = $this->admit($a->group);
        $this->admit($a->group, 'নমুনা মিতু');
        $this->rate($t, 100, 'student');
        $this->rate($two, 400);
        $this->held($a, '2027-01-02', ['teacher' => (string) $two->party_id]);
        Students::leave($s, '2027-01-03', 'other', $this->eduUserId());
        Batches::finish($a->fresh(), '2027-01-11', true);
        // January was taught by both; February by nobody.
        $this->assertSame([20000, 40000], [$this->look($t)['sum'], $this->look($two)['sum']]);
        Carbon::setTestNow(Carbon::parse('2027-02-02 11:00', 'Asia/Dhaka')->utc());
        $this->assertSame([20000, 40000, 0, 0], [$this->look($t)['sum'], $this->look($two)['sum'], $this->look($t, '2027-02')['sum'], $this->look($two, '2027-02')['sum']]);
        $this->write($t);
        $this->write($two);
        $this->assertSame([0, 0, 600], [$this->look($t)['sum'], $this->look($two)['sum'], $this->books('5140', null, (string) $a->operation_id)]);
    }
}
