<?php

namespace App\Modules\EduPay\Tests;

use App\Modules\EduPay\Models\EduPayPayment;
use App\Modules\EduPay\Models\EduPayRate;
use App\Modules\EduPay\Models\EduPaySlip;
use App\Modules\EduPay\Support\PayReport;
use App\Modules\EduPay\Support\Reckon;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\WorkWages\Tests\CountsQueries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M74.04 The pages of a teacher's pay: from a rate to a receipt, who may see them, every page in both languages. Added by hand (batch 44). */
class PayPagesTest extends TestCase
{
    use CountsQueries;
    use PageWalk;
    use PaySetup;
    use RefreshDatabase;

    private const PAGES = ['index', 'month', 'give', 'payments', 'rates.index', 'rates.create', 'report'];

    public function test_every_page_opens_without_any_data(): void
    {
        foreach (self::PAGES as $page) {
            $this->get(route('panel.coaching_pay.'.$page))->assertOk();
        }
    }

    public function test_from_a_rate_to_a_receipt_with_bangla_digits(): void
    {
        [$a, $t] = [$this->batch('SSC গণিত'), $this->teacher('আসিফ স্যার')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->held($a, '2027-01-02');
        $this->held($a, '2027-01-04');
        $id = (string) $t->id;
        $this->get(route('panel.coaching_pay.month', ['month' => '2027-01']))->assertOk()->assertSee('হার ঠিক করা নেই')->assertDontSee('name="rows['.$id.'][on]"', false);
        $form = ['teacher_id' => $id, 'group_id' => '', 'kind' => 'lesson', 'amount' => '১,৫০০.৫০', 'starts_on' => '২০২৭-০১-০১', 'note' => ''];
        $this->post(route('panel.coaching_pay.rates.store'), ['amount' => ''] + $form)->assertSessionHasErrors('amount');
        $this->post(route('panel.coaching_pay.rates.store'), ['kind' => 'student', 'starts_on' => '২০২৭-০১-০২'] + $form)->assertSessionHasErrors('starts_on');
        $this->post(route('panel.coaching_pay.rates.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('panel.coaching_pay.teacher', $id).'#rates');
        $rate = EduPayRate::query()->sole();
        $this->assertSame(150050, $rate->amount_paisa);
        $this->put(route('panel.coaching_pay.rates.update', $rate), ['amount' => '৫০০'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(50000, $rate->refresh()->amount_paisa);

        $page = $this->get(route('panel.coaching_pay.month', ['month' => '২০২৭-০১']))->assertOk()->assertSee('২টি ক্লাস')->assertSee('৳১,০০০.০০')->assertSee('৩টি ক্লাসের হাজিরা লেখা হয়নি');
        preg_match('/name="rows\['.$id.'\]\[seen\]" value="([^"]+)"/', (string) $page->getContent(), $m);
        $write = ['month' => '2027-01', 'until' => '2027-01-12', 'day' => '২০২৭-০১-১২', 'form_key' => (string) Str::uuid(), 'rows' => [$id => ['on' => '1', 'seen' => $m[1], 'more' => '২৫০', 'more_why' => '', 'less' => '', 'less_why' => '']]];
        $at = route('panel.coaching_pay.month', ['month' => '2027-01', 'until' => '2027-01-12']);
        $this->post(route('panel.coaching_pay.month.store'), $write)->assertRedirect($at)->assertSessionHasErrors('rows.'.$id);
        $this->followingRedirects();
        $this->post(route('panel.coaching_pay.month.store'), $write)->assertOk()->assertSee('যোগ বা বাদ কীসের')->assertSee('value="২৫০"', false);
        $this->followRedirects = false;
        $this->post(route('panel.coaching_pay.month.store'), ['rows' => []] + $write)->assertSessionHasErrors('rows');
        $write['rows'][$id]['more_why'] = 'festival';
        $this->post(route('panel.coaching_pay.month.store'), $write)->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_pay.month.store'), $write)->assertSessionHasNoErrors();
        $slip = EduPaySlip::query()->sole();
        $this->assertSame(125000, $slip->total_paisa);
        $this->get(route('panel.coaching_pay.slip', $slip))->assertOk()->assertSee('উৎসব ভাতা')->assertSee('SSC গণিত: ২টি ক্লাস × ৳৫০০.০০ = ৳১,০০০.০০')->assertSee('৳১,২৫০.০০');
        $this->get(route('panel.vouchers.show', $slip->voucher))->assertOk()->assertSee(route('panel.coaching_pay.teacher', $id));

        $pay = ['pay' => [$id => ['on' => '1', 'amount' => '১,২৫১']], 'account_id' => $this->cash, 'day' => '২০২৭-০১-১২', 'reference' => 'TX9', 'form_key' => (string) Str::uuid()];
        $this->get(route('panel.coaching_pay.give'))->assertOk()->assertSee('আসিফ স্যার');
        $this->post(route('panel.coaching_pay.give.store'), $pay)->assertSessionHasErrors('pay.'.$id);
        $pay['pay'][$id]['amount'] = '১০০০';
        $this->post(route('panel.coaching_pay.give.store'), $pay)->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_pay.give.store'), $pay)->assertSessionHasNoErrors();
        $payment = EduPayPayment::query()->sole();
        $this->get(route('panel.coaching_pay.payment', $payment))->assertOk()->assertSee('সম্মানীর ৳১,০০০.০০ দেওয়া হলো')->assertSee('TX9');
        $this->get(route('panel.coaching_pay.index'))->assertOk()->assertSee('৳২৫০.০০');
        $this->get(route('panel.coaching_pay.rates.edit', $rate))->assertOk()->assertSee('আর বদলানো বা মোছা যায় না');

        // Back in the right order.
        $this->post(route('panel.coaching_pay.slip.undo', $slip), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasErrors();
        $this->post(route('panel.coaching_pay.payment.undo', $payment), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.coaching_pay.slip.undo', $slip), ['reason' => 'ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame([0, 0], [$this->books('5140'), $this->books('2020')]);
        $this->get(route('panel.coaching_pay.teacher', $id))->assertOk()->assertSee('ফেরত নেওয়া হয়েছে');
    }

    public function test_the_report_by_teacher_and_by_batch(): void
    {
        [$a, $t, $two] = [$this->batch(), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->rate($t, 500);
        $this->held($a, '2027-01-02');
        $this->rate($two, 300);
        $this->held($a, '2027-01-04', ['teacher' => (string) $two->party_id]);
        $this->write($t, ['more' => 10000, 'more_why' => 'festival']);
        $this->write($two);
        $this->give($t, 200);
        $of = fn (string $by, ?string $teacher = null) => array_map(fn (array $r) => [$r['label'], $r['lessons'], intdiv($r['total'], 100), intdiv($r['paid'], 100), intdiv($r['owed'], 100)], PayReport::rows($this->coaching, '2027-01-01', '2027-12-31', $by, $teacher));
        $this->assertSame([['Teacher One', 1, 600, 200, 400], ['Teacher Two', 1, 300, 0, 300]], $of('teacher'));
        $this->assertSame([['Batch A', 2, 800, 0, 0], [__('edu_pay.report.no_batch'), 0, 100, 0, 0]], $of('batch'));
        $this->assertSame([['Batch A', 1, 300, 0, 0]], $of('batch', (string) $two->id));
        $this->assertSame([[Reckon::name('2027-01'), 2, 900, 200, 0]], $of('month'));
        $this->get(route('panel.coaching_pay.report', ['by' => 'batch']))->assertOk()->assertSee('৳৮০০.০০');
        $this->get(route('panel.coaching_pay.report', ['by' => 'teacher', 'export' => 'xlsx']))->assertOk();
    }

    public function test_pay_is_private(): void
    {
        [$a, $t] = [$this->batch(), $this->teacher()];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $rate = $this->rate($t, 500);
        $this->held($a, '2027-01-02');
        $slip = $this->write($t);
        $payment = $this->give($t, 100);
        $this->get(route('panel.coaching_teachers.index'))->assertOk()->assertSee(route('panel.coaching_pay.index'));

        // Another centre's rows are not there.
        $this->openHouse('school');
        $this->get(route('panel.coaching_pay.index'))->assertRedirect();
        $this->openHouse('coaching');

        foreach (['viewer', 'data_entry'] as $role) {
            $this->asEduStaff($role);
            foreach ([route('panel.coaching_pay.index'), route('panel.coaching_pay.teacher', $t), route('panel.coaching_pay.month'), route('panel.coaching_pay.slip', $slip), route('panel.coaching_pay.payment', $payment), route('panel.coaching_pay.report')] as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->get(route('panel.coaching_teachers.index'))->assertOk()->assertDontSee(route('panel.coaching_pay.index'));
            $this->openHouse('coaching');
        }

        // Who sees it and writes nothing.
        $this->asEduStaff('viewer', only: ['education.coaching.pay.view', 'education.coaching.batch.view']);
        $this->get(route('panel.coaching_pay.teacher', $t))->assertOk()->assertSee('৳৫০০.০০')->assertDontSee(route('panel.coaching_pay.rates.edit', $rate))->assertDontSee(route('panel.coaching_pay.slip.undo', $slip));
        $this->get(route('panel.coaching_pay.give'))->assertForbidden();
        $this->post(route('panel.coaching_pay.month.store'), [])->assertForbidden();
        $this->delete(route('panel.coaching_pay.rates.destroy', $rate))->assertForbidden();
        $this->post(route('panel.coaching_pay.payment.undo', $payment), ['reason' => 'ভুল লেখা হয়েছে'])->assertForbidden();
    }

    public function test_every_link_and_button_in_both_languages_and_odd_forms(): void
    {
        [$a, $b, $t, $two] = [$this->batch(), $this->batch('Batch B'), $this->teacher(), $this->teacher('Teacher Two')];
        $this->lesson($a, more: ['teacher' => (string) $t->party_id]);
        $this->lesson($b, ['sun'], more: ['teacher' => (string) $two->party_id]);
        $this->rate($t, 500);
        $this->rate($two, 100, 'student');
        $this->rate($two, 0, 'lesson', $a, '2027-03-01');
        $this->admit($b->group, 'Sample Tania', more: ['guardian_name' => 'Sample Mother']);
        $this->held($a, '2027-01-02');
        $this->held($a, '2027-01-04', ['teacher' => null]);
        $this->write($t, ['more' => 100, 'more_why' => 'travel']);
        $this->held($a, '2027-01-06');
        $this->give($t, 100);
        $starts = array_map(fn (string $p) => route('panel.coaching_pay.'.$p), self::PAGES);
        $names = [$this->coaching->name, $this->coachingOwner->name, 'Batch A', 'Batch B', 'Teacher One', 'Teacher Two', 'Mathematics', 'Sample Tania', 'Sample Mother'];
        $faults = [];

        foreach (['bn', 'en'] as $locale) {
            $this->coachingOwner->forceFill(['locale' => $locale])->save();
            // Papers are in the language of the centre's own print sheet, whatever the page speaks.
            $walk = $this->walkPages($starts, $locale === 'bn' ? '#^/panel/coaching_pay#' : '#^/panel/coaching_pay(?!/(slips|payments)/)#', $locale, $names);
            $this->assertGreaterThan(10, $walk['pages']);
            array_push($faults, ...$walk['faults']);
        }

        $this->assertSame([], $faults);
        $teacher = route('panel.coaching_pay.teacher', $t);
        $this->assertSame([], $this->sendOddForms([...$starts, $teacher, route('panel.coaching_pay.month', ['month' => '2027-01', 'teacher' => $two->id])]));
        $this->assertSame([1, 1], [DB::table('edu_pay_slips')->count(), DB::table('edu_pay_payments')->count()]);
    }

    public function test_many_teachers_ask_the_database_no_more_often(): void
    {
        $add = function (int $n) {
            [$batch, $t] = [$this->batch('Batch '.$n), $this->teacher('Teacher No '.$n)];
            $this->lesson($batch, more: ['teacher' => (string) $t->party_id]);
            $this->rate($t, 100, $n % 2 ? 'lesson' : 'student');
            $this->admit($batch->group, 'নমুনা '.$n);
            $this->held($batch, '2027-01-02');
            $this->write($t);
            $this->give($t, 50);
            $this->held($batch, '2027-01-04');
        };
        array_map($add, [1, 2]);
        $this->asksNoMoreWith(array_map(fn (string $p) => route('panel.coaching_pay.'.$p), self::PAGES), fn () => array_map($add, [3, 4, 5, 6]));
    }
}
