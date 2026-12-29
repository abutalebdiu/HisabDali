<?php

namespace App\Modules\EduFees\Tests;

use App\Models\Voucher;
use App\Modules\EduFees\Database\Seeders\EduFeesDemo;
use App\Modules\EduFees\Models\EduCharge;
use App\Modules\EduFees\Models\EduFeeHead;
use App\Modules\EduFees\Models\EduFeeTerm;
use App\Modules\EduFees\Models\EduReceipt;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduFees\Support\Receipts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.02, M74.02 The pages of the fees in both houses: from the first fee to the receipt in Bangla digits, who may do what, another business and the other house, no sum and no name where it may not be, English, the demo. Added by hand (batch 43). */
class FeePagesTest extends TestCase
{
    use FeeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    public function test_from_the_first_fee_to_the_receipt_and_back(): void
    {
        $five = $this->group('পঞ্চম', 'ক');
        $guardian = $this->guardian('নমুনা জামাল', '+8801711009900');
        [$a, $b] = [$this->admit($five, 'নমুনা রাফি', 12, $guardian), $this->admit($five, 'নমুনা রিমি', 14, $guardian)];
        $this->get(route('panel.school_fees.index'))->assertOk()->assertSee('কোন ফি কত, এখনো লেখা হয়নি।');
        $this->get(route('panel.school_fee_heads.index'))->assertOk()->assertSee('এখনো কোনো ফি লেখা হয়নি।');
        $this->get(route('panel.school_fee_heads.create'))->assertOk()->assertSee('পঞ্চম (ক)');
        $this->post(route('panel.school_fee_heads.store'), ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => '1', 'month' => '2027-01', 'all' => '৫০০', 'sums' => [(string) $five->getKey() => '৬৫০.৫০']])->assertSessionHasNoErrors()->assertRedirect(route('panel.school_fee_heads.index'));
        $head = EduFeeHead::query()->sole();
        $this->get(route('panel.school_fee_heads.index'))->assertOk()->assertSee('৳৫০০')->assertSee('৳৬৫০.৫০');
        $this->get(route('panel.school_fee_heads.edit', $head))->assertOk()->assertSee('value="৬৫০.৫০"', false)->assertSee('value="৫০০"', false);
        $this->put(route('panel.school_fee_heads.update', $head), ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => '1', 'state' => 'active', 'month' => '2027-01', 'all' => '৫০০', 'sums' => [(string) $five->getKey() => '৬০০']])->assertSessionHasNoErrors();
        $this->assertSame(2, $head->rates()->count());
        $this->get(route('panel.school_fees.index'))->assertOk()->assertSee('জানুয়ারী ২০২৭ মাসের ফি এখনো বসানো হয়নি।');
        $this->get(route('panel.school_fees.month'))->assertOk()->assertSee('৳১,২০০')->assertSee('জানুয়ারী ২০২৭ মাসের ফি বসান');
        $this->assertSame(0, EduCharge::query()->count(), 'a look writes nothing');
        $this->post(route('panel.school_fees.month.open'), ['month' => '2027-01'])->assertSessionHasNoErrors();
        $this->get(route('panel.school_fees.month'))->assertOk()->assertSee('সবার ফি বসানো আছে');
        // Found by roll, name, mobile; never with a name in an address.
        foreach (['১২', 'রাফি', '01711009900', 'জামাল'] as $words) {
            $this->post(route('panel.school_fees.find'), ['q' => $words])->assertOk()->assertSee('নমুনা রাফি')->assertSee(route('panel.school_fees.take', $guardian), false);
        }
        $this->post(route('panel.school_fees.find'), ['q' => 'কেউ না'])->assertOk()->assertSee(__('ui.no_match'));
        $this->get(route('panel.school_fees.index', ['group' => $five->getKey()]))->assertOk()->assertSee('নমুনা রিমি');
        $this->get(route('panel.school_fees.take', $guardian))->assertOk()->assertSee('বাকি ৳১,২০০')->assertSee('value="১২০০"', false)->assertDontSee('1711009900');
        $form = ['form_key' => (string) Str::uuid(), 'total' => '৭০০', 'account_id' => $this->till(), 'day' => '2027-01-12', 'ahead' => '0'];
        $this->post(route('panel.school_fees.take.store', $guardian), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.take.store', $guardian), $form)->assertSessionHasNoErrors();
        $receipt = EduReceipt::query()->sole();
        $show = $this->get(route('panel.school_fees.receipt', $receipt))->assertOk()->assertSee('৳৭০০')->assertSee('এখন বাকি ৳৫০০')->assertDontSee('1711009900');
        preg_match('/<textarea[^>]*>(.*?)<\/textarea>/s', $show->getContent(), $m);
        $this->assertStringContainsString('ক্লাস পঞ্চম (ক), রোল ১২: মাসিক বেতন, জানুয়ারী ২০২৭ ৳৬০০', $m[1]);
        $this->assertStringNotContainsString('রাফি', $m[1]);
        $paper = $this->get(route('panel.school_fees.receipt.print', $receipt))->assertOk()->assertSee('নমুনা রাফি')->assertSee('অভিভাবকের কপি')->assertSee('অফিসের কপি')->assertDontSee('1711009900');
        $this->assertSame(2, substr_count($paper->getContent(), 'নমুনা রিমি'));
        $this->get(route('panel.school_fees.receipt.print', [$receipt, 'paper' => 'thermal80']))->assertOk();
        $this->get(route('panel.school_fees.receipts', ['day' => '2027-01-12']))->assertOk()->assertSee('৳৭০০')->assertSee($this->schoolOwner->name);
        $this->get(route('panel.vouchers.show', $receipt->voucher_id))->assertOk()->assertSee(route('panel.school_fees.receipt', $receipt), false)->assertDontSee('রাফি');
        // One box by hand, two months ahead for one child.
        $page = $this->get(route('panel.school_fees.take', [$guardian, 'ahead' => 2]))->assertOk()->assertSee('মার্চ ২০২৭');
        preg_match_all('/name="sums\[(new:'.$a->getKey().':[^\]]+:2027-02)\]"/', $page->getContent(), $keys);
        $this->post(route('panel.school_fees.take.store', $guardian), ['form_key' => (string) Str::uuid(), 'sums' => [$keys[1][0] => '৬০০'], 'account_id' => $this->till(), 'day' => '2027-01-12', 'ahead' => '2'])->assertSessionHasNoErrors();
        $this->assertSame([60000, 0], [$this->stateOf($a)['ahead'], $this->stateOf($a)['owed']]);
        $this->get(route('panel.school_fees.ahead'))->assertOk()->assertSee('ফেব্রুয়ারি ২০২৭ পর্যন্ত');
        $this->followingRedirects()->from(route('panel.school_fees.take', $guardian))->post(route('panel.school_fees.take.store', $guardian), ['total' => '৯০০০', 'form_key' => (string) Str::uuid()] + $form)->assertOk()->assertSee('এখানে মোট বাকি ৳৫০০');
        $this->followRedirects = false;
        $this->post(route('panel.school_fees.receipt.undo', $receipt), ['reason' => 'nonsense'])->assertSessionHasErrors('reason');
        $this->post(route('panel.school_fees.receipt.undo', $receipt), ['reason' => 'wrong_sum'])->assertSessionHasNoErrors();
        $this->get(route('panel.school_fees.receipt', $receipt))->assertOk()->assertSee('এই রসিদ বাতিল');
        $this->get(route('panel.school_fees.receipt.print', $receipt))->assertOk()->assertSee('class="stamp"', false);
        $this->assertSame(120000, $this->stateOf($a)['owed'] + $this->stateOf($b)['owed']);
        $this->get(route('panel.school_fees.dues'))->assertOk()->assertSee('মোট বাকি ৳১,২০০')->assertSee('নমুনা রিমি');
        $this->get(route('panel.school_fees.dues.print'))->assertOk()->assertSee('নমুনা রিমি')->assertDontSee('1711009900');
        $this->get(route('panel.school_fees.dues.print', ['export' => 'xlsx']))->assertOk()->assertDownload('fee-dues.xlsx');
    }

    public function test_the_page_of_a_student_and_a_single_fee(): void
    {
        $five = $this->group();
        $student = $this->admit($five, 'নমুনা রাফি', 12);
        [$pay, $food, $exam] = [$this->fee(), $this->fee('আবাসিক খাবার', 'monthly', 200000, forAll: false), $this->fee('পরীক্ষা', 'exam', 30000)];
        $this->open();
        $url = route('panel.school_fees.student', $student);
        $this->get($url)->assertOk()->assertSee('নমুনা রাফি')->assertSee('আবাসিক খাবার');
        $this->post(route('panel.school_fees.term.store', $student), ['kind' => 'discount', 'head_id' => $pay->getKey(), 'percent' => '১০', 'from' => '2027-01', 'why' => 'merit'])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->post(route('panel.school_fees.term.store', $student), ['kind' => 'discount', 'head_id' => $pay->getKey(), 'percent' => '১০', 'from' => '2027-01'])->assertSessionHasErrors('why');
        $this->post(route('panel.school_fees.term.store', $student), ['kind' => 'takes', 'head_id' => $food->getKey(), 'from' => '2027-01'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('১০% ছাড় (মেধা)')->assertSee('বাকি ৳২,৪৫০');
        $row = collect($this->stateOf($student)['rows'])->firstWhere('head_id', (string) $pay->getKey())['id'];
        $this->post(route('panel.school_fees.let_off', $row), ['sum' => '৫০', 'why' => 'small'])->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.let_off.back', $row))->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.change', $row), ['sum' => '৩০০', 'why' => 'part_month'])->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.opening', $student), ['opening' => '১০০০'])->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('আগের বাকি')->assertSee('মাসের মাঝে এসেছে বা গেছে')->assertSee('বাকি ৳৩,৩০০');
        $this->post(route('panel.school_fees.term.end', [$student, EduFeeTerm::query()->where('kind', 'takes')->sole()]), ['month' => '2027-01'])->assertSessionHasNoErrors();
        $this->assertSame(130000, $this->stateOf($student)['owed']);
        $this->get(route('panel.school_fees.ask'))->assertOk();
        $form = ['head_id' => $exam->getKey(), 'title' => 'বার্ষিক পরীক্ষা', 'groups' => [$five->getKey()], 'due_on' => '2027-01-25', 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.school_fees.ask.store'), ['groups' => null] + $form)->assertSessionHasErrors('groups');
        $this->post(route('panel.school_fees.ask.store'), $form)->assertSessionHasNoErrors();
        $this->get(route('panel.school_fees.ask'))->assertOk()->assertSee('বার্ষিক পরীক্ষা');
        $this->post(route('panel.school_fees.ask.back'), ['key' => $form['form_key']])->assertSessionHasNoErrors();
        $this->assertSame(130000, $this->stateOf($student)['owed']);
        $this->post(route('panel.school_fees.ask.store'), ['groups' => null, 'student' => $student->getKey(), 'sum' => '৮০', 'form_key' => (string) Str::uuid()] + $form)->assertSessionHasNoErrors()->assertRedirect($url);
        $this->assertSame(138000, $this->stateOf($student)['owed']);
        $this->put(route('panel.school_fees.settings.update'), ['due_day' => '৭'])->assertSessionHasNoErrors();
        $this->assertSame(['due_day' => 7, 'auto' => false], FeeSettings::of($this->school->refresh(), 'school'));
        $this->get(route('panel.school_students.show', $student))->assertOk()->assertSee('বাকি ৳১,৩৮০');
        $this->assertStringNotContainsString('রাফি', (string) json_encode(DB::table('audit_logs')->get(), JSON_UNESCAPED_UNICODE));
    }

    public function test_who_may_do_what_and_whose_it_is(): void
    {
        $student = $this->admit($this->group(), 'নমুনা রাফি', 12);
        $this->fee();
        $this->open();
        $guardian = $this->guardianOf($student);
        $receipt = Receipts::take($this->school, 'school', $guardian, Receipts::spread($this->school, 'school', $guardian, 12300), $this->paper(), $this->eduUserId());
        $row = $this->stateOf($student)['rows'][0]['id'];
        // The office takes money and sees dues; fees, discounts and taking back stay with the manager.
        $this->asEduStaff('data_entry');
        $this->get(route('panel.school_fees.take', $guardian))->assertOk();
        $this->get(route('panel.school_fees.student', $student))->assertOk()->assertDontSee('মাফ বা টাকা বদল');
        foreach ([route('panel.school_fee_heads.index'), route('panel.school_fees.month'), route('panel.school_fees.settings')] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('panel.school_fees.let_off', $row), ['why' => 'other'])->assertForbidden();
        $this->post(route('panel.school_fees.receipt.undo', $receipt), ['reason' => 'other'])->assertForbidden();
        // Without the key for students there is no name, nor can one be looked for.
        $this->openHouse('school');
        $this->asEduStaff('data_entry', only: ['education.school.fee.view', 'education.school.fee.take']);
        $this->get(route('panel.school_fees.dues'))->assertOk()->assertSee('রোল ১২')->assertDontSee('নমুনা রাফি')->assertDontSee($guardian->name);
        $this->get(route('panel.school_fees.receipt', $receipt))->assertOk()->assertDontSee('নমুনা রাফি')->assertDontSee($guardian->name);
        $this->post(route('panel.school_fees.find'), ['q' => 'রাফি'])->assertOk()->assertDontSee('রোল ১২');
        // Without the key for fees nothing at all, also not on the page of the student.
        $this->openHouse('school');
        $this->asEduStaff('data_entry', only: ['education.school.student.view']);
        $this->get(route('panel.school_fees.index'))->assertForbidden();
        $this->get(route('panel.school_students.show', $student))->assertOk()->assertDontSee('৳৩৭৭')->assertDontSee('fee-');
        // The other house, and another business.
        $this->openHouse('coaching');
        $this->get(route('panel.coaching_fees.receipt', $receipt))->assertNotFound();
        $this->get(route('panel.coaching_fees.student', $student))->assertNotFound();
        $this->get(route('panel.coaching_fees.take', $guardian))->assertNotFound();
        $this->post(route('panel.coaching_fees.change', $row), ['sum' => '1', 'why' => 'other'])->assertNotFound();
        $this->post(route('panel.coaching_fees.receipt.undo', $receipt), ['reason' => 'other'])->assertNotFound();
        $this->assertSame(Voucher::POSTED, DB::table('vouchers')->where('id', $receipt->voucher_id)->value('status'));
        $this->assertContains($this->get(route('panel.school_fees.index'))->status(), [302, 403, 404], 'a coaching centre has no pages of a school');
    }

    public function test_every_page_in_english_for_both_houses_with_the_demo(): void
    {
        foreach (['school', 'coaching'] as $house) {
            $this->openHouse($house);
            $groups = [$this->group('Five'), $this->group('Six')];
            $students = [];

            for ($i = 1; $i <= 6; $i++) {
                $students[] = $this->admit($groups[$i % 2], 'Sample '.$i, $i);
            }

            EduFeesDemo::fill($this->eduBusiness(), $house, $this->eduUserId());
            $n = EduReceipt::query()->withoutGlobalScope('business')->where('house', $house)->count();
            EduFeesDemo::fill($this->eduBusiness(), $house, $this->eduUserId());
            $this->assertSame([$n, true], [EduReceipt::query()->withoutGlobalScope('business')->where('house', $house)->count(), $n >= 3]);
            $this->assertSame((int) EduReceipt::query()->withoutGlobalScope('business')->where('house', $house)->sum('amount_paisa'), $this->ledger('4995') + $this->ledger('4977') + $this->ledger('4996') + $this->ledger('4997'));
            $receipt = Receipts::query($this->eduBusiness(), $house)->first();
            $p = "panel.{$house}_";
            $urls = [route($p.'fees.index', ['group' => $groups[0]->getKey()]), route($p.'fees.dues'), route($p.'fees.dues.print'), route($p.'fees.ahead'), route($p.'fees.receipts', ['day' => '2027-01-12']), route($p.'fees.receipt', $receipt), route($p.'fees.receipt.print', $receipt), route($p.'fees.student', $students[0]), route($p.'fees.student', $students[2]),
                route($p.'fees.take', [$students[0]->party_id, 'ahead' => 3]), route($p.'fees.month'), route($p.'fees.month', ['month' => '2027-02']), route($p.'fees.ask'), route($p.'fees.ask', ['student' => $students[0]->getKey()]), route($p.'fees.settings'), route($p.'fee_heads.index'), route($p.'fee_heads.create'), route($p.'fee_heads.edit', EduFeeHead::query()->first())];

            foreach ($urls as $url) {
                $html = $this->withSession(['locale' => 'en'])->get($url)->assertOk()->getContent();
                $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/])(edu_fees|edu_fee_heads|edu_students|ui|reports)\.[a-z_]+(\.[a-z_0-9]+)*(?![\w(\/])/', strip_tags($html), $url);
                $this->assertStringNotContainsString('01711', $html);
            }

            $this->withSession(['locale' => 'bn']);
        }
    }
}
