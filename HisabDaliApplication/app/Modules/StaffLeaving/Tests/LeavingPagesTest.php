<?php

namespace App\Modules\StaffLeaving\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\Hr\Models\Employee;
use App\Modules\Notifications\Models\Notification;
use App\Modules\StaffLeaving\Models\StaffLeaving;
use App\Modules\StaffLeaving\Support\LeavingNews;
use App\Modules\StaffLeaving\Support\LeavingSettings;
use App\Modules\StaffLeaving\Support\Settlements;
use App\Modules\StaffMoney\Models\StaffPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M79.11 The pages: from the first form to the last payment, who may, other businesses, both languages, paper, notice. Added by hand (batch 26). */
class LeavingPagesTest extends TestCase
{
    use LeavingTestSetup, RefreshDatabase;

    private function begin(Employee $employee, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.staff_leaving.create', ['employee' => $employee->id]))->post(route('panel.staff_leaving.store'), $data + ['employee_id' => $employee->id, 'key' => (string) Str::uuid7(), 'why' => 'resigned', 'job_kind' => 'permanent', 'last_day' => '2026-12-10', 'notice_on' => '2026-10-01', 'note' => 'বাড়ির কাছে কাজ পেয়েছেন']);
    }

    private function thing(Business $business, Employee $employee): Asset
    {
        $this->partsOn($business, 'M33');
        $asset = new Asset(['asset_type' => 'phone', 'name' => 'দোকানের ফোন']);
        $asset->forceFill(['business_id' => $business->id, 'code' => 'PH-0001'])->save();
        (new AssetAssignment)->forceFill(['business_id' => $business->id, 'asset_id' => $asset->id, 'party_id' => $employee->party_id, 'from_at' => now()->subMonth()])->save();

        return $asset;
    }

