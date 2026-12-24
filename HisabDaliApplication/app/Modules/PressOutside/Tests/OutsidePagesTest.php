<?php

namespace App\Modules\PressOutside\Tests;

use App\Modules\PressEstimates\Tests\EstimateHelp;
use App\Modules\PressOutside\Models\PressOutsideBill;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressRates\Tests\PressSetup;
use App\Modules\PressStock\Tests\PaperHelp;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** M46.05 The pages of work done outside: forms with Bangla digits, no price for who may not see one, another business, English, slip and reports. Added by hand (batch 29). */
class OutsidePagesTest extends TestCase
{
    use EstimateHelp;
    use PaperHelp;
    use PressSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPress();
    }

    /** @return array<string, mixed> */
    private function form(array $rows, array $more = []): array
    {
        return $more + ['form_key' => $this->key(), 'supplier_name' => 'রহমান ল্যামিনেশন', 'supplier_mobile' => '০১৭১১০০০৪৭১', 'day' => '2026-12-20', 'due_on' => '2026-12-22', 'rows' => $rows + [5 => ['job_id' => '', 'kind' => '', 'what' => '', 'sent' => '', 'price' => '', 'basis' => 'each']]];
    }

    private function given(): PressOutsideWork
    {
        $this->post(route('panel.press_outside.store'), $this->form([['job_id' => (string) $this->plainJob()->getKey(), 'kind' => 'f:'.$this->lamination->getKey(), 'what' => '', 'sent' => '১,০০০', 'price' => '১.৫০', 'basis' => 'each']]))->assertSessionHasNoErrors();

        return PressOutsideWork::query()->with('rows')->orderByDesc('no')->first();
    }

    public function test_from_giving_to_the_bill(): void
    {
        $job = $this->plainJob();
        $this->get(route('panel.press_outside.index'))->assertOk()->assertSee(__('press_outside.none_yet'));
        $this->get(route('panel.press_outside.create', ['job' => $job->getKey()]))->assertOk()->assertSee('value="'.$job->getKey().'" selected', false)->assertSee(__('press_outside.fields.price'));
        $work = $this->given();
        $row = $work->rows->sole();
        $this->assertSame([1000, 'each', 150], [$row->sent, $row->basis, $row->price_paisa]);
        $this->get(route('panel.press_outside.index'))->assertOk()->assertSee('রহমান ল্যামিনেশন')->assertSee(__('press_outside.late_line', ['n' => '১']))->assertDontSee('1711000471');
        $this->get(route('panel.press_outside.index', ['q' => 'রহমান']))->assertOk()->assertSee('ক্যাশ মেমো');
        $this->get(route('panel.press_outside.index', ['q' => '১']))->assertOk()->assertSee('ক্যাশ মেমো');

        $this->post(route('panel.press_outside.back', $work), ['form_key' => $this->key(), 'day' => '2026-12-23', 'rows' => [(string) $row->getKey() => ['good' => '১,২০০', 'spoilt' => '']]])->assertSessionHasErrors('rows.'.$row->getKey().'.good');
        $this->post(route('panel.press_outside.back', $work), ['form_key' => $this->key(), 'day' => '2026-12-23', 'rows' => [(string) $row->getKey() => ['good' => '৯৮০', 'spoilt' => '২০']]])->assertSessionHasNoErrors();
        $this->assertSame('back', $work->refresh()->state);
        $this->get(route('panel.press_outside.index', ['tab' => 'to_bill']))->assertOk()->assertSee('রহমান ল্যামিনেশন');
        $this->post(route('panel.press_outside.price', $row), ['price' => '১.৬০', 'basis' => 'each'])->assertSessionHasNoErrors();
        // 980 good ones at ৳1.60.
        $this->get(route('panel.press_outside.bills.create', ['party' => $work->party_id, 'work' => $work->getKey()]))->assertOk()->assertSee('value="১৫৬৮"', false);
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'party_id' => (string) $work->party_id, 'day' => '2026-12-23', 'bill_no' => '৫৫', 'rows' => [(string) $row->getKey() => '১,৫৬৮'], 'paid' => '৫০০', 'account_id' => $this->pressCash])->assertSessionHasNoErrors();
        $bill = PressOutsideBill::query()->sole();
        $this->assertSame([156800, 50000], [$bill->total_paisa, $bill->paid_paisa]);
        $this->get(route('panel.press_outside.bills.show', $bill))->assertOk()->assertSee('৳১,০৬৮.০০');
        $this->get(route('panel.press_jobs.show', $row->job_id))->assertOk()->assertSee('৳১,৫৬৮.০০');
        $this->get(route('panel.vouchers.show', $bill->voucher_id))->assertOk()->assertSee(route('panel.press_outside.bills.show', $bill), false);
        $this->post(route('panel.press_outside.bills.undo', $bill), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.press_outside.bills.undo', $bill), ['reason' => 'ভুল টাকা লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame('undone', $bill->refresh()->state);
        $this->post(route('panel.press_outside.store'), $this->form([['kind' => 'k:die', 'sent' => '']]))->assertSessionHasErrors('rows.0.sent');
        $this->post(route('panel.press_outside.store'), $this->form([]))->assertSessionHasErrors('rows');
    }

    public function test_a_bill_leaves_out_the_works_without_a_sum_however_many_wait(): void
    {
        $work = $this->given();
        $row = (string) $work->rows->sole()->getKey();
        $empty = array_fill_keys(array_map(fn () => $this->key(), range(1, 205)), '');
        $form = ['party_id' => (string) $work->party_id, 'day' => '2026-12-23'];
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'rows' => $empty] + $form)->assertSessionHasErrors(['rows' => __('press_outside.errors.no_sum')]);
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'rows' => $empty + [$row => '১,৫০০']] + $form)->assertSessionHasNoErrors();
        $this->assertSame(150000, PressOutsideBill::query()->sole()->total_paisa);
    }

    public function test_staff_give_and_take_back_without_seeing_a_price(): void
    {
        $work = $this->given();
        $row = $work->rows->sole();
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'party_id' => (string) $work->party_id, 'day' => '2026-12-23', 'rows' => [(string) $row->getKey() => '1500']])->assertSessionHasNoErrors();
        $bill = PressOutsideBill::query()->sole();
        $this->asPressStaff();

        foreach ([route('panel.press_outside.index'), route('panel.press_outside.show', $work), route('panel.press_outside.print', $work), route('panel.press_outside.create'), route('panel.press_outside.report'), route('panel.press_jobs.show', $row->job_id).'?x=1'] as $url) {
            $page = $this->get($url)->assertOk()->assertDontSee('১.৫০')->assertDontSee('৳১,৫০০')->assertDontSee('1711000471');
            str_contains($url, 'press_jobs') || $page->assertDontSee(__('press_outside.fields.price'));
        }

        foreach ([route('panel.press_outside.suppliers'), route('panel.press_outside.bills.create', ['party' => $work->party_id]), route('panel.press_outside.bills.show', $bill)] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post(route('panel.press_outside.price', $row), ['price' => '2', 'basis' => 'each'])->assertForbidden();
        // A price somebody sends anyway is not kept.
        $this->post(route('panel.press_outside.store'), $this->form([['kind' => 'k:die', 'sent' => '৫০০', 'price' => '9', 'basis' => 'each']]))->assertSessionHasNoErrors();
        $new = PressOutsideWork::query()->with('rows')->orderByDesc('no')->first();
        $this->assertNull($new->rows->sole()->price_paisa);
        $this->post(route('panel.press_outside.back', $new), ['form_key' => $this->key(), 'day' => '2026-12-23', 'rows' => [(string) $new->rows[0]->getKey() => ['good' => '৫০০']]])->assertSessionHasNoErrors();
        $this->asPressStaff('viewer');
        $this->get(route('panel.press_outside.index'))->assertOk()->assertDontSee(__('press_outside.give'));
        $this->get(route('panel.press_outside.create'))->assertForbidden();
    }

    public function test_another_business_sees_nothing(): void
    {
        $work = $this->given();
        $row = $work->rows->sole();
        $this->freshAccess();
        $this->signInOwner('printing');
        $this->get(route('panel.press_outside.show', $work))->assertNotFound();
        $this->get(route('panel.press_outside.print', $work))->assertNotFound();
        $this->post(route('panel.press_outside.price', $row), ['price' => '2', 'basis' => 'each'])->assertNotFound();
        $this->post(route('panel.press_outside.cancel', $work), ['reason' => 'ভুল লেখা হয়েছে'])->assertNotFound();
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'party_id' => (string) $work->party_id, 'day' => '2026-12-23', 'rows' => [(string) $row->getKey() => '5']])->assertNotFound();
        $this->get(route('panel.press_outside.index'))->assertOk()->assertDontSee('রহমান');
    }

    public function test_every_page_in_both_languages_the_slip_and_the_reports(): void
    {
        $work = $this->given();
        $row = $work->rows->sole();
        $this->post(route('panel.press_outside.back', $work), ['form_key' => $this->key(), 'day' => '2026-12-23', 'back_note' => 'বিকালে', 'rows' => [(string) $row->getKey() => ['good' => '৫০০', 'spoilt' => '৫০']]])->assertSessionHasNoErrors();
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'party_id' => (string) $work->party_id, 'day' => '2026-12-23', 'rows' => [(string) $row->getKey() => '750'], 'pay_all' => '1', 'account_id' => $this->pressCash])->assertSessionHasNoErrors();
        $bill = PressOutsideBill::query()->sole();
        $this->assertSame(75000, $bill->paid_paisa);
        $open = $this->given();
        $mistake = $this->given();
        $this->post(route('panel.press_outside.cancel', $mistake), ['reason' => 'ভুল করে লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->post(route('panel.press_outside.close', $work), ['reason' => 'বাকিটা পাওয়া যাচ্ছে না'])->assertSessionHasNoErrors();
        $pages = array_map(fn (string $tab) => route('panel.press_outside.index', ['tab' => $tab]), ['out', 'to_bill', 'done', 'all']);
        array_push($pages, route('panel.press_outside.create'), route('panel.press_outside.suppliers'), route('panel.press_outside.bills.show', $bill), route('panel.press_outside.bills.create', ['party' => $work->party_id]), route('panel.press_jobs.show', $row->job_id), route('panel.vouchers.show', $bill->voucher_id));
        array_push($pages, ...array_map(fn ($w) => route('panel.press_outside.show', $w), [$work, $open, $mistake]), ...array_map(fn (string $by) => route('panel.press_outside.report', ['by' => $by]), ['supplier', 'what', 'job', 'month']));

        foreach (['bn', 'en'] as $locale) {
            $this->pressOwner->forceFill(['locale' => $locale])->save();

            foreach ($pages as $url) {
                $html = $this->withSession(['locale' => $locale, CurrentBusiness::SESSION_KEY => $this->press->getKey()])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/\b(press_outside|press_stock|press_rates|reports|ui)\.[a-z_]+/', (string) preg_replace('/(href|action|formaction|src|for|id|name|value)="[^"]*"/', '', $html), $locale.' '.$url);
            }
        }

        $this->pressOwner->forceFill(['locale' => 'bn'])->save();
        $this->withSession(['locale' => 'bn']);
        $slip = $this->get(route('panel.press_outside.print', $open))->assertOk()->assertSee('রহমান ল্যামিনেশন')->assertSee('ক্যাশ মেমো')->getContent();
        $this->assertStringNotContainsString('৳', $slip);
        $this->assertStringNotContainsString('1711000471', $slip);
        // Two papers that stand: 2,000 went, 500 good, 50 spoilt.
        $this->get(route('panel.press_outside.report'))->assertOk()->assertSee('২,০০০')->assertSee('৯.১%')->assertSee('৳৭৫০');

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $this->get(route('panel.press_outside.report', ['export' => $format]))->assertOk();
        }
    }

    /** Batch 30: a made up row of the form is refused in words, not with an error of the server. */
    public function test_a_made_up_row_of_a_bill_is_refused_in_words(): void
    {
        $this->post(route('panel.press_outside.bills.store'), ['form_key' => $this->key(), 'party_id' => (string) $this->given()->party_id, 'day' => '2026-12-23', 'rows' => ['x' => '5']])->assertSessionHasErrors(['rows' => __('press_outside.errors.row_gone')]);
        $this->assertSame(0, \App\Modules\PressOutside\Models\PressOutsideBill::query()->count());
    }
}
