<?php

namespace App\Modules\SmsPacks\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\SmsPacks\Models\SmsSenderId;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M24.12 / G11 Masking sender ID: the business applies with its papers,
 * the admin approves or rejects with a reason; one sender ID belongs to
 * one business (SRS R1 Part 7 §7.9). Written by hand in batch 5; not run
 * yet (no vendor/ in the build box). The panel side needs the
 * core.billing.sms.* rows in Permissions (see the batch report).
 */
class SenderIdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
    }

    private function application(Business $business, string $senderId = 'RAHIM TRD', string $status = SmsSenderId::PENDING): SmsSenderId
    {
        $row = new SmsSenderId(['sender_id' => $senderId]);
        $row->forceFill(['business_id' => $business->getKey(), 'applied_by' => $business->owner_id, 'status' => $status, 'documents' => []])->save();

        return $row;
    }

    private function otherBusiness(): Business
    {
        $owner = User::factory()->create();
        $business = BusinessSetup::create($owner, ['name' => 'করিম স্টোর', 'type' => 'retail', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        CurrentBusiness::clear();

        return $business;
    }

    public function test_the_owner_applies_with_a_trade_licence(): void
    {
        ['business' => $business] = $this->signInOwner();

        $this->post(route('panel.sms_sender_ids.store'), [
            'sender_id' => 'RAHIM TRD',
            'documents' => [UploadedFile::fake()->create('trade-licence.pdf', 200, 'application/pdf')],
        ])->assertRedirect(route('panel.sms_sender_ids.index'))->assertSessionHasNoErrors();

        $row = SmsSenderId::query()->where('business_id', $business->getKey())->firstOrFail();
        $this->assertSame(SmsSenderId::PENDING, $row->status);
        $this->assertCount(1, $row->documents);
        Storage::disk('local')->assertExists($row->documents[0]['path']);
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.sender_id.applied')->exists());

        // A second application while one waits is refused.
        $this->post(route('panel.sms_sender_ids.store'), [
            'sender_id' => 'RAHIM',
            'documents' => [UploadedFile::fake()->create('nid.pdf', 100, 'application/pdf')],
        ])->assertSessionHasErrors('sender_id');
    }

    public function test_format_and_papers_are_checked(): void
    {
        $this->signInOwner();

        $this->post(route('panel.sms_sender_ids.store'), ['sender_id' => 'রহিম', 'documents' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
            ->assertSessionHasErrors('sender_id');
        $this->post(route('panel.sms_sender_ids.store'), ['sender_id' => 'TOO LONG NAME', 'documents' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])
            ->assertSessionHasErrors('sender_id');
        $this->post(route('panel.sms_sender_ids.store'), ['sender_id' => 'RAHIM'])->assertSessionHasErrors('documents');
    }

    public function test_admin_approves_or_rejects_with_a_reason(): void
    {
        ['business' => $business] = $this->signInOwner();
        $application = $this->application($business);
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_sender_ids.reject', $application), ['reject_reason' => ''])->assertSessionHasErrors('reject_reason');
        $this->patch(route('admin.sms_sender_ids.approve', $application))->assertRedirect(route('admin.sms_sender_ids.show', $application));

        $application->refresh();
        $this->assertSame(SmsSenderId::APPROVED, $application->status);
        $this->assertNotNull($application->decided_at);
        $this->assertTrue(AuditLog::query()->where('event', 'platform.billing.sender_id.approved')->exists());

        // Already decided: a second decision is refused.
        $this->patch(route('admin.sms_sender_ids.reject', $application), ['reject_reason' => 'কাগজ অস্পষ্ট'])->assertSessionHasErrors('status');
        $this->assertSame(SmsSenderId::APPROVED, $application->fresh()->status);
    }

    public function test_a_sender_id_approved_for_another_business_cannot_be_approved_again(): void
    {
        ['business' => $business] = $this->signInOwner();
        $this->application($this->otherBusiness(), 'RAHIM TRD', SmsSenderId::APPROVED);
        $mine = $this->application($business, 'rahim trd');
        $this->signInAdmin(['super']);

        $this->patch(route('admin.sms_sender_ids.approve', $mine))->assertSessionHasErrors('status');

        $this->patch(route('admin.sms_sender_ids.reject', $mine), ['reject_reason' => 'এই নাম অন্য ব্যবসার'])->assertRedirect();
        $mine->refresh();
        $this->assertSame(SmsSenderId::REJECTED, $mine->status);
        $this->assertSame('এই নাম অন্য ব্যবসার', $mine->reject_reason);
    }

    public function test_support_admin_cannot_open_the_queue(): void
    {
        $this->signInAdmin(['support']);

        $this->get(route('admin.sms_sender_ids.index'))->assertForbidden();
    }
}
