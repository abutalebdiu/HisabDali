<?php

namespace App\Modules\DiagBills\Tests;

use App\Models\AuditLog;
use App\Models\Voucher;
use App\Modules\DiagBills\Models\DiagBill;
use App\Modules\DiagBills\Models\DiagBillMoney;
use App\Modules\DiagBills\Support\Bills;
use App\Modules\DiagBills\Support\DiagBillSettings;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Home\Tests\Ids;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M77.02 The pages of the bills as the desk presses them, who may do what, walls between centres, and where a test is never named. Added by hand (batch 45). */
class DiagBillPagesTest extends TestCase
{
    use DiagSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCentre();
    }

    /** The form of a new bill. @param list<DiagTest> $tests @param array<string, mixed> $more */
    private function press(array $tests, array $more = []): TestResponse
    {
        return $this->post(route('panel.diag_bills.store'), $more + ['tests' => array_map(fn (DiagTest $t) => (string) $t->getKey(), $tests), 'less' => '', 'less_percent' => '', 'less_why' => '', 'pay' => 'whole', 'paid' => '', 'account_id' => $this->till(), 'day' => '2027-01-20', 'ready_day' => '', 'ready_time' => '', 'form_key' => $this->key()]);
    }

    public function test_the_desk_writes_a_bill_with_bangla_digits(): void
    {
        [$a, $b] = [$this->diagTest('কখগ টেস্ট', 400), $this->diagTest('ঘঙচ টেস্ট', 600, 'xray')];
        $this->whole($this->get(route('panel.diag_bills.create')))->assertSee('কখগ টেস্ট')->assertSee('৳৬০০.০০')->assertSee('data-price="40000"', false)->assertDontSee('শ্রমিক');
        $key = $this->key();
        $form = ['less_percent' => '১০', 'less_why' => 'doctor', 'pay' => 'part', 'paid' => '৫০০', 'ready_day' => '২০২৭-০১-২১', 'ready_time' => '17:30', 'form_key' => $key];
        $this->press([$a, $b], $form)->assertSessionHasNoErrors();
        $this->press([$a, $b], $form)->assertSessionHasNoErrors();
        $bill = DiagBill::query()->sole();
        $this->assertSame([100000, 10000, 90000, 'doctor', 40000, '2027-01-21 17:30'], [$bill->gross_paisa, $bill->less_paisa, $bill->net_paisa, $bill->less_why, Bills::owed($bill), $bill->ready_by->timezone('Asia/Dhaka')->format('Y-m-d H:i')]);

        $page = $this->whole($this->get(route('panel.diag_bills.show', $bill)))->assertSee('বিল ১')->assertSee('৳৪০০.০০')->assertSee('কখগ টেস্ট');
        $text = trim((string) preg_replace('#^.*<textarea id="bill_text"[^>]*>(.*?)</textarea>.*$#s', '$1', (string) $page->getContent()));
        $this->assertStringContainsString('বাকি ৳৪০০.০০', $text);
        $this->assertStringNotContainsString('টেস্ট', $text);

        $this->whole($this->get(route('panel.diag_bills.index')))->assertSee('বিল ১')->assertSee('বাকি ৳৪০০.০০')->assertDontSee('কখগ টেস্ট');
        $this->whole($this->get(route('panel.diag_bills.owed')))->assertSee('বিল ১')->assertDontSee('কখগ টেস্ট');
        $this->get(route('panel.diag_bills.index', ['q' => '১']))->assertRedirect(route('panel.diag_bills.show', $bill));
        $this->whole($this->get(route('panel.diag_bills.index', ['q' => '৭৭'])))->assertSee(__('diag_bills.not_found'));
        $this->whole($this->get(route('panel.diag_bills.index', ['q' => ['x'], 'day' => '2027-13-40'])))->assertDontSee(__('diag_bills.not_found'));

        // Two on a page, one on the small slip.
        $this->whole($this->get(route('panel.diag_bills.print', $bill)))->assertSee('রোগীর কপি')->assertSee('সেন্টারের কপি')->assertSee('কখগ টেস্ট')->assertSee('৯০০');
        $this->whole($this->get(route('panel.diag_bills.print', [$bill, 'paper' => 'thermal80'])))->assertDontSee('সেন্টারের কপি');

        $this->post(route('panel.diag_bills.take', $bill), ['paid' => '৪০০', 'account_id' => $this->till(), 'day' => '2027-01-20', 'form_key' => $this->key()])->assertSessionHasNoErrors()->assertSessionHas('success', __('diag_bills.done.taken', ['sum' => '৳৪০০.০০']));
        $this->assertSame([900.0, 2], [$this->ledger('4999'), DiagBillMoney::query()->count()]);
        $this->whole($this->get(route('panel.vouchers.show', Voucher::query()->firstOrFail())))->assertSee(route('panel.diag_bills.show', $bill))->assertDontSee('কখগ টেস্ট');
    }

    public function test_a_refused_form_comes_back_filled_in(): void
    {
        $a = $this->diagTest('A', 400);
        $this->from(route('panel.diag_bills.create'))->press([], ['tests' => null])->assertSessionHasErrors('tests');
        $this->press([$a], ['less' => '10', 'less_percent' => '5', 'less_why' => 'poor'])->assertSessionHasErrors('less');
        $this->press([$a], ['pay' => 'part'])->assertSessionHasErrors('paid');
        $this->press([$a], ['ready_time' => '10:00'])->assertSessionHasErrors('ready_day');
        $this->press([$a], ['day' => '2027-01-21'])->assertSessionHasErrors('day');
        $this->press([$a], ['less' => ['1'], 'less_why' => ['poor'], 'pay' => ['whole'], 'paid' => ['1'], 'account_id' => ['x'], 'patient' => ['x'], 'referrer' => ['x'], 'form_key' => ['x']])->assertSessionHasErrors(['less', 'less_why', 'pay', 'paid', 'account_id', 'patient', 'referrer', 'form_key']);
        $this->whole($this->get(route('panel.diag_bills.create')));
        $this->from(route('panel.diag_bills.create'))->press([$a], ['pay' => 'part', 'paid' => '৫০০'])->assertSessionHasErrors('paid');
        $this->whole($this->get(route('panel.diag_bills.create')))->assertSeeInOrder(['value="'.$a->getKey().'"', 'checked'], false);
        $this->assertSame(0, DiagBill::query()->count());
    }

    public function test_the_steps_on_the_page_of_a_bill(): void
    {
        $bill = $this->bill([$this->diagTest('A', 400), $this->diagTest('B', 600), $this->diagTest('C', 500)], ['whole' => true, 'account_id' => $this->till()]);
        [$a, $b] = $bill->lines()->get()->all();
        $this->whole($this->get(route('panel.diag_bills.show', $bill)))->assertSee(route('panel.diag_bills.drop', [$bill, $a]));
        $send = fn (string $step, array $with, array $data = []) => $this->from(route('panel.diag_bills.show', $bill))->post(route('panel.diag_bills.'.$step, $with), $data + ['form_key' => $this->key()]);
        $send('drop', [$bill, $a])->assertSessionHasErrors('account_id');
        $send('drop', [$bill, $a], ['account_id' => $this->till()])->assertSessionHasNoErrors();
        $send('less', [$bill], ['less' => '১০০', 'less_why' => 'staff'])->assertSessionHasErrors('account_id');
        $send('less', [$bill], ['less' => '১০০', 'less_why' => 'staff', 'account_id' => $this->till()])->assertSessionHasNoErrors();
        $this->assertSame([1000.0, 0], [$this->ledger('4999'), Bills::owed($bill->refresh())]);
        $back = $bill->money()->where('kind', 'back')->orderBy('number')->first();
        $send('undo', [$bill, $back], ['reason' => 'nonsense'])->assertSessionHasErrors('reason');
        $send('undo', [$bill, $back], ['reason' => 'other'])->assertSessionHasNoErrors();
        $this->whole($this->get(route('panel.diag_bills.show', $bill)))->assertSee(__('diag_bills.buttons.back'));
        $send('back', [$bill], ['account_id' => $this->till()])->assertSessionHasNoErrors();
        $b->forceFill(['ready_at' => now()])->save();
        $this->whole($this->get(route('panel.diag_bills.show', $bill)))->assertDontSee(route('panel.diag_bills.drop', [$bill, $b]))->assertSee(__('diag_bills.errors.ready'));
        $send('cancel', [$bill], ['why' => 'other', 'account_id' => $this->till()])->assertSessionHasErrors('form');
        $b->forceFill(['ready_at' => null])->save();
        $send('cancel', [$bill], ['why' => 'other', 'account_id' => $this->till()])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->ledger('4999'));
        $this->whole($this->get(route('panel.diag_bills.show', $bill)))->assertDontSee(route('panel.diag_bills.take', $bill));
        $this->whole($this->get(route('panel.diag_bills.print', $bill)));
        $this->whole($this->get(route('panel.diag_bills.index')));
        $this->put(route('panel.diag_bills.settings.keep'), ['less_percent' => '১৫', 'owed' => 'off'])->assertSessionHasNoErrors();
        $this->assertSame([15, false], [DiagBillSettings::lessPercent($this->centre->refresh()), DiagBillSettings::warnsOwed($this->centre)]);

        // No test and no sum in the change log, and none in the words of the journal.
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'health.diagnostic.bill.%')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('বিল ১', $log);

        foreach (['"A"', '40000', '৪০০', '100000'] as $never) {
            $this->assertStringNotContainsString($never, $log);
        }
    }

    public function test_the_desk_and_who_only_looks(): void
    {
        $test = $this->diagTest('A', 400);
        $bill = $this->bill([$test, $this->diagTest('B', 100)], ['paid' => 10000, 'account_id' => $this->till()]);
        $this->asCentreStaff('data_entry', without: ['health.diagnostic.bill.manage'], with: ['health.diagnostic.bill.view', 'health.diagnostic.bill.record']);
        $page = $this->whole($this->get(route('panel.diag_bills.show', $bill)));

        foreach (['cancel', 'less', 'back'] as $step) {
            $page->assertDontSee(route('panel.diag_bills.'.$step, $bill).'"', false);
        }

        $this->whole($this->get(route('panel.diag_bills.create')))->assertSee(__('diag_bills.new.less_none'));
        $this->press([$test], ['less' => '1', 'less_why' => 'poor'])->assertSessionHasErrors('less');
        $this->press([$test])->assertSessionHasNoErrors();
        $this->post(route('panel.diag_bills.cancel', $bill), ['why' => 'other', 'form_key' => $this->key()])->assertForbidden();
        $this->post(route('panel.diag_bills.drop', [$bill, $bill->lines()->first()]), ['form_key' => $this->key()])->assertForbidden();
        $this->post(route('panel.diag_bills.undo', [$bill, $bill->money()->first()]), ['reason' => 'other'])->assertForbidden();
        $this->get(route('panel.diag_bills.settings'))->assertForbidden();

        $this->asCentreStaff('viewer');
        $this->get(route('panel.diag_bills.index'))->assertForbidden();
        $this->get(route('panel.diag_bills.show', $bill))->assertForbidden();
    }

    public function test_another_centre_sees_nothing(): void
    {
        $test = $this->diagTest('A', 400);
        $bill = $this->bill([$test, $this->diagTest('B', 100)], ['paid' => 10000, 'account_id' => $this->till()]);
        [$line, $money, $till] = [$bill->lines()->first(), $bill->money()->first(), $this->till()];
        ['business' => $other] = $this->signInOwner('diagnostic');

        foreach (['show', 'print'] as $page) {
            $this->get(route('panel.diag_bills.'.$page, $bill))->assertNotFound();
        }

        $data = ['form_key' => $this->key(), 'why' => 'other', 'less' => 1, 'less_why' => 'poor', 'reason' => 'other'];

        foreach ([['take', [$bill]], ['less', [$bill]], ['cancel', [$bill]], ['back', [$bill]], ['drop', [$bill, $line]], ['undo', [$bill, $money]]] as [$step, $with]) {
            $this->post(route('panel.diag_bills.'.$step, $with), $data)->assertNotFound();
        }

        $this->get(route('panel.diag_bills.index'))->assertOk()->assertDontSee('বিল ১');
        $this->press([$test], ['account_id' => null, 'pay' => 'later'])->assertSessionHasErrors('tests');
        $this->press([$test], ['account_id' => $till])->assertSessionHasErrors('account_id');
        $this->assertSame(0, Bills::query($other)->count());
    }

    public function test_every_link_in_english(): void
    {
        $bill = $this->bill([$this->diagTest('Sample one', 400, 'blood', 5), $this->diagTest('Sample two', 100, 'xray')], ['paid' => 10000, 'account_id' => $this->till(), 'less' => 1000, 'less_why' => 'staff']);
        Bills::drop($bill->lines()->first(), ['account_id' => $this->till(), 'form_key' => $this->key()], $this->by());
        $gone = $this->bill([DiagTest::query()->first()]);
        Bills::cancel($gone, ['why' => 'twice', 'form_key' => $this->key()], $this->by());
        $this->whole($this->withSession(['locale' => 'en'])->get(route('panel.diag_bills.show', $bill)))->assertSee('Bill 1');
        // The paper of a bill speaks the language of the papers of the centre, not that of the page.
        $walk = $this->walkPages([route('panel.diag_bills.index'), route('panel.diag_tests.index'), route('panel.diag_income.index')], '#^/panel/diag_(bills|tests|income)(?!.*/print$)#', 'en', ['পরীক্ষার দোকান']);
        $this->assertSame([], $walk['faults']);
        $this->assertGreaterThan(8, $walk['pages']);
    }
}
