<?php

namespace App\Modules\EduStudents\Tests;

use App\Models\Account;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\Heads;
use App\Modules\EduFees\Support\Receipts;
use App\Modules\EduMessages\Models\EduMessage;
use App\Modules\EduMessages\Support\GuardianSms;
use App\Modules\EduMessages\Support\MessageSettings;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Consents;
use App\Modules\EduStudents\Support\Students;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\SmsWallet;
use App\Support\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M73, M74 What was typed, who a mobile belongs to, the paper of a receipt, and consents. Everything is invented. Privacy review of batch 43. */
class EduNamesPrivacyReviewTest extends TestCase
{
    use EduSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpEdu();
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(array $more = []): array
    {
        return $more + ['name' => 'গোপনশিশু', 'on' => '2027-01-12', 'relation' => 'father', 'guardian_name' => 'নমুনা বাবা', 'consent_how' => 'paper', 'form_key' => (string) Str::uuid()];
    }

    private function kept(): string
    {
        return (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
    }

    /** The sessions are a plain table. */
    public function test_a_refused_form_leaves_no_readable_name_in_the_session_and_still_comes_back_filled_in(): void
    {
        $five = $this->group('পঞ্চম', 'ক');
        $create = route('panel.school_students.create');
        // Refused by the request, and by the service.
        foreach ([['consent_how' => null], ['guardian_mobile' => '01711000461', 'guardian_name' => 'অন্য নাম']] as $wrong) {
            $wrong === ['consent_how' => null] || $this->guardian('নমুনা করিম', '+8801711000461');
            $this->from($create)->post(route('panel.school_students.store'), $this->form($wrong + ['group' => (string) $five->id]))->assertRedirect($create)->assertSessionHasErrors();
            $this->assertStringNotContainsString('গোপনশিশু', $this->kept());
            $this->get($create)->assertOk()->assertSee('value="গোপনশিশু"', false);
            // Once.
            $this->get($create)->assertOk()->assertDontSee('গোপনশিশু');
        }

        $child = $this->admit($five, 'নমুনা রাফি');
        $edit = route('panel.school_students.edit', $child);
        $this->from($edit)->put(route('panel.school_students.update', $child), ['name' => 'গোপনশিশু', 'relation' => 'nobody', 'on' => '2027-01-01'])->assertSessionHasErrors('relation');
        $this->assertStringNotContainsString('গোপনশিশু', $this->kept());
        $many = route('panel.school_students.many');
        $this->from($many)->post(route('panel.school_students.many.store'), ['people' => 'গোপনশিশু, ৭, নমুনা মা', 'group' => (string) $five->id, 'on' => '2027-01-12', 'relation' => 'mother', 'form_key' => (string) Str::uuid()])->assertSessionHasErrors('papers');
        $this->assertStringNotContainsString('গোপনশিশু', $this->kept());
        $this->get($many)->assertOk()->assertSee('গোপনশিশু, ৭, নমুনা মা');
        $this->post(route('panel.school_students.search'), ['q' => str_repeat('গোপনশিশু', 20)])->assertSessionHasErrors('q');
        $this->assertStringNotContainsString('গোপনশিশু', $this->kept());
        $this->assertSame(1, EduStudent::query()->count());
    }

    /** Who does not find people in the list of parties is not told whose number it is. */
    public function test_a_mobile_does_not_tell_whose_it_is(): void
    {
        $five = $this->group('পঞ্চম');
        $donor = new Party(['name' => 'দাতাহাফিজ', 'mobile' => '+8801711888432']);
        $donor->forceFill(['business_id' => $this->school->getKey()])->save();
        $donor->roles()->create(['role_key' => 'donor']);
        $form = $this->form(['group' => (string) $five->id, 'guardian_mobile' => '01711888432']);
        $lines = ['people' => 'নমুনা মিতু, ৫, নমুনা মা, 01711888432', 'group' => (string) $five->id, 'on' => '2027-01-12', 'relation' => 'mother', 'papers' => '1', 'form_key' => (string) Str::uuid()];
        // The owner is told.
        $this->post(route('panel.school_students.store'), $form)->assertSessionHasErrors('same');
        $this->assertStringContainsString('দাতাহাফিজ', session('errors')->first('same'));

        foreach ([['education.school.gift.view'], ['core.party.party.view']] as $without) {
            $this->asEduStaff('manager', only: array_values(array_diff(Permissions::assignable(), $without)));
            $this->post(route('panel.school_students.store'), $form)->assertSessionHasErrors('same')->assertSessionHas('ask', 'same');
            $this->assertStringNotContainsString('দাতাহাফিজ', session('errors')->first('same'));
            $this->post(route('panel.school_students.many.store'), $lines)->assertOk()->assertDontSee('দাতাহাফিজ');
            DB::table('memberships')->where('user_id', auth()->id())->delete();
        }

        // A guardian that is written here is no secret for who may see students.
        $this->openHouse('school');
        $this->admit($five, 'নমুনা রাফি', guardian: $this->guardian('নমুনা করিম', '+8801711000461'));
        $this->asEduStaff('manager', only: array_values(array_diff(Permissions::assignable(), ['core.party.party.view'])));
        $this->post(route('panel.school_students.store'), $this->form(['group' => (string) $five->id, 'guardian_mobile' => '01711000461']))->assertSessionHasErrors('same');
        $this->assertStringContainsString('নমুনা করিম', session('errors')->first('same'));
    }

    public function test_who_writes_the_pay_of_a_school_is_not_told_it_either(): void
    {
        $this->admit($this->group('পঞ্চম'), 'নমুনা রাফি', guardian: $this->guardian('অভিভাবকজামাল', '+8801711777321'));
        $form = ['name' => 'নতুন শিক্ষক', 'mobile' => '01711777321', 'post' => 'teacher', 'from' => '2027-01-01'];
        $this->post(route('panel.school_pay.person.store'), $form)->assertSessionHasErrors('same');
        $this->assertStringContainsString('অভিভাবকজামাল', session('errors')->first('same'));
        $this->asEduStaff('manager', only: array_values(array_diff(Permissions::assignable(), ['education.school.student.view'])));
        $this->post(route('panel.school_pay.person.store'), $form)->assertSessionHasErrors('same');
        $this->assertStringNotContainsString('অভিভাবকজামাল', $this->kept());
    }

    public function test_who_writes_batches_is_not_told_the_name_of_a_guardian(): void
    {
        $this->openHouse('coaching');
        $this->admit($this->group('গণিত'), 'নমুনা তানিয়া', guardian: $this->guardian('অভিভাবকজামাল', '+8801711777321'));
        $this->asEduStaff('manager', only: array_values(array_diff(Permissions::assignable(), ['education.coaching.student.view'])));
        $this->post(route('panel.coaching_teachers.store'), ['name' => 'নতুন শিক্ষক', 'mobile' => '01711777321'])->assertSessionHasErrors('same');
        $this->assertStringNotContainsString('অভিভাবকজামাল', $this->kept());
        $this->post(route('panel.coaching_teachers.store'), ['name' => 'নতুন শিক্ষক'])->assertSessionHasNoErrors();
        $teacher = (string) DB::table('edu_teachers')->value('id');
        $this->put(route('panel.coaching_teachers.update', $teacher), ['name' => 'নতুন শিক্ষক', 'mobile' => '01711777321'])->assertSessionHasErrors('mobile');
        $this->assertStringNotContainsString('অভিভাবকজামাল', $this->kept());
    }

    /** @return array{0: EduStudent, 1: \App\Modules\EduFees\Models\EduReceipt} */
    private function paid(): array
    {
        BusinessBooks::setUp($this->school);
        $by = $this->eduUserId();
        $child = $this->admit($this->group('পঞ্চম'), 'গোপনশিশু', 12, $this->guardian('অভিভাবকজামাল'));
        Heads::save($this->school, 'school', null, ['name' => 'মাসিক বেতন', 'kind' => 'monthly', 'for_all' => true], ['' => 50000], '2027-01-01', $by);
        Charges::openMonth($this->school, 'school', '2027-01', $by);
        $row = Charges::state($this->school, 'school', [(string) $child->id])[(string) $child->id]['rows'][0]['id'];
        $cash = (string) Account::query()->withoutGlobalScope('business')->where('business_id', $this->school->getKey())->where('code', '1010')->sole()->getKey();

        return [$child, Receipts::take($this->school, 'school', $child->party, [$row => 20000], ['account_id' => $cash, 'day' => '2027-01-12', 'key' => (string) Str::uuid()], $by)];
    }

    public function test_the_paper_of_a_receipt_names_nobody_for_who_may_not_see_students(): void
    {
        [, $receipt] = $this->paid();
        $paper = fn (string $size) => route('panel.school_fees.receipt.print', [$receipt, 'paper' => $size]);
        $this->get($paper('a4'))->assertOk()->assertSee('গোপনশিশু')->assertSee('অভিভাবকজামাল');
        $this->asEduStaff('manager', without: ['education.school.student.view']);

        foreach (['a4', 'thermal80'] as $size) {
            $this->get($paper($size))->assertOk()->assertSee('রোল')->assertDontSee('গোপনশিশু')->assertDontSee('অভিভাবকজামাল');
        }
    }

    public function test_a_yes_that_is_taken_back_while_others_are_sent_counts_at_once(): void
    {
        $five = $this->group('পঞ্চম');
        [$one, $two] = [$this->admit($five, 'নমুনা এক', 1), $this->admit($five, 'নমুনা দুই', 2)];
        SmsWallet::credit($this->school, 20, 'purchase');
        MessageSettings::save($this->school, 'school', ['dues' => true]);
        $row = fn (EduStudent $s) => (object) ['party' => $s->party, 'students' => [(string) $s->id], 'sms_ok' => true, 'body' => 'নমুনা'];
        $plan = GuardianSms::plan($this->school, 'school', EduMessage::DUES, '', collect([$row($one), $row($two)]));
        $this->assertCount(2, $plan['ready']);
        Students::refuse($two, EduConsent::SMS, 'phone', '2027-01-12', $this->eduUserId());
        $this->assertSame(1, GuardianSms::send($this->school, 'school', EduMessage::DUES, '', $plan, $this->eduUserId())['sent']);
        $this->assertSame([$one->party->mobile], SmsMessage::query()->pluck('mobile')->all());
        $this->assertSame(1, EduMessage::query()->count());
    }

    /** No way in without a yes, and what was said once stays as it was said. */
    public function test_nobody_comes_in_without_a_consent_and_no_consent_changes(): void
    {
        $five = $this->group('পঞ্চম');
        $lines = ['people' => 'নমুনা মিতু, ৫, নমুনা মা', 'group' => (string) $five->id, 'on' => '2027-01-12', 'relation' => 'mother', 'form_key' => (string) Str::uuid(), 'save' => '1'];
        $this->post(route('panel.school_students.store'), $this->form(['group' => (string) $five->id, 'consent_how' => 'phone']))->assertSessionHasErrors('consent_how');
        $this->post(route('panel.school_students.many.store'), $lines)->assertSessionHasErrors('papers');
        $this->assertSame(0, EduStudent::query()->count());
        $this->post(route('panel.school_students.many.store'), $lines + ['papers' => '1'])->assertSessionHasNoErrors();
        $child = EduStudent::query()->sole();
        $this->assertSame(['data'], EduConsent::query()->pluck('kind')->all(), 'SMS is asked for itself');

        foreach (['update edu_consents set given = false', 'delete from edu_consents'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('A consent was changed.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('never changed', $e->getMessage());
            }
        }

        // Another guardian needs his own yes; the SMS of the one before do not count for him.
        $sms = fn () => Consents::sms($this->school, 'school', [(string) $child->id])[(string) $child->id];
        Consents::take($child, EduConsent::SMS, 'paper', '2027-01-12', $this->eduUserId());
        $this->assertTrue($sms());
        $this->post(route('panel.school_students.guardian.save', $child), ['relation' => 'guardian', 'guardian_name' => 'নমুনা চাচা'])->assertSessionHasErrors('consent_how');
        $this->post(route('panel.school_students.guardian.save', $child), ['relation' => 'guardian', 'guardian_name' => 'নমুনা চাচা', 'consent_how' => 'paper'])->assertSessionHasNoErrors();
        $this->assertFalse($sms());
        // Taken back: he leaves, and comes in again only with a new yes.
        $this->post(route('panel.school_students.consents.save', $child), ['kind' => 'data', 'given' => '0', 'how' => 'phone', 'day' => '2027-01-12', 'sure' => '1'])->assertSessionHasNoErrors();
        $child->refresh();
        $this->assertSame([false, null], [$child->isHere(), $child->name]);
        $this->post(route('panel.school_students.back.save', $child), ['how' => 'mistake'])->assertSessionHasErrors();
        $this->assertFalse($child->refresh()->isHere());
    }

    public function test_a_grown_up_who_is_his_own_guardian_is_told_what_stays(): void
    {
        $this->openHouse('coaching');
        $grown = $this->admit($this->group('গণিত'), 'নমুনা তানিয়া', more: ['relation' => 'self', 'adult' => true, 'guardian_name' => null]);
        Students::leave($grown, '2027-01-12', 'finished', $this->eduUserId());
        $this->get(route('panel.coaching_students.wipe', $grown))->assertOk()->assertSee(__('edu_students.wipe.self', [], 'bn'));
        Students::wipe($grown, 'asked');
        $this->get(route('panel.coaching_students.show', $grown))->assertOk()->assertSee(__('edu_students.wipe.self', [], 'bn'));
    }
}
