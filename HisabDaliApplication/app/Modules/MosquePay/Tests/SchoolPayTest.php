<?php

namespace App\Modules\MosquePay\Tests;

use App\Models\AuditLog;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\Home\Tests\Ids;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosquePayRun;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\MosquePay\Support\PayException;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Parties\Models\Party;
use App\Modules\SchoolGifts\Tests\SchoolSetup;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.04 Pay of teachers and staff on the pages of MosquePay. Added by hand (batch 43). */
class SchoolPayTest extends TestCase
{
    use RefreshDatabase;
    use SchoolSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSchool();
    }

    private function teacher(string $name = 'নাসরিন আক্তার', string $post = 'teacher', int $taka = 9000): MosqueStaff
    {
        return Staff::add($this->school, ['name' => $name, 'post' => $post, 'from' => '2025-01-01', 'monthly' => $taka * 100, 'rate_from' => '2025-01-01'], $this->by);
    }

    /** A month through the page. */
    private function month(MosqueStaff $staff, string $month = '2026-11', string $add = ''): \Illuminate\Testing\TestResponse
    {
        $id = (string) $staff->getKey();

        return $this->post(route('panel.school_pay.sheet.store'), ['month' => $month, 'day' => $month.'-30', 'form_key' => (string) Str::uuid(), 'rows' => [$id => ['on' => '1', 'seen' => (int) Wages::reckon($staff->load('rates'), $month)['pay'], 'add' => $add, 'add_words' => $add === '' ? '' : 'ঈদ বোনাস']]]);
    }

    public function test_a_teacher_is_added_paid_for_a_month_and_gets_a_slip(): void
    {
        $page = $this->complete($this->get(route('panel.school_pay.index')))->assertSee('শিক্ষক ও কর্মচারীর বেতন')->assertSee('প্রধান শিক্ষক বা মুহতামিম');
        $page->assertDontSee('খাদেম')->assertDontSee('মুয়াজ্জিন')->assertDontSee('জাতীয় বেতন স্কেল')->assertDontSee('/panel/mosque_pay');
        // A post of a mosque is none of a school.
        $this->post(route('panel.school_pay.person.store'), ['name' => 'নাসরিন আক্তার', 'post' => 'imam', 'from' => '2025-01-01'])->assertSessionHasErrors('post');
        $this->post(route('panel.school_pay.person.store'), ['name' => 'নাসরিন আক্তার', 'mobile' => '০১৭১১০০০৪৬৩', 'post' => 'teacher', 'post_words' => 'সহকারী শিক্ষক, গণিত', 'from' => '2025-01-01', 'monthly' => '৯,০০০', 'rate_from' => '2025-01-01'])->assertSessionHasNoErrors();
        $staff = MosqueStaff::query()->sole();
        $this->assertSame([[], 'সহকারী শিক্ষক, গণিত'], [$staff->party->roleKeys(), $staff->postLabel()]);
        $this->complete($this->get(route('panel.school_pay.person', $staff)))->assertSee('সহকারী শিক্ষক, গণিত');

        $this->complete($this->get(route('panel.school_pay.sheet', ['month' => '2026-11'])))->assertSee('৳৯,০০০.০০');
        $this->month($staff, add: '৫০০')->assertRedirect(route('panel.school_pay.sheet', ['month' => '2026-11']));
        $wage = MosqueWage::query()->sole();
        $this->assertSame(['school_wage', 950000], [$wage->voucher->voucher_type, $wage->total_paisa]);
        $this->assertStringStartsWith('EW', (string) $wage->voucher->number);
        $this->assertSame([9500, -9500], [$this->books('5140', (string) $staff->party_id), $this->books('2020', (string) $staff->party_id)]);

        $id = (string) $staff->getKey();
        $pay = ['pay' => [$id => ['on' => '1', 'amount' => '৯৬০০']], 'account_id' => $this->cash, 'day' => '2026-12-05', 'form_key' => (string) Str::uuid()];
        $this->complete($this->get(route('panel.school_pay.pay')))->assertSee('নাসরিন আক্তার');
        $this->post(route('panel.school_pay.pay.store'), $pay)->assertSessionHasErrors('pay.'.$id);
        $pay['pay'][$id]['amount'] = '৯০০০';
        $this->post(route('panel.school_pay.pay.store'), $pay)->assertSessionHasNoErrors();
        $this->post(route('panel.school_pay.pay.store'), $pay)->assertSessionHasNoErrors();
        $payment = MosquePayment::query()->sole();
        $this->assertSame(['school_wage_pay', -500], [$payment->voucher->voucher_type, $this->books('2020')]);
        $this->complete($this->get(route('panel.school_pay.payments')));
        $this->complete($this->get(route('panel.school_pay.payment', $payment->run_id)));
        $this->complete($this->get(route('panel.school_pay.slip', $payment)))->assertSee('বেতনের ৳৯,০০০.০০ দেওয়া হলো')->assertDontSee('আসসালামু');
        $this->complete($this->get(route('panel.school_pay.sheet.print', ['month' => '2026-11'])));
        $this->complete($this->get(route('panel.school_pay.report')))->assertSee('৳৯,০০০.০০');
        $this->get(route('panel.school_pay.report', ['by' => 'month', 'export' => 'xlsx']))->assertOk();
        $this->complete($this->get(route('panel.vouchers.show', $payment->voucher)))->assertSee(route('panel.school_pay.person', $staff));

        // A month that was paid goes back only after the payment, also from the page of vouchers.
        $this->assertThrows(fn () => Vouchers::reverse($wage->voucher, 'ভুল লেখা হয়েছে', $this->by));
        Vouchers::reverse($payment->voucher, 'ভুল লেখা হয়েছে', $this->by);
        Vouchers::reverse($wage->voucher->refresh(), 'ভুল লেখা হয়েছে', $this->by);
        $this->assertNotNull($wage->refresh()->undone_at);
        $this->month($staff)->assertSessionHasNoErrors();
    }

    public function test_a_fund_may_pay_and_zakat_waits_for_a_yes(): void
    {
        $staff = $this->teacher('রহিম মিয়া', 'cook', 6000);
        $this->month($staff)->assertSessionHasNoErrors();
        $lillah = $this->fund();
        $zakat = $this->fund(Fund::ZAKAT);
        $this->gift(5000, ['fund_id' => (string) $lillah->getKey()]);
        $this->gift(5000, ['kind' => 'zakat', 'fund_id' => (string) $zakat->getKey()]);
        $give = fn (int $taka, Fund $fund, array $more = []) => $this->post(route('panel.school_pay.pay.store'), $more + ['pay' => [(string) $staff->getKey() => ['on' => '1', 'amount' => (string) $taka]], 'account_id' => $this->cash, 'fund_id' => (string) $fund->getKey(), 'day' => '2026-12-28', 'form_key' => (string) Str::uuid()]);
        $give(5500, $lillah)->assertSessionHasErrors('fund_id');
        $give(2000, $lillah)->assertSessionHasNoErrors();
        $give(1000, $zakat)->assertSessionHasErrors(['zakat_yes' => __('mosque_pay.for_school.errors.zakat_yes')]);
        $this->followingRedirects();
        $this->complete($give(1000, $zakat))->assertSee('name="zakat_yes"', false)->assertSee('একজন আলেমের কাছে জেনে নিন');
        $this->followRedirects = false;
        $give(1000, $zakat, ['zakat_yes' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([3000_00, 4000_00], [Funds::money((string) $this->school->getKey(), (string) $lillah->getKey()), Funds::money((string) $this->school->getKey(), (string) $zakat->getKey())]);
        $this->complete($this->get(route('panel.funds.show', $lillah)))->assertSee('বেতনে গেছে')->assertSee('৳২,০০০.০০');
    }

    public function test_while_hr_is_on_pay_is_kept_there(): void
    {
        $staff = $this->teacher();
        $this->month($staff)->assertSessionHasNoErrors();
        $this->modules(['M79' => true]);
        $this->complete($this->get(route('panel.school_pay.index')))->assertSee('এই প্রতিষ্ঠানে "কর্মচারী ও বেতন" অংশ চালু আছে')->assertDontSee('মসজিদ');
        $this->month($staff, '2026-12')->assertSessionHasErrors();
        $this->assertThrows(fn () => $this->teacher('অন্য কেউ'), PayException::class);
        // What was owed before can still be given.
        $this->post(route('panel.school_pay.pay.store'), ['pay' => [(string) $staff->getKey() => ['on' => '1', 'amount' => '9000']], 'account_id' => $this->cash, 'day' => '2026-12-28', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [MosquePayRun::query()->count(), $this->books('2020')]);
    }

    public function test_pay_is_private_and_of_this_house_only(): void
    {
        $staff = $this->teacher();
        $this->month($staff, add: '৭৭১')->assertSessionHasNoErrors();
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('education.school.pay.written', $log);
        $this->assertStringNotContainsString('community.', $log);
        $this->assertStringNotContainsString('9771', $log);
        $this->assertStringNotContainsString('977100', $log);
        $this->assertStringNotContainsString('মসজিদ', $log);
        // The pages of a mosque stay shut, and nobody became a worker.
        $this->get(route('panel.mosque_pay.index'))->assertRedirect();
        $this->assertSame(0, DB::table('party_roles')->where('role_key', 'worker')->count());
        $this->assertNotContains('worker', Party::offeredRoles($this->school));

        // Who sees pay but does not write it.
        $this->asStaff('viewer', with: ['education.school.pay.view']);
        $this->complete($this->get(route('panel.school_pay.person', $staff)))->assertDontSee(route('panel.school_pay.person.rate', $staff));
        $this->get(route('panel.school_pay.pay'))->assertForbidden();
        $this->asStaff('data_entry');
        $this->get(route('panel.school_pay.index'))->assertForbidden();
        $this->signInOwner('school');
        $this->get(route('panel.school_pay.person', $staff))->assertNotFound();
    }

    public function test_every_page_in_english_and_the_posts_go_back(): void
    {
        $staff = $this->teacher('Nasrin', 'accountant');
        $this->month($staff)->assertSessionHasNoErrors();
        $this->head->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');

        foreach ([['index'], ['person', $staff], ['sheet', ['month' => '2026-11']], ['sheet.print', ['month' => '2026-11']], ['pay'], ['payments'], ['report']] as $page) {
            $this->complete($this->get(route('panel.school_pay.'.$page[0], $page[1] ?? [])));
        }

        $this->get(route('panel.school_pay.index'))->assertSee('Pay of teachers and staff')->assertSee('Accountant');
        $migration = require base_path('app/Modules/MosquePay/Database/Migrations/2027_01_17_125000_posts_of_a_school.php');
        $migration->down();
        $this->assertSame(['other', 'হিসাবরক্ষক'], [$staff->refresh()->post, $staff->post_words]);
        $migration->up();
    }
}