    public function test_from_the_form_to_the_last_payment_with_bangla_digits(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $asset = $this->thing($business, $karim);
        $this->get(route('panel.staff_leaving.index'))->assertOk()->assertSee('এখনো কোনো হিসাব নেই')->assertSee('আইনজীবী বা HR বিশেষজ্ঞ দিয়ে মিলিয়ে নিন');
        $this->get(route('panel.staff_leaving.create'))->assertOk()->assertSee('করিম মিয়া');
        $this->get(route('panel.staff_leaving.create', ['employee' => $karim->id]))->assertOk()->assertSee('কেন চাকরি শেষ');

        $key = (string) Str::uuid7();
        $this->begin($karim, ['key' => $key, 'last_day' => '২০২৬-১২-১০', 'notice_on' => '২০২৬-১০-০১'])->assertSessionHasNoErrors();
        $row = StaffLeaving::query()->sole();
        // Sent twice: one settlement.
        $this->begin($karim, ['key' => $key])->assertRedirect(route('panel.staff_leaving.show', $row));
        $this->assertSame(1, StaffLeaving::query()->count());
        $page = $this->get(route('panel.staff_leaving.show', $row))->assertOk()->assertSee('৳৪৫,০০০.০০')->assertSee('ধারা ২৭')->assertSee('দোকানের ফোন')->assertSee('বাড়ির কাছে কাজ পেয়েছেন')->assertDontSee('01711223344')->assertDontSee('০১৭১১২২৩৩৪৪');
        $this->noKeys($page->getContent());
        // The note is not readable in the table.
        $this->assertStringNotContainsString('বাড়ির', (string) DB::table('staff_leavings')->value('note_enc'));

        // Another sum needs why; the form that came back shows what was typed.
        $line = $this->lineOf($row, 'compensation');
        $change = fn (array $data) => $this->from(route('panel.staff_leaving.show', $row))->put(route('panel.staff_leaving.change', [$row, $line]), $data + ['line' => $line->id, 'included' => '1']);
        $change(['amount' => '৪০,০০০'])->assertSessionHasErrors('reason');
        $change(['amount' => 'অনেক', 'reason' => 'ভুল'])->assertSessionHasErrors('amount');
        $change(['amount' => '৪০,০০০', 'reason' => 'কথা হয়েছে'])->assertSessionHasNoErrors();
        $this->get(route('panel.staff_leaving.show', $row))->assertSee('৳৪০,০০০.০০')->assertSee('কথা হয়েছে')->assertSee('হিসাবে আসে ৳৪৫,০০০.০০');
        $this->post(route('panel.staff_leaving.add', $row), ['new_key' => 'overtime', 'new_amount' => '১২০০.৫০', 'new_name' => 'ডিসেম্বরের ১০ ঘণ্টা'])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_leaving.add', $row), ['new_key' => 'wages', 'new_amount' => '5', 'new_name' => 'x'])->assertSessionHasErrors('new_key');
        $row->refresh();
        $this->assertSame(483871 + 4000000 + 120050, $row->net_paisa);

        $this->post(route('panel.staff_leaving.check', $row), ['version' => $row->version - 1])->assertSessionHasErrors('leaving');
        $this->post(route('panel.staff_leaving.check', $row), ['version' => $row->version])->assertSessionHasNoErrors();
        // Attendance is not marked and the phone is still out: it has to be looked at.
        $approve = fn (array $data = []) => $this->post(route('panel.staff_leaving.approve', $row), $data + ['version' => $row->version, 'day' => '2026-12-10']);
        $approve()->assertSessionHasErrors('looked');
        $assignment = AssetAssignment::query()->sole();
        $this->post(route('panel.staff_leaving.back', [$row, $assignment]), ['thing_state' => 'good'])->assertSessionHasNoErrors();
        $this->assertNotNull($assignment->fresh()->to_at);
        $approve(['looked' => '1', 'day' => '2026-12-09'])->assertSessionHasErrors('day');
        $approve(['looked' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $row->refresh()->state);

        // Nothing can be changed any more.
        $change(['amount' => '1', 'reason' => 'আরও কম'])->assertSessionHasErrors('leaving');
        $pay = fn (string $taka, array $data = []) => $this->from(route('panel.staff_leaving.show', $row))->post(route('panel.staff_leaving.pay', $row), $data + ['pay_amount' => $taka, 'account_id' => $this->cash(), 'pay_day' => '2026-12-12', 'key' => (string) Str::uuid7()]);
        $pay('৯৯৯৯৯')->assertSessionHasErrors('pay_amount');
        $pay('৪০,০০০')->assertSessionHasNoErrors();
        $this->get(route('panel.staff_leaving.show', $row))->assertSee('৳৬,০৩৯.২১')->assertSee('কিছু দেওয়া হয়েছে');
        $this->post(route('panel.staff_leaving.reverse', $row), ['reason' => 'ভুল মানুষের হিসাব হয়েছে'])->assertSessionHasErrors('reason');
        $pay('6039.21')->assertSessionHasNoErrors();
        $this->get(route('panel.staff_leaving.index'))->assertSee('সব টাকা দেওয়া');
        $this->assertSame(2, StaffPayment::query()->count());

        // The change log names who and which, never a sum or why the job ended.
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.leaving.%')->get();
        $this->assertCount(5, $log);
        $this->assertDoesNotMatchRegularExpression('/4000000|40000|45000|৪০,০০০|resigned|01711|বাড়ির/u', $log->map(fn ($l) => json_encode([$l->summary, $l->changes, $l->meta], JSON_UNESCAPED_UNICODE))->join(' '));
        $this->assertSame([1, 0], [$asset->exists ? 1 : 0, Settlements::things($row->load('employee'))->count()]);
    }

    public function test_undoing_dropping_and_correcting_the_days(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $this->begin($karim, ['last_day' => '2027-01-20'])->assertSessionHasNoErrors();
        $row = StaffLeaving::query()->sole();
        $this->get(route('panel.staff_leaving.show', $row))->assertOk()->assertSee('শেষ দিন এখনো আসেনি');
        $terms = ['why' => 'terminated', 'job_kind' => 'permanent', 'last_day' => '2026-12-11', 'notice_on' => '', 'service_from' => '2021-01-01', 'note' => ''];
        $this->put(route('panel.staff_leaving.update', $row), ['service_from' => '2010-01-01'] + $terms)->assertSessionHasErrors('service_from');
        $this->put(route('panel.staff_leaving.update', $row), $terms)->assertSessionHasNoErrors();
        $this->assertSame(['terminated', 'left', 6000000], [$row->refresh()->why, $karim->fresh()->state, $this->lineOf($row, 'notice_pay')->amount_paisa]);
        $line = null;
        $this->post(route('panel.staff_leaving.add', $row), ['new_key' => 'less', 'new_amount' => '100', 'new_name' => 'চাবি হারিয়েছে'])->assertSessionHasNoErrors();
        $line = $row->lines()->where('key', 'less')->sole();
        $this->delete(route('panel.staff_leaving.remove', [$row, $line]))->assertSessionHasNoErrors();
        $this->delete(route('panel.staff_leaving.remove', [$row, $this->lineOf($row, 'notice_pay')]))->assertSessionHasErrors('leaving');
        $this->post(route('panel.staff_leaving.work', $row))->assertSessionHasNoErrors();
        $this->delete(route('panel.staff_leaving.drop', $row))->assertRedirect(route('panel.staff_leaving.index'));
        // Gone, but the person is named as still waiting for one.
        $this->get(route('panel.staff_leaving.index'))->assertOk()->assertSee('চাকরি ছেড়েছেন, শেষ হিসাব হয়নি')->assertSee('করিম মিয়া');
        $this->begin($karim, ['has_left' => '1', 'last_day' => ''])->assertSessionHasNoErrors();
        $row = StaffLeaving::query()->where('state', 'draft')->sole();
        $this->assertSame('2026-12-11', $row->last_day->toDateString());
        $this->approve($row->load('employee.business'), '2026-12-12');
        $this->post(route('panel.staff_leaving.reverse', $row), ['reason' => 'ভুল'])->assertSessionHasErrors('reason');
        $this->post(route('panel.staff_leaving.reverse', $row), ['reason' => 'নোটিশের দিন ভুল ছিল'])->assertSessionHasNoErrors();
        $this->get(route('panel.staff_leaving.print', $row))->assertOk()->assertSee('বাতিল');
    }

    public function test_a_closed_period_is_refused_and_a_later_day_can_be_chosen(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim);
        Settlements::check($row, $row->version, (string) $owner->id);
        $business->forceFill(['lock_date' => '2026-12-11'])->save();
        $this->post(route('panel.staff_leaving.approve', $row), ['version' => $row->version, 'day' => '2026-12-10', 'looked' => 1])->assertSessionHasErrors('day');
        $this->assertSame(['checked', 0], [$row->fresh()->state, $this->book($business, '2020')]);
        $this->post(route('panel.staff_leaving.approve', $row), ['version' => $row->version, 'day' => '2026-12-12', 'looked' => 1])->assertSessionHasNoErrors();
    }

