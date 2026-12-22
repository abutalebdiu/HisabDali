<?php

namespace App\Modules\Sellers\Tests;

use App\Models\AdminMfa;
use App\Modules\Sellers\Models\SellerDecision;
use App\Modules\Sellers\Models\SellerPaper;
use App\Modules\Sellers\Models\SellerProfile;
use App\Modules\Sellers\Support\SellerException;
use App\Modules\Sellers\Support\Sellers;
use App\Support\Auth\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M15.01 The seller's application and M24.05 the admin's decision. Added by hand (batch 10). */
class SellerVerificationTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
    }

    public function test_private_details_are_on_the_encrypted_list(): void
    {
        $fields = config('hisabdali.security.sensitive_fields.seller_profiles');

        $this->assertEqualsCanonicalizing(['full_name', 'nid', 'mobile', 'address'], array_keys((array) $fields));
        $this->assertTrue($fields['nid']['hash']);
    }

    public function test_a_farmer_fills_the_form_in_bangla_digits_and_sends_it(): void
    {
        $owner = $this->seller();

        $this->get(route('panel.seller.show'))->assertOk()->assertSee(__('sellers.center.start'));
        $this->get(route('panel.seller.edit'))->assertOk();

        $this->put(route('panel.seller.update'), $this->details(['nid' => '১২৩৪৫৬৭৮৯০', 'mobile' => '০১৭১২৩৪৫৬৭৮']) + ['papers' => [
            'photo' => UploadedFile::fake()->image('me.jpg', 300, 300),
            'nid_front' => $this->pdf('front'),
            'nid_back' => $this->pdf('back'),
        ]])->assertSessionHasNoErrors()->assertRedirect(route('panel.seller.show'));

        $profile = Sellers::for($owner['business']);
        $this->assertSame('1234567890', $profile->nid);
        $this->assertSame('+8801712345678', $profile->mobile);
        $this->assertSame(SellerProfile::DRAFT, $profile->status);
        $this->assertMatchesRegularExpression('/^SL-\d{2}-00001$/', $profile->application_no);

        // Neither the number nor the name can be read in the table, nor the file on the disk.
        $raw = (array) DB::table('seller_profiles')->first();
        $this->assertStringNotContainsString('1234567890', json_encode($raw));
        $this->assertStringNotContainsString('রহিম', json_encode($raw, JSON_UNESCAPED_UNICODE));
        $front = SellerPaper::query()->where('kind', 'nid_front')->firstOrFail();
        $this->assertStringNotContainsString('%PDF', Storage::disk('local')->get($front->file_path));
        $this->assertStringContainsString('%PDF', $this->get(route('panel.seller.paper', $front))->assertOk()->getContent());

        $this->post(route('panel.seller.submit'))->assertSessionHasErrors('consent');
        $this->post(route('panel.seller.submit'), ['consent' => '1'])->assertSessionHasNoErrors();

        $profile->refresh();
        $this->assertSame(SellerProfile::SUBMITTED, $profile->status);
        $this->assertNotNull($profile->consent_at);
        $this->assertFalse(Sellers::canPublish($owner['business']));

        // Locked while we look at it.
        $this->get(route('panel.seller.edit'))->assertRedirect(route('panel.seller.show'));
        $this->put(route('panel.seller.update'), $this->details(['full_name' => 'অন্য কেউ']))->assertSessionHas('error');
    }

    public function test_wrong_values_are_refused(): void
    {
        $this->seller();
        $same = '%PDF-1.4 same';

        $this->put(route('panel.seller.update'), $this->details(['nid' => '12345', 'mobile' => '0171']))->assertSessionHasErrors(['nid', 'mobile']);
        $this->put(route('panel.seller.update'), [])->assertSessionHasErrors(['seller_kind', 'full_name', 'nid', 'mobile', 'address']);
        $this->put(route('panel.seller.update'), $this->details() + ['papers' => ['photo' => $this->pdf('not-a-photo')]])->assertSessionHasErrors('papers.photo');
        $this->put(route('panel.seller.update'), $this->details() + ['papers' => [
            'nid_front' => UploadedFile::fake()->createWithContent('a.pdf', $same), 'nid_back' => UploadedFile::fake()->createWithContent('b.pdf', $same),
        ]])->assertSessionHasErrors('papers.nid_back');

        $this->assertDatabaseCount('seller_profiles', 0);
    }

    public function test_an_empty_number_box_keeps_the_saved_number(): void
    {
        $owner = $this->seller();
        Sellers::save($owner['business'], $this->details(), [], null);

        $this->put(route('panel.seller.update'), $this->details(['nid' => '', 'mobile' => '', 'full_name' => 'রহিম মিয়া']))->assertSessionHasNoErrors();

        $profile = Sellers::for($owner['business']);
        $this->assertSame('1234567890', $profile->nid);
        $this->assertSame('রহিম মিয়া', $profile->full_name);
        // The page never prints the full number back.
        $this->get(route('panel.seller.edit'))->assertOk()->assertDontSee('1234567890')->assertDontSee('১২৩৪৫৬৭৮৯০');
    }

    public function test_a_shop_needs_a_checked_trade_licence(): void
    {
        $owner = $this->seller();
        $admin = $this->signInAdmin(['verification']);
        $userId = (string) $owner['user']->getKey();
        Sellers::save($owner['business'], $this->details(['seller_kind' => 'shop']), $this->papers(), $userId);

        try {
            Sellers::submit($owner['business'], true, $userId);
            $this->fail('A shop was sent without a licence.');
        } catch (SellerException $e) {
            $this->assertSame('missing', $e->reason);
        }

        $licence = $this->licence($owner['business']);
        $profile = Sellers::submit($owner['business'], true, $userId);

        $this->patch(route('admin.sellers.decide', $profile), ['decision' => 'approve', 'reason' => 'সব ঠিক আছে'])->assertSessionHasErrors('reason');
        $this->patch(route('admin.seller_licences.decide', $licence), ['decision' => 'approve', 'reason' => 'কাগজে মিলেছে'])->assertSessionHasNoErrors();
        $this->patch(route('admin.sellers.decide', $profile), ['decision' => 'approve', 'reason' => 'সব ঠিক আছে'])->assertSessionHasNoErrors();

        $this->assertTrue(Sellers::canPublish($owner['business']->fresh()));

        // The licence ends: the seller may not publish until a new one is checked.
        $licence->refresh()->forceFill(['expires_on' => now('Asia/Dhaka')->subDay()->toDateString()])->save();
        $this->assertSame('licence', Sellers::whyNotPublish($owner['business']->fresh()));
        $this->assertNotNull($admin);
    }

    public function test_more_info_reject_suspend_and_restore_keep_their_reasons(): void
    {
        $owner = $this->seller();
        $business = $owner['business'];
        $userId = (string) $owner['user']->getKey();
        Sellers::save($business, $this->details(), $this->papers(), $userId);
        $profile = Sellers::submit($business, true, $userId);
        $this->signInAdmin(['super']);

        $decide = fn (string $decision, string $reason = 'ছবিটা ঝাপসা') => $this->patch(route('admin.sellers.decide', $profile), ['decision' => $decision, 'reason' => $reason]);

        $decide('approve', '')->assertSessionHasErrors('reason');
        $decide('restore')->assertSessionHasErrors('reason');
        $decide('more_info')->assertSessionHasNoErrors();
        $this->assertSame([SellerProfile::MORE_INFO, 'ছবিটা ঝাপসা'], [$profile->refresh()->status, $profile->decision_reason]);
        $this->assertDatabaseHas('notifications', ['type' => 'seller.decision', 'user_id' => $userId]);

        Sellers::submit($business, true, $userId);
        $decide('approve', 'এবার ঠিক আছে')->assertSessionHasNoErrors();
        $this->assertTrue(Sellers::canPublish($business->fresh()));

        $decide('suspend', 'ক্রেতার অভিযোগ এসেছে')->assertSessionHasNoErrors();
        $this->assertSame('suspended', Sellers::whyNotPublish($business->fresh()));

        $decide('restore', 'অভিযোগ মিটেছে')->assertSessionHasNoErrors();
        $this->assertTrue(Sellers::canPublish($business->fresh()));

        $this->assertSame(['submitted', 'more_info', 'submitted', 'approve', 'suspend', 'restore'],
            SellerDecision::query()->where('subject_id', $profile->getKey())->orderBy('created_at')->orderBy('id')->pluck('action')->all());

        // The seller reads the reason, not the admin's name.
        $this->backAs($owner);
        $this->get(route('panel.seller.show'))->assertOk()->assertSee('অভিযোগ মিটেছে')->assertSee(__('sellers.history.by_us'));
    }

    public function test_changing_a_key_detail_after_approval_asks_for_a_new_check(): void
    {
        $owner = $this->seller();
        $admin = $this->signInAdmin();
        $this->approveSeller($owner['business'], $owner['user'], $admin);

        // The same details again change nothing.
        Sellers::save($owner['business'], $this->details(), [], null);
        $this->assertTrue(Sellers::canPublish($owner['business']->fresh()));

        $profile = Sellers::save($owner['business'], $this->details(['mobile' => '+8801812345678']), [], null);
        $this->assertSame(SellerProfile::SUBMITTED, $profile->status);
        $this->assertTrue($profile->is_recheck);
        $this->assertFalse(Sellers::canPublish($owner['business']->fresh()));

        Sellers::decide($profile, 'approve', 'নতুন নম্বর দেখা হয়েছে', (string) $admin->getKey());
        $this->assertTrue(Sellers::canPublish($owner['business']->fresh()));
    }

    public function test_nobody_decides_on_their_own_business(): void
    {
        $owner = $this->seller();
        Sellers::save($owner['business'], $this->details(), $this->papers(), null);
        $profile = Sellers::submit($owner['business'], true, null);

        $this->expectException(SellerException::class);
        Sellers::decide($profile, 'approve', 'নিজেরটা নিজে', (string) $owner['user']->getKey());
    }

    public function test_the_admin_sees_masked_numbers_and_the_same_nid_warning(): void
    {
        $first = $this->seller();
        Sellers::save($first['business'], $this->details(), $this->papers(), null);
        $second = $this->seller();
        Sellers::save($second['business'], $this->details(['full_name' => 'করিম']), $this->papers(), null);
        $profile = Sellers::for($second['business']);

        $this->signInAdmin(['operations']);
        $this->get(route('admin.sellers.index', ['status' => 'draft']))->assertOk()->assertSee('SL-');
        $this->get(route('admin.sellers.show', $profile))->assertOk()
            ->assertSee(__('sellers.other_owner'))
            ->assertDontSee('1234567890')->assertDontSee('১২৩৪৫৬৭৮৯০')
            ->assertDontSee('করিম');

        // Operations looks, verification decides.
        $this->patch(route('admin.sellers.decide', $profile), ['decision' => 'reject', 'reason' => 'কারণ লেখা'])->assertForbidden();
        $this->get(route('admin.sellers.paper', [$profile, $profile->papers()->firstOrFail()]))->assertForbidden();
    }

    public function test_full_numbers_need_a_reason_and_a_code_and_are_audited(): void
    {
        $owner = $this->seller();
        Sellers::save($owner['business'], $this->details(), $this->papers(), null);
        $profile = Sellers::for($owner['business']);

        $admin = $this->signInAdmin(['verification']);
        $secret = Totp::newSecret();
        AdminMfa::query()->create(['user_id' => $admin->getKey(), 'secret' => $secret, 'confirmed_at' => now()]);

        $this->post(route('admin.sellers.reveal', $profile), ['reveal_reason' => 'নম্বর মিলিয়ে দেখব', 'code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('admin.sellers.reveal', $profile), ['reveal_reason' => 'নম্বর মিলিয়ে দেখব', 'code' => Totp::code($secret, Totp::step())])
            ->assertOk()->assertSee('১২৩৪৫৬৭৮৯০');
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.seller.revealed']);

        $paper = $profile->papers()->firstOrFail();
        $this->get(route('admin.sellers.paper', [$profile, $paper]))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.seller.paper_viewed']);
    }

    public function test_another_business_never_opens_the_papers(): void
    {
        $first = $this->seller();
        Sellers::save($first['business'], $this->details(), $this->papers(), null);
        $paper = SellerPaper::query()->firstOrFail();

        $this->seller();
        $this->get(route('panel.seller.paper', $paper))->assertNotFound();
    }

    public function test_staff_look_but_do_not_change_or_open_the_nid(): void
    {
        $owner = $this->seller();
        Sellers::save($owner['business'], $this->details(), $this->papers(), null);

        $this->signInStaff($owner['business'], 'manager');
        $this->get(route('panel.seller.show'))->assertOk()->assertDontSee('রহিম উদ্দিন');
        $this->get(route('panel.seller.edit'))->assertForbidden();
        $this->get(route('panel.seller.paper', SellerPaper::query()->firstOrFail()))->assertForbidden();
    }

    public function test_the_pages_need_the_module(): void
    {
        $this->signInOwner();

        $this->get(route('panel.seller.show'))->assertRedirect(route('panel.home'));
    }
}
