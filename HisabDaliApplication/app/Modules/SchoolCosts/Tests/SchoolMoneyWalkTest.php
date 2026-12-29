<?php

namespace App\Modules\SchoolCosts\Tests;

use App\Models\Voucher;
use App\Modules\EduFees\Tests\FeeSetup;
use App\Modules\EduStudents\Models\EduEnrolment;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosqueDonations\Models\MosqueThing;
use App\Modules\MosquePay\Models\MosqueStaff;
use App\Modules\MosquePay\Models\MosqueWage;
use App\Modules\SchoolGifts\Models\SchoolGift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73.01, M73.04, M73.05 The office types days and months in Bangla digits too, and a refused form gives back what was typed: many students, a class going up, donations, things, costs, a fund, pay. Added by hand (batch 43). */
class SchoolMoneyWalkTest extends TestCase
{
    use FeeSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    private function key(): string
    {
        return (string) Str::uuid();
    }

    /** @param array<string, mixed> $form @param list<string> $typed */
    private function refusedKeeps(string $page, string $to, array $form, array $typed): void
    {
        $url = route('panel.'.$page);
        $this->from($url)->post(route('panel.'.$to), $form)->assertRedirect($url);
        $html = $this->get($url)->assertOk();

        foreach ($typed as $word) {
            $html->assertSee($word);
        }
    }