    public function test_who_may_see_make_and_approve(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim);
        $urls = [route('panel.staff_leaving.index'), route('panel.staff_leaving.show', $row), route('panel.staff_leaving.print', $row)];

        foreach (['hr.salary.view', 'hr.employee.view'] as $right) {
            $this->helperWith($business, [$right]);
            foreach ([...$urls, route('panel.staff_certificates.index')] as $url) {
                $this->get($url)->assertForbidden();
            }
        }

        $this->helperWith($business, ['hr.leaving.view']);
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('panel.staff_leaving.show', $row))->assertDontSee(route('panel.staff_leaving.check', $row), false)->assertDontSee(route('panel.staff_leaving.work', $row), false);
        $this->get(route('panel.staff_leaving.create'))->assertForbidden();
        $this->get(route('panel.staff_leaving.settings'))->assertForbidden();
        $this->post(route('panel.staff_leaving.check', $row), ['version' => $row->version])->assertForbidden();

        $this->helperWith($business, ['hr.leaving.view', 'hr.leaving.manage']);
        $this->post(route('panel.staff_leaving.check', $row), ['version' => $row->version])->assertSessionHasNoErrors();
        $this->post(route('panel.staff_leaving.approve', $row), ['version' => $row->version, 'day' => '2026-12-10', 'looked' => 1])->assertForbidden();
        $this->post(route('panel.staff_leaving.pay', $row), [])->assertForbidden();
        $this->post(route('panel.staff_leaving.reverse', $row), [])->assertForbidden();

        // The module switched off: nothing of it opens.
        $this->asMember($owner, $business);
        $this->hrOn($business, false);
        $this->assertContains($this->get(route('panel.staff_leaving.index'))->getStatusCode(), [302, 403, 404]);
    }

    public function test_another_business_sees_nothing_and_the_owner_sees_their_own(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim);
        $line = $this->lineOf($row, 'compensation');
        [$other, $second] = $this->owner();
        $hers = $this->employee($second, 'সালমা');

        foreach ([route('panel.staff_leaving.show', $row), route('panel.staff_leaving.print', $row), route('panel.staff_leaving.create', ['employee' => $karim->id]), route('panel.staff_certificates.create', ['employee' => $karim->id])] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get(route('panel.staff_leaving.index'))->assertOk()->assertDontSee('করিম মিয়া');
        $this->put(route('panel.staff_leaving.change', [$row, $line]), ['amount' => '1', 'reason' => 'কম', 'included' => 1])->assertNotFound();
        $this->begin($karim)->assertNotFound();
        // A line of somebody else's settlement on one's own.
        $mine = $this->settle($hers, ['why' => 'agreed']);
        $this->put(route('panel.staff_leaving.change', [$mine, $line]), ['amount' => '1', 'reason' => 'কম টাকা', 'included' => 1])->assertSessionHasErrors('leaving');
        $this->assertSame(4500000, $line->fresh()->amount_paisa);
    }

    public function test_the_rules_of_the_business(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $page = $this->get(route('panel.staff_leaving.settings'))->assertOk()->assertSee('ধারা ২৬')->assertSee('১২০')->assertSee('কোনো আইনজীবী এখনো দেখেননি')->getContent();
        $this->noKeys($page);
        $kind = \App\Modules\HrLeave\Models\HrLeaveKind::query()->where('days_a_year', 10)->value('id');
        $form = ['leave_kinds' => [$kind], 'leave_by' => 'wage', 'wage_allowances' => ['medical'], 'two_people' => '1', 'confirmed_by' => '', 'confirmed_on' => '', 'days' => ['terminated' => ['notice' => ['permanent_monthly' => '৯০', 'permanent_other' => ''], 'years' => [0 => '30']], 'resigned' => ['years' => [0 => '১৪']]]];
        $this->put(route('panel.staff_leaving.settings.save'), $form)->assertSessionHasNoErrors();
        $saved = LeavingSettings::of($business->refresh());
        // Only what is not the same as the law is kept.
        $this->assertSame([[$kind], 'wage', ['medical'], ['resigned' => ['years' => [14]], 'terminated' => ['notice' => ['permanent_monthly' => 90]]]], [$saved['leave_kinds'], $saved['leave_by'], $saved['wage_allowances'], $saved['own_days']]);
        $row = $this->settle($karim, ['why' => 'terminated', 'notice_on' => null]);
        $this->assertSame(4500000, $this->lineOf($row, 'notice_pay')->amount_paisa);
        $this->get(route('panel.staff_leaving.show', $row))->assertSee('আপনার ব্যবসার নিজের নিয়ম')->assertSee('যাচাই করা হয়নি');

        $this->put(route('panel.staff_leaving.settings.save'), ['confirmed_by' => 'অ্যাডভোকেট রহমান'] + $form)->assertSessionHasErrors('confirmed_on');
        $this->put(route('panel.staff_leaving.settings.save'), ['confirmed_by' => 'অ্যাডভোকেট রহমান', 'confirmed_on' => '২০২৬-১২-০১'] + $form)->assertSessionHasNoErrors();
        $this->get(route('panel.staff_leaving.index'))->assertSee('অ্যাডভোকেট রহমান')->assertDontSee('এখনো কোনো আইনজীবী বা HR বিশেষজ্ঞ');
        $this->put(route('panel.staff_leaving.settings.save'), ['leave_kinds' => [(string) Str::uuid()]] + $form)->assertSessionHasErrors('leave_kinds.0');
        $this->put(route('panel.staff_leaving.settings.save'), ['days' => ['resigned' => ['years' => [0 => '900']]]] + $form)->assertSessionHasErrors('days.resigned.years.0');
    }

    public function test_the_paper_in_both_languages_with_the_sum_in_words(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->settle($karim);
        $this->get(route('panel.staff_leaving.print', $row))->assertOk()->assertSee('খসড়া')->assertSee('ঊনপঞ্চাশ হাজার আটশত আটত্রিশ টাকা একাত্তর পয়সা মাত্র')->assertSee('সাক্ষী')->assertSee('৬ বছর ১১ মাস ১০ দিন');
        $this->approve($row);
        $en = $this->get(route('panel.staff_leaving.print', [$row, 'lang' => 'en']))->assertOk()->assertDontSee('DRAFT')->assertSee('Forty-nine thousand eight hundred thirty-eight taka and seventy-one paisa only')->assertSee('৳49,838.71')->assertSee('Compensation')->assertSee('Resigned')->getContent();
        $this->noKeys($en);
    }

    public function test_the_last_day_to_pay_is_told_once_for_each_step_without_name_or_sum(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $row = $this->approve($this->settle($karim));
        $this->assertSame('2027-01-14', $row->pay_by->toDateString());
        $all = fn () => Notification::query()->withoutGlobalScopes()->where('type', 'staff_leaving.pay_due')->where('channel', 'in_app')->orderBy('created_at')->get();
        $this->assertSame(0, LeavingNews::run());

        foreach (['2027-01-10', '2027-01-11', '2027-01-14', '2027-01-15', '2027-01-20'] as $day) {
            $this->clockAt($day.' 09:00');
            LeavingNews::run();
        }

        $this->assertCount(3, $all());
        $text = json_encode($all()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('FS-০০০১', $text);
        $this->assertDoesNotMatchRegularExpression('/করিম|৪৯,৮৩৮|staff_leaving\.news/u', $text);

        // Paid: nothing more is said.
        [$own, $second, $other] = $this->leaver();
        $this->clockAt('2026-12-12 10:00');
        $paid = $this->approve($this->settle($other));
        $this->post(route('panel.staff_leaving.pay', $paid), ['pay_amount' => '49838.71', 'account_id' => $this->cash(), 'pay_day' => '2026-12-12', 'key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
        $this->clockAt('2027-01-14 09:00');
        $this->assertSame(0, LeavingNews::run());
    }

    public function test_every_page_in_english(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $salma = $this->employee($business, 'Salma', ['joined_on' => '2025-01-01']);
        DB::table('parties')->where('id', $karim->party_id)->update(['name' => 'Karim']);
        $this->begin($karim->refresh(), ['why' => 'terminated', 'note' => 'Moved', 'notice_on' => null])->assertSessionHasNoErrors();
        $row = StaffLeaving::query()->sole();
        $pages = [route('panel.staff_leaving.index'), route('panel.staff_leaving.create'), route('panel.staff_leaving.create', ['employee' => $salma->id]), route('panel.staff_leaving.show', $row), route('panel.staff_leaving.settings'), route('panel.staff_certificates.index'), route('panel.staff_certificates.create'), route('panel.staff_certificates.create', ['employee' => $karim->id]), route('panel.staff_certificates.create', ['employee' => $karim->id, 'kind' => 'no_dues']), route('panel.staff_certificates.create', ['employee' => $salma->id]), route('panel.employees.show', $karim)];
        $look = function (string $url) use ($business) {
            $page = $this->get($url)->assertOk()->getContent();
            $this->noKeys($page);
            preg_match('/<main\b.*?<\/main>/s', $page, $m);
            $this->assertDoesNotMatchRegularExpression('/[\x{0985}-\x{09B9}]{3,}/u', str_replace([$business->name, 'বাংলা', 'নৈমিত্তিক', 'চাকরি শেষের হিসাব'], '', strip_tags($m[0] ?? 'missing')), $url);
        };
        array_map($look, array_slice($pages, 0, 4));
        // Names of kinds of leave are the business's own words.
        DB::table('hr_leave_kinds')->where('business_id', $business->id)->update(['name' => DB::raw("'Leave ' || substr(id::text, 1, 8)")]);
        array_map($look, array_slice($pages, 5));
        $this->noKeys($this->get($pages[4])->assertOk()->getContent());
        $this->approve($row->load('employee.business'));
        $look($pages[3]);
    }
}
