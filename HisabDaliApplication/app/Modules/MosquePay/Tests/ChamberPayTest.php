<?php

namespace App\Modules\MosquePay\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\ChamberFees\Tests\ChamberSetup;
use App\Modules\EduStudents\Tests\PageWalk;
use App\Modules\Home\Tests\Ids;
use App\Modules\MosquePay\Models\MosquePayment;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\MosquePay\Support\PayHouses;
use App\Modules\MosquePay\Support\Staff;
use App\Modules\MosquePay\Support\Wages;
use App\Modules\Parties\Models\Party;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M76.03 Pay of the assistants of a chamber on the pages of MosquePay. Added by hand (batch 44). */
class ChamberPayTest extends TestCase
{
    use ChamberSetup;
    use PageWalk;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpChamber();
    }

    private function assistant(string $name = 'নমুনা সহকারী', string $post = 'chamber_assistant', int $taka = 8000): MosqueStaff
    {
        return Staff::add($this->chamber, ['name' => $name, 'post' => $post, 'from' => '2025-01-01', 'monthly' => $taka * 100, 'rate_from' => '2025-01-01'], $this->by());
    }

    private function month(MosqueStaff $staff, string $month = '2026-12'): TestResponse
    {
        return $this->post(route('panel.chamber_pay.sheet.store'), ['month' => $month, 'day' => $month === '2026-12' ? '2026-12-31' : '2027-01-12', 'form_key' => (string) Str::uuid(), 'rows' => [(string) $staff->getKey() => ['on' => '1', 'seen' => (int) Wages::reckon($staff->load('rates'), $month)['pay']]]]);
    }

    /** @param array<string, mixed> $more */
    private function give(MosqueStaff $staff, string $taka, array $more = []): TestResponse
    {
        return $this->post(route('panel.chamber_pay.pay.store'), $more + ['pay' => [(string) $staff->getKey() => ['on' => '1', 'amount' => $taka]], 'account_id' => $this->till(), 'day' => '2027-01-05', 'form_key' => (string) Str::uuid()]);
    }

    public function test_an_assistant_is_added_paid_and_gets_a_slip(): void
    {
        $page = $this->whole($this->get(route('panel.chamber_pay.index')))->assertSee('সহকারীর বেতন')->assertSee('রিসেপশনিস্ট');
        $page->assertDontSee('মুয়াজ্জিন')->assertDontSee('মুহতামিম')->assertDontSee('মসজিদ')->assertDontSee('/panel/mosque_pay')->assertDontSee('/panel/school_pay');
        $form = ['name' => 'নমুনা সহকারী', 'mobile' => '০১৭১১০০০৪৭১', 'post' => 'chamber_assistant', 'from' => '2025-01-01', 'monthly' => '৮,০০০', 'rate_from' => '2025-01-01'];
        $this->post(route('panel.chamber_pay.person.store'), ['post' => 'teacher'] + $form)->assertSessionHasErrors('post');
        $this->post(route('panel.chamber_pay.person.store'), $form)->assertSessionHasNoErrors();
        $staff = MosqueStaff::query()->sole();
        $this->assertSame([[], 'চেম্বার সহকারী'], [$staff->party->roleKeys(), $staff->postLabel()]);

        $this->month($staff)->assertSessionHasNoErrors();
        $wage = MosqueWage::query()->sole();
        $this->assertSame(['chamber_wage', 800000], [$wage->voucher->voucher_type, $wage->total_paisa]);
        $this->assertStringStartsWith('HW', (string) $wage->voucher->number);
        $this->assertSame([-8000.0, 8000.0], [$this->ledger('5140'), $this->ledger('2020')]);

        // No fund and no zakat on the page of a chamber, and none taken from a form made by hand.
        $this->whole($this->get(route('panel.chamber_pay.pay')))->assertSee('নমুনা সহকারী')->assertDontSee('যাকাতের')->assertDontSee('zakat_yes', false)->assertDontSee('fund_id', false);
        $this->give($staff, '৮৫০০')->assertSessionHasErrors('pay.'.$staff->getKey());
        $this->give($staff, '৫০০০', ['fund_id' => (string) Str::uuid(), 'zakat_yes' => '1'])->assertSessionHasNoErrors();
        $payment = MosquePayment::query()->sole();
        $this->assertSame(['chamber_wage_pay', null, 3000.0], [$payment->voucher->voucher_type, $payment->voucher->fund_id, $this->ledger('2020')]);
        $this->assertStringStartsWith('CM', (string) $payment->voucher->number);
        $this->whole($this->get(route('panel.chamber_pay.slip', $payment)))->assertSee('বেতনের ৳৫,০০০.০০ দেওয়া হলো')->assertDontSee('আসসালামু');
        $this->whole($this->get(route('panel.vouchers.show', $payment->voucher)))->assertSee(route('panel.chamber_pay.person', $staff));
        $this->whole($this->get(route('panel.chamber_pay.report', ['by' => 'month'])))->assertSee('চেম্বারের সহকারীর বেতন');
        $this->get(route('panel.chamber_pay.report', ['export' => 'xlsx']))->assertOk();

        $this->assertThrows(fn () => Vouchers::reverse($wage->voucher, 'ভুল লেখা হয়েছে', $this->by()));
        Vouchers::reverse($payment->voucher, 'ভুল লেখা হয়েছে', $this->by());
        Vouchers::reverse($wage->voucher->refresh(), 'ভুল লেখা হয়েছে', $this->by());
        $this->assertNotNull($wage->refresh()->undone_at);
        $this->assertSame(0.0, $this->ledger('5140'));
    }

    public function test_while_hr_is_on_pay_is_kept_there(): void
    {
        $staff = $this->assistant();
        $this->month($staff)->assertSessionHasNoErrors();
        BusinessModule::query()->updateOrCreate(['business_id' => $this->chamber->getKey(), 'module' => 'M79'], ['enabled' => true]);
        ModuleSwitch::flush();
        $this->freshAccess();
        $this->whole($this->get(route('panel.chamber_pay.index')))->assertSee('এই চেম্বারে "কর্মচারী ও বেতন" অংশ চালু আছে')->assertDontSee('মসজিদ');
        $this->month($staff, '2027-01')->assertSessionHasErrors();
        $this->give($staff, '8000')->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->ledger('2020'));
    }

    public function test_pay_is_private_and_of_this_house_only(): void
    {
        $staff = $this->assistant(taka: 8771);
        $this->month($staff)->assertSessionHasNoErrors();
        $log = Ids::without(AuditLog::query()->withoutGlobalScopes()->get()->toJson(JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('health.chamber.pay.written', $log);

        foreach (['877100', '8771', 'community.', 'education.', 'মসজিদ'] as $never) {
            $this->assertStringNotContainsString($never, $log);
        }

        $this->assertSame(0, DB::table('party_roles')->where('role_key', 'worker')->count());
        $this->assertNotContains('worker', Party::offeredRoles($this->chamber));
        $this->get(route('panel.mosque_pay.index'))->assertRedirect();
        $this->get(route('panel.school_pay.index'))->assertRedirect();
        $this->asChamberStaff('viewer', with: ['health.chamber.pay.view']);
        $this->whole($this->get(route('panel.chamber_pay.person', $staff)))->assertDontSee(route('panel.chamber_pay.person.rate', $staff));
        $this->get(route('panel.chamber_pay.pay'))->assertForbidden();
        $this->asChamberStaff();
        $this->get(route('panel.chamber_pay.index'))->assertForbidden();
        $this->signInOwner('doctor');
        $this->get(route('panel.chamber_pay.person', $staff))->assertNotFound();
    }

    public function test_every_page_in_both_languages_and_the_posts_go_back(): void
    {
        $staff = $this->assistant('Sample Shafiq', 'receptionist');
        $this->month($staff)->assertSessionHasNoErrors();
        $this->give($staff, '3000')->assertSessionHasNoErrors();

        foreach (['bn', 'en'] as $locale) {
            $this->doctor->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $found = $this->walkPages(array_map(fn (string $r) => route('panel.chamber_pay.'.$r), ['index', 'sheet', 'pay', 'payments', 'report']) + [9 => route('panel.chamber_pay.person', $staff)], '#^/panel/chamber_pay#', $locale, ['পরীক্ষার দোকান', 'Sample Shafiq', $this->doctor->name], 60);
            $this->assertSame([], $found['faults']);
            $this->assertGreaterThan(5, $found['pages']);
        }

        // Words of a house stand in both languages.
        $this->assertSame(array_keys(Arr::dot((array) __('mosque_pay.for_chamber', [], 'bn'))), array_keys(Arr::dot((array) __('mosque_pay.for_chamber', [], 'en'))));
        $this->assertSame(['রিসেপশনিস্ট', 'শিক্ষক', 'ইমাম', 'অন্য'], array_map(fn (string $p) => PayHouses::post($p, 'bn'), ['receptionist', 'teacher', 'imam', 'other']));
        $migration = require base_path('app/Modules/MosquePay/Database/Migrations/2027_01_18_100200_posts_of_a_chamber.php');
        $migration->down();
        $this->assertSame(['other', 'রিসেপশনিস্ট'], [$staff->refresh()->post, $staff->post_words]);
        $migration->up();
    }
}
