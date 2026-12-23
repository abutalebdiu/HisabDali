<?php

namespace App\Modules\StaffLeaving\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Support\Employees;
use App\Modules\StaffLeaving\Models\StaffCertificate;
use App\Modules\StaffMoney\Support\Advances;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M79.11 Papers for employees: a draft, given out and frozen, cancelled; nothing owed is looked up. Added by hand (batch 26). */
class StaffCertificateTest extends TestCase
{
    use LeavingTestSetup, RefreshDatabase;

    /** @param array<string, mixed> $data */
    private function make(Employee $employee, string $kind, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('panel.staff_certificates.create', ['employee' => $employee->id]))->post(route('panel.staff_certificates.store'), $data + ['employee_id' => $employee->id, 'kind' => $kind, 'language' => 'bn', 'name' => 'করিম মিয়া', 'post' => 'সেলসম্যান', 'from_day' => '২০২০-০১-০১', 'to_day' => '2026-12-10']);
    }

    public function test_a_certificate_is_changed_as_a_draft_and_frozen_when_given(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $this->make($karim, 'experience')->assertSessionHasErrors('kind');
        Employees::move($karim, 'left', '2026-12-10', null, (string) $owner->id);
        $this->make($karim, 'working', ['to_day' => ''])->assertSessionHasErrors('kind');
        $this->make($karim, 'experience', ['to_day' => '2019-01-01'])->assertSessionHasErrors('to_day');
        $this->make($karim, 'experience', ['conduct' => 'খুব ভালো মানুষ'])->assertSessionHasErrors('conduct');
        $this->make($karim, 'experience', ['work' => 'দোকানে বিক্রি।'])->assertSessionHasNoErrors();
        $row = StaffCertificate::query()->sole();
        $print = fn () => $this->get(route('panel.staff_certificates.print', $row))->assertOk();
        $print()->assertSee('খসড়া')->assertSee('করিম মিয়া (কর্মচারী নম্বর E-০০০১) ০১/০১/২০২০ থেকে ১০/১২/২০২৬ পর্যন্ত')->assertSee('কাজের ধরন: দোকানে বিক্রি।')->assertDontSee('দায়িত্ব পালন');

        $form = ['language' => 'en', 'name' => 'Karim Mia', 'post' => 'Salesman', 'from_day' => '2020-01-01', 'to_day' => '2026-12-10', 'work' => 'Selling in the shop', 'conduct' => 'duties', 'signer_name' => 'Rahim Uddin', 'signer_post' => 'Owner'];
        $this->get(route('panel.staff_certificates.edit', $row))->assertOk();
        $this->put(route('panel.staff_certificates.update', $row), $form)->assertSessionHasNoErrors();
        $en = $print()->assertSee('Certificate of experience')->assertSee('Karim Mia (employee number E-0001) worked at')->assertSee('as "Salesman" from 01/01/2020 to 10/12/2026.')->assertSee('Karim Mia carried out the duties')->assertSee('Rahim Uddin')->getContent();
        $this->noKeys($en);
        // By name, never by "he" or "she".
        $this->assertDoesNotMatchRegularExpression('/\b(he|she|his|her|him)\b/i', strip_tags((string) preg_replace('/<style.*?<\/style>/s', '', $en)));

        $this->post(route('panel.staff_certificates.give', $row), ['given_on' => '2027-01-01'])->assertSessionHasErrors('given_on');
        $this->post(route('panel.staff_certificates.give', $row), ['given_on' => '২০২৬-১২-১২'])->assertSessionHasNoErrors();
        $was = $business->name;
        $business->forceFill(['name' => 'নতুন নামের দোকান'])->save();
        $print()->assertSee($was)->assertDontSee('নতুন নামের দোকান')->assertDontSee('DRAFT');
        $this->put(route('panel.staff_certificates.update', $row), $form)->assertSessionHasErrors('leaving');
        $this->get(route('panel.staff_certificates.edit', $row))->assertRedirect(route('panel.staff_certificates.show', $row));

        $this->post(route('panel.staff_certificates.cancel', $row), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('panel.staff_certificates.cancel', $row), ['reason' => 'তারিখ ভুল ছিল'])->assertSessionHasNoErrors();
        $print()->assertSee('CANCELLED');
        $this->get(route('panel.staff_certificates.show', $row))->assertOk()->assertSee('তারিখ ভুল ছিল');
        $this->get(route('panel.staff_certificates.index'))->assertOk()->assertSee('EC-০০০১')->assertSee('খোলা ওয়েব পাতা নেই');
        $this->assertSame(['hr.certificate.cancelled', 'hr.certificate.changed', 'hr.certificate.given', 'hr.certificate.made'], AuditLog::query()->withoutGlobalScopes()->where('event', 'like', 'hr.certificate.%')->orderBy('event')->pluck('event')->all());
    }

    public function test_the_no_dues_paper_waits_until_nothing_is_open(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $advance = Advances::give($karim, ['amount' => 50000, 'instalment' => 50000, 'first_month' => '2026-12', 'reason' => null, 'day' => '2026-12-01', 'account_id' => $this->cash(), 'key' => (string) Str::uuid()], (string) $owner->id);
        Employees::move($karim, 'left', '2026-12-10', null, (string) $owner->id);
        $asset = new Asset(['asset_type' => 'phone', 'name' => 'দোকানের ফোন']);
        $asset->forceFill(['business_id' => $business->id, 'code' => 'PH-0001'])->save();
        $has = new AssetAssignment;
        $has->forceFill(['business_id' => $business->id, 'asset_id' => $asset->id, 'party_id' => $karim->party_id, 'from_at' => now()->subMonth()])->save();
        $this->get(route('panel.staff_certificates.create', ['employee' => $karim->id, 'kind' => 'no_dues']))->assertOk()->assertSee('৳৫০০.০০ পাওনা')->assertSee('১ টা জিনিস');
        $this->make($karim, 'no_dues', ['conduct' => 'duties'])->assertSessionHasNoErrors();
        $row = StaffCertificate::query()->sole();
        $this->assertNull($row->conduct);
        $give = fn () => $this->from(route('panel.staff_certificates.show', $row))->post(route('panel.staff_certificates.give', $row), ['given_on' => '2026-12-12']);
        $give()->assertSessionHasErrors('certificate');
        Advances::payBack($advance, 50000, $this->cash(), '2026-12-11', (string) Str::uuid(), (string) $owner->id);
        $give()->assertSessionHasErrors('certificate');
        $has->forceFill(['to_at' => now()])->save();
        $give()->assertSessionHasNoErrors();
        $this->get(route('panel.staff_certificates.print', $row))->assertOk()->assertSee('কোনো টাকা বা জিনিস পাওনা নেই');
    }

    public function test_still_working_and_other_people_and_businesses(): void
    {
        [$owner, $business, $karim] = $this->leaver();
        $this->make($karim, 'working', ['to_day' => '', 'post' => ''])->assertSessionHasNoErrors();
        $row = StaffCertificate::query()->sole();
        $this->get(route('panel.staff_certificates.print', $row))->assertOk()->assertSee('১২/১২/২০২৬ তারিখে এখনো কর্মরত আছেন')->assertDontSee('পদে');

        $this->helperWith($business, ['hr.leaving.view']);
        $this->get(route('panel.staff_certificates.show', $row))->assertOk()->assertDontSee(route('panel.staff_certificates.give', $row), false);
        $this->post(route('panel.staff_certificates.give', $row), ['given_on' => '2026-12-12'])->assertForbidden();
        $this->get(route('panel.staff_certificates.edit', $row))->assertForbidden();

        $this->owner();
        foreach (['show', 'print', 'edit'] as $page) {
            $this->get(route('panel.staff_certificates.'.$page, $row))->assertNotFound();
        }
        $this->post(route('panel.staff_certificates.cancel', $row), ['reason' => 'অন্যের কাগজ'])->assertNotFound();
        $this->make($karim, 'working', ['to_day' => ''])->assertNotFound();
        $this->assertSame('draft', $row->fresh()->state);
    }
}