    public function test_money_of_a_madrasa_in_bangla_digits(): void
    {
        $this->post(route('panel.funds.store'), ['form_key' => $this->key(), 'name' => 'লিল্লাহ বোর্ডিং', 'kind' => 'lillah', 'target' => '১,০০,০০০'])->assertSessionHasNoErrors();
        $fund = Fund::query()->sole();
        $gift = ['form_key' => $this->key(), 'kind' => 'gift', 'who' => 'new', 'name' => 'নমুনা দাতা', 'mobile' => '০১৭১১০০৯৯৪৪', 'village' => 'শ্রীপুর', 'amount' => '৫,০০০', 'account_id' => $this->till(), 'fund_id' => (string) $fund->id, 'day' => '২০২৭-০১-১০', 'words' => 'চালের জন্য'];
        $this->refusedKeeps('school_gifts.create', 'school_gifts.store', ['amount' => 'পাঁচ'] + $gift, ['নমুনা দাতা', 'শ্রীপুর', 'চালের জন্য', $gift['form_key']]);
        $this->post(route('panel.school_gifts.store'), $gift)->assertSessionHasNoErrors();
        $this->post(route('panel.school_gifts.store'), $gift)->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-10', 5000_00], [SchoolGift::query()->sole()->voucher->voucher_date->toDateString(), Funds::money((string) $this->school->id, (string) $fund->id)]);
        $this->post(route('panel.school_gifts.things.store'), ['form_key' => $this->key(), 'who' => 'nameless', 'what' => 'চাল', 'how_much' => '২ বস্তা', 'got_on' => '২০২৭-০১-১১'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-11', MosqueThing::query()->sole()->got_on->toDateString());

        $cost = ['form_key' => $this->key(), 'kind' => 'food', 'amount' => '৫,০০১', 'day' => '২০২৭-০১-১১', 'pay' => 'now', 'account_id' => $this->till(), 'fund_id' => (string) $fund->id, 'words' => '২ বস্তা চাল'];
        $this->refusedKeeps('school_costs.create', 'school_costs.store', $cost, ['৫,০০১', '২ বস্তা চাল', $cost['form_key']]);
        $this->post(route('panel.school_costs.store'), ['amount' => '১,২০০.৫০'] + $cost)->assertSessionHasNoErrors();
        $this->post(route('panel.school_costs.store'), ['amount' => '১,২০০.৫০'] + $cost)->assertSessionHasNoErrors();
        $this->assertSame([1200_50, '2027-01-11'], [Voucher::query()->where('voucher_type', 'expense')->sole()->total_paisa, Voucher::query()->where('voucher_type', 'expense')->sole()->voucher_date->toDateString()]);
        $this->post(route('panel.funds.closed', $fund), ['closed' => '0', 'why' => 'কমিটির মত'])->assertSessionHasNoErrors();
        $this->post(route('panel.funds.move.store'), ['form_key' => $this->key(), 'from_fund' => (string) $fund->id, 'to_fund' => '', 'amount' => '৭৯৯.৫০', 'day' => '২০২৭-০১-১২', 'why' => 'ধার শোধ'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(3000_00, Funds::money((string) $this->school->id, (string) $fund->id));

        // A teacher, a month of pay, part of it given out of the fund.
        $this->post(route('panel.school_pay.person.store'), ['name' => 'নমুনা শিক্ষক', 'post' => 'teacher', 'from' => '২০২৬-১২-০১', 'monthly' => '৮,০০০', 'rate_from' => '২০২৬-১২-০১', 'pay_day' => '৫'])->assertSessionHasNoErrors();
        $id = (string) MosqueStaff::query()->sole()->id;
        $sheet = $this->get(route('panel.school_pay.sheet', ['month' => '2026-12']))->assertOk();
        preg_match('/name="rows\['.$id.'\]\[seen\]" value="(\d+)"/', (string) $sheet->getContent(), $seen);
        $this->post(route('panel.school_pay.sheet.store'), ['month' => '২০২৬-১২', 'day' => '২০২৬-১২-৩১', 'form_key' => $this->key(), 'rows' => [$id => ['on' => '1', 'seen' => $seen[1] ?? '800000', 'less' => '৫০০', 'less_words' => 'আগাম']]])->assertSessionHasNoErrors();
        $this->assertSame(7500_00, MosqueWage::query()->sole()->total_paisa);
        $this->post(route('panel.school_pay.pay.store'), ['pay' => [$id => ['on' => '1', 'amount' => '৩,০০০']], 'account_id' => $this->till(), 'fund_id' => (string) $fund->id, 'day' => '২০২৭-০১-০৫', 'form_key' => $this->key()])->assertSessionHasNoErrors();
        $this->assertSame(0, Funds::money((string) $this->school->id, (string) $fund->id));
    }

    public function test_many_students_and_a_class_going_up_in_bangla_digits(): void
    {
        [$five, $six] = [$this->group('পঞ্চম'), $this->group('ষষ্ঠ')];
        $form = ['form_key' => $this->key(), 'group' => (string) $five->id, 'year' => '২০২৬', 'on' => '২০২৬-০১-০৫', 'relation' => 'father', 'papers' => '1', 'people' => "নমুনা রাফি, ১, করিম, ০১৭১১০০৯৯০১\nনমুনা মিতু, ২, জাহিদ, ০১৭১১০০৯৯০২"];
        // Without the tick for the signed papers nothing is written and the list is still there.
        $url = route('panel.school_students.many');
        $this->from($url)->post($url, ['papers' => ''] + $form)->assertSessionHasErrors('papers');
        $this->get($url)->assertOk()->assertSee('নমুনা মিতু, ২, জাহিদ');
        $this->post($url, $form)->assertOk()->assertSee('name="save"', false);
        $this->post($url, $form + ['save' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $this->post($url, $form + ['save' => '1']);
        $this->assertSame([2, '2026-01-05'], [EduStudent::query()->count(), EduStudent::query()->first()->admitted_on->toDateString()]);
        $up = ['from' => (string) $five->id, 'year' => '2026', 'to' => (string) $six->id, 'new_year' => '২০২৭', 'day' => '২০২৭-০১-০১'];
        $this->post(route('panel.school_students.up.save'), $up)->assertOk()->assertSee('name="save"', false);
        $this->post(route('panel.school_students.up.save'), $up + ['save' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, EduEnrolment::query()->where('group_id', $six->id)->where('from_on', '2027-01-01')->count());
    }

    public function test_days_and_months_of_fees_in_bangla_digits(): void
    {
        $five = $this->group('পঞ্চম');
        $this->post(route('panel.school_fee_heads.store'), ['name' => 'বেতন', 'kind' => 'monthly', 'for_all' => '1', 'month' => '২০২৭-০১', 'all' => '৫০০'])->assertSessionHasNoErrors();
        $trip = $this->fee('সফর', 'other', 20000);
        $a = $this->admit($five, roll: 1);
        $this->post(route('panel.school_fees.month.open'), ['month' => '২০২৭-০১'])->assertSessionHasNoErrors();
        $this->post(route('panel.school_fees.ask.store'), ['form_key' => $this->key(), 'head_id' => (string) $trip->id, 'title' => '', 'due_on' => '২০২৭-০১-২০', 'sum' => '', 'groups' => [(string) $five->id]])->assertSessionHasNoErrors();
        $monthly = \App\Modules\EduFees\Models\EduFeeHead::query()->where('kind', 'monthly')->sole();
        $this->post(route('panel.school_fees.term.store', $a), ['head_id' => (string) $monthly->id, 'kind' => 'discount', 'percent' => '', 'taka' => '৫০', 'from' => '২০২৭-০১', 'until' => '২০২৭-০৬', 'why' => 'merit'])->assertSessionHasNoErrors();
        $this->assertSame(45000 + 20000, $this->stateOf($a)['owed']);
        $this->post(route('panel.school_students.leave.save', $a), ['day' => '২০২৭-০১-১২', 'why' => 'moved'])->assertSessionHasNoErrors();
        $this->assertSame('2027-01-12', $a->refresh()->left_on->toDateString());
    }
}
