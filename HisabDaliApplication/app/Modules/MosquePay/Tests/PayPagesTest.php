<?php

namespace App\Modules\MosquePay\Tests;

use App\Modules\Funds\Models\Fund;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M48.03 The pages of the pay: forms with Bangla digits, permissions, other mosques, M79, paper and Excel, English. Added by hand (batch 30). */
class PayPagesTest extends TestCase
{
    use PaySetup;
    use RefreshDatabase;

    public function test_from_a_new_person_to_money_given_with_bangla_digits(): void
    {
        $form = ['name' => 'হাফেজ মোঃ ইব্রাহিম', 'mobile' => '০১৭১১০০০৭৭১', 'post' => 'muazzin', 'from' => '২০২৬-১১-০১', 'monthly' => '৯,০০০', 'rate_from' => '২০২৬-১১-০১', 'pay_day' => '৫'];
        $this->post(route('panel.mosque_pay.person.store'), $form)->assertSessionHasNoErrors()->assertRedirect();
        $staff = MosqueStaff::query()->where('post', 'muazzin')->firstOrFail();
        $this->assertSame(['2026-11-01', 5, 9000_00], [$staff->from_on->toDateString(), $staff->pay_day, $staff->rates()->value('monthly_paisa')]);
        $this->get(route('panel.mosque_pay.person', $staff))->assertOk()->assertSee('৳৯,০০০')->assertSee('০১৭১১');
        $this->get(route('panel.mosque_pay.index'))->assertOk()->assertSee('নভেম্বর ২০২৬ মাসের বেতন লিখুন')->assertSee('ডিসেম্বর ২০২৬ মাসের বেতন লিখুন');

        // Without a month the page opens the one that waits.
        $page = $this->get(route('panel.mosque_pay.sheet'))->assertOk()->assertSee('নভেম্বর ২০২৬ মাসের বেতন')->assertSee('৳১২,০০০');
        $rows = fn (string $add) => collect([$this->imam, $this->khadem, $staff])->mapWithKeys(fn ($s) => [(string) $s->getKey() => ['on' => '1', 'seen' => ['imam' => 1200000, 'khadem' => 600000, 'muazzin' => 900000][$s->post], 'add' => $s->post === 'imam' ? $add : '', 'add_words' => '']])->all();
        $post = ['month' => '2026-11', 'day' => '২০২৬-১১-৩০', 'form_key' => (string) Str::uuid(), 'rows' => $rows('৩,০০০')];
        $this->from(route('panel.mosque_pay.sheet'))->post(route('panel.mosque_pay.sheet.store'), $post)->assertSessionHasErrors('rows.'.$this->imam->getKey());
        $this->assertSame(0, MosqueWage::query()->count());
        $post['rows'][(string) $this->imam->getKey()]['add_words'] = 'ঈদ বোনাস';
        $this->post(route('panel.mosque_pay.sheet.store'), $post)->assertSessionHasNoErrors();
        $this->assertSame(30000_00, (int) MosqueWage::query()->sum('total_paisa'));
        $this->get(route('panel.mosque_pay.sheet', ['month' => '2026-11']))->assertOk()->assertSee('ঈদ বোনাস')->assertSee('৳৩০,০০০');
        $this->get(route('panel.mosque_pay.sheet.print', ['month' => '2026-11']))->assertOk()->assertSee('সই')->assertSee('ঈদ বোনাস');

        $this->get(route('panel.mosque_pay.pay'))->assertOk()->assertSee('মাওলানা আব্দুল হক')->assertDontSee('name="zakat_yes"', false);
        $pay = ['pay' => [(string) $staff->getKey() => ['on' => '1', 'amount' => '৪,৫০০'], (string) $this->khadem->getKey() => ['amount' => '৬০০০']], 'account_id' => $this->cash, 'day' => '2026-12-23', 'reference' => 'ভাউচার ৭', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.mosque_pay.pay.store'), $pay)->assertSessionHasNoErrors();
        $slip = MosquePayment::query()->sole();
        $this->assertSame([4500_00, (string) $staff->getKey()], [$slip->amount_paisa, (string) $slip->staff_id]);
        $this->get(route('panel.mosque_pay.slip', $slip))->assertOk()->assertSee('হাফেজ মোঃ ইব্রাহিম')->assertSee('৪,৫০০')->assertSee('ভাউচার ৭');
        $this->get(route('panel.mosque_pay.payment', $slip->run_id))->assertOk()->assertSee('হাফেজ মোঃ ইব্রাহিম');
        $this->get(route('panel.mosque_pay.payments'))->assertOk()->assertSee('৳৪,৫০০');
        $this->get(route('panel.vouchers.show', $slip->voucher_id))->assertOk()->assertSee(route('panel.mosque_pay.person', $staff));

        $this->post(route('panel.mosque_pay.slip.undo', $slip), ['reason' => 'ভুল মানুষের নামে লেখা'])->assertSessionHasNoErrors();
        $this->assertFalse($slip->refresh()->load('voucher')->stands());
        $this->post(route('panel.mosque_pay.wage.undo', MosqueWage::query()->where('staff_id', $staff->getKey())->first()), ['reason' => 'মাস ভুল লেখা হয়েছে'])->assertSessionHasNoErrors();
        $this->assertSame(1, MosqueWage::query()->whereNotNull('undone_at')->count());
    }

    public function test_the_form_asks_about_zakat(): void
    {
        $fund = tap(new Fund, fn (Fund $f) => $f->forceFill(['business_id' => $this->mosque->getKey(), 'name' => 'যাকাত', 'kind' => Fund::ZAKAT])->save());
        \App\Modules\Ledger\Support\Posting::post($this->mosque, '2026-12-01', [['account' => '1010', 'debit' => 9000_00], ['account' => '3010', 'credit' => 9000_00]], ['type' => 'test', 'id' => (string) Str::uuid()], dimensions: ['fund_id' => (string) $fund->getKey()]);
        $this->wrote('2026-11', [$this->khadem]);
        $pay = ['pay' => [(string) $this->khadem->getKey() => ['on' => '1', 'amount' => '6000']], 'account_id' => $this->cash, 'day' => '2026-12-23', 'fund_id' => (string) $fund->getKey(), 'form_key' => (string) Str::uuid()];
        $this->from(route('panel.mosque_pay.pay'))->followingRedirects()->post(route('panel.mosque_pay.pay.store'), $pay)->assertOk()->assertSee('name="zakat_yes"', false)->assertSee('একজন আলেমের কাছে জেনে নিন');
        $this->assertSame(0, MosquePayment::query()->count());
        $this->post(route('panel.mosque_pay.pay.store'), $pay + ['zakat_yes' => '1'])->assertSessionHasNoErrors();
        $this->assertSame((string) $fund->getKey(), (string) MosquePayment::query()->sole()->voucher->fund_id);
        $this->get(route('panel.mosque_pay.person', $this->khadem))->assertOk()->assertSee('যাকাত');
    }

    public function test_who_may_see_and_write(): void
    {
        $wage = $this->wrote('2026-11', [$this->imam])->first();
        $voucher = $wage->voucher_id;
        // The cashier's helper sees neither the pages nor the sums, also not by the voucher.
        $this->asMosqueStaff('data_entry');

        foreach (['index', 'sheet', 'payments', 'report', 'pay'] as $page) {
            $this->get(route('panel.mosque_pay.'.$page))->assertForbidden();
        }

        $this->get(route('panel.vouchers.show', $voucher))->assertForbidden();
        $this->post(route('panel.mosque_pay.pay.store'), [])->assertForbidden();
        // The manager without "manage" only reads.
        $this->asMosqueStaff('manager', ['community.mosque.pay.manage']);
        $this->get(route('panel.mosque_pay.person', $this->imam))->assertOk()->assertDontSee('name="until"', false)->assertDontSee('name="monthly"', false);
        $this->get(route('panel.mosque_pay.sheet', ['month' => '2026-12']))->assertOk()->assertDontSee('name="form_key"', false);
        $this->get(route('panel.mosque_pay.pay'))->assertForbidden();
        $this->post(route('panel.mosque_pay.person.rate', $this->imam), [])->assertForbidden();

        // Another mosque finds nothing of this one.
        $this->signInOwner('mosque');
        $this->get(route('panel.mosque_pay.person', $this->imam))->assertNotFound();
        $this->post(route('panel.mosque_pay.wage.undo', $wage), ['reason' => 'অন্য মসজিদের লেখা'])->assertNotFound();
        $this->get(route('panel.mosque_pay.index'))->assertOk()->assertDontSee('মাওলানা আব্দুল হক');
        // A shop has no such pages.
        $this->signInOwner('retail');
        $this->get(route('panel.mosque_pay.index'))->assertRedirect();
    }

    /** The journal is open to more people than the pay: no post and no words of a pay voucher stand in it, also not once it is taken back. */
    public function test_the_books_do_not_say_whose_pay_it_is(): void
    {
        $id = (string) $this->imam->getKey();
        $wage = $this->wrote('2026-11', [$this->imam], [$id => ['add' => 50000, 'add_words' => 'ঈদ বোনাস']])->first();
        $payment = $this->gave([$id => 1000], ['note' => 'ঘরভাড়ার জন্য'])->payments()->with('voucher')->sole();
        \App\Modules\MosquePay\Support\Pays::undo($payment, 'ভুল করে লেখা হয়েছিল', $this->mosqueUserId);

        foreach ([$wage->voucher, $payment->voucher] as $voucher) {
            $this->assertSame(__('vouchers.types.'.$voucher->voucher_type, [], 'bn').' '.$voucher->number, \App\Models\JournalEntry::query()->findOrFail($voucher->journal_entry_id)->description);
        }

        $this->asMosqueStaff('manager', ['community.mosque.pay.view', 'community.mosque.pay.manage']);

        foreach ([route('panel.journal.index'), route('panel.journal.show', $wage->voucher->journal_entry_id), route('panel.journal.show', $payment->voucher->journal_entry_id)] as $url) {
            $this->get($url)->assertOk()->assertDontSee('ঈদ বোনাস')->assertDontSee('ঘরভাড়ার জন্য')->assertDontSee('আব্দুল হক');
        }
    }

    public function test_with_hr_on_the_page_leads_there_and_what_is_owed_can_be_given(): void
    {
        $this->wrote('2026-11', [$this->imam]);
        $this->hr(true);
        $this->get(route('panel.mosque_pay.index'))->assertOk()->assertSee('বেতন এখন কর্মচারীর পাতায়')->assertSee('নভেম্বর ২০২৬')->assertDontSee('id="add"', false);
        $this->get(route('panel.mosque_pay.sheet', ['month' => '2026-12']))->assertOk()->assertDontSee('type="checkbox" name="rows', false);
        $this->post(route('panel.mosque_pay.person.rate', $this->imam), ['monthly' => '100', 'rate_from' => '2026-12-01'])->assertSessionHasErrors('form');
        $this->get(route('panel.mosque_pay.pay'))->assertOk()->assertSee('৳১২,০০০');
    }

    public function test_the_year_by_person_and_month_and_excel(): void
    {
        $this->wrote('2026-10', [$this->imam, $this->khadem]);
        $this->wrote('2026-11', [$this->imam]);
        $this->gave([(string) $this->imam->getKey() => 20000]);
        $this->get(route('panel.mosque_pay.report'))->assertOk()->assertSee('৳২৪,০০০')->assertSee('৳২০,০০০')->assertSee('৳৪,০০০')->assertSee('৳৩০,০০০');
        $this->get(route('panel.mosque_pay.report', ['person' => $this->khadem->getKey()]))->assertOk()->assertSee('অক্টোবর ২০২৬')->assertSee('৳৬,০০০')->assertDontSee('৳২৪,০০০');
        $this->get(route('panel.mosque_pay.report', ['by' => 'month', 'export' => 'xlsx']))->assertOk();
        $this->get(route('panel.mosque_pay.report', ['export' => 'pdf']))->assertOk()->assertSee('৳২৪,০০০');
        $this->get(route('panel.reports.index'))->assertOk()->assertSee('ইমাম, মুয়াজ্জিন ও খাদেমের বেতন');
    }

    public function test_every_page_in_english_and_with_many_people(): void
    {
        $this->wrote('2026-11', [$this->imam], [(string) $this->imam->getKey() => ['add' => 100_00, 'add_words' => 'Eid', 'less' => 50_00, 'less_words' => 'off']]);
        $run = $this->gave([(string) $this->imam->getKey() => 100]);
        \App\Modules\MosquePay\Support\Staff::leave($this->khadem, '2026-12-01');
        app()->setLocale('en');
        $this->withSession(['locale' => 'en']);
        $pages = ['index' => [], 'sheet' => ['month' => '2026-11'], 'sheet.print' => ['month' => '2026-11'], 'pay' => [], 'payments' => [], 'payment' => [$run], 'slip' => [$run->payments()->first()], 'report' => [], 'person' => [$this->imam]];

        foreach ($pages as $page => $with) {
            $html = $this->get(route('panel.mosque_pay.'.$page, $with))->assertOk()->getContent();
            $this->assertStringNotContainsString('mosque_pay.', preg_replace('#(href|action|content)="[^"]*"#', '', $html), $page);
        }

        $this->hr(true);
        $html = $this->get(route('panel.mosque_pay.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('mosque_pay.', preg_replace('#(href|action|content)="[^"]*"#', '', $html));
        $this->hr(false);
        // Ten more people, not ten more questions to the database.
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.mosque_pay.sheet', ['month' => '2026-12']))->assertOk();

            return count(DB::getQueryLog());
        };
        $before = $count();
        foreach (range(1, 10) as $n) {
            $this->somebody('Helper '.$n, 'khadem', 1000);
        }
        $this->assertLessThanOrEqual($before + 2, $count());
    }
}
