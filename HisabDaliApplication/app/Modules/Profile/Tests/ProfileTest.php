<?php

namespace App\Modules\Profile\Tests;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Locations\Tests\LocationTree;
use App\Modules\Profile\Models\UserPhoto;
use App\Modules\Profile\Support\ProfilePhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M01.03 Profile and address (SRS R1 Part 2a M01.03): own profile only,
 * lowest location kept with its full path label (AC-M01.03-01), the
 * 1-letter name refused (AC-M01.03-02), a new language used at once
 * (AC-M01.03-03), one audit event only when something changed (§9), the
 * 251-character address refused, photo replace and the nightly cleanup
 * (FR-M01.03-04), and the JSON API. Added by hand.
 */
class ProfileTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    private function signedIn(): User
    {
        $user = User::factory()->create(['name' => 'রহিম উদ্দিন', 'locale' => 'bn']);
        $this->actingAs($user);

        return $user;
    }

    public function test_signed_out_person_is_sent_to_log_in(): void
    {
        $this->get(route('account.profile.edit'))->assertRedirect(route('login'));
        $this->getJson(route('account.api.me'))->assertUnauthorized();
    }

    public function test_page_shows_the_own_profile_with_the_number_masked(): void
    {
        $user = $this->signedIn();

        $this->get(route('account.profile.edit'))
            ->assertOk()
            ->assertSee('রহিম উদ্দিন')
            ->assertDontSee($user->localMobile());
    }

    public function test_picking_a_village_keeps_the_village_and_returns_the_full_path(): void
    {
        $user = $this->signedIn();
        $tree = $this->locationTree();

        $this->put(route('account.profile.update'), [
            'name' => 'রহিম উদ্দিন',
            'locale' => 'bn',
            'location_district' => $tree['district']->id,
            'location_upazila' => $tree['savar']->id,
            'location_union' => $tree['union']->id,
            'location_village' => $tree['village']->id,
            'address_line' => 'উত্তর পাড়া, মসজিদের পাশে',
        ])->assertRedirect(route('account.profile.edit'))->assertSessionHas('status', 'প্রোফাইল সংরক্ষিত হয়েছে');

        $user->refresh();
        $this->assertSame('village', $user->location_level);
        $this->assertSame((string) $tree['village']->id, (string) $user->location_id);

        $json = $this->getJson(route('account.api.me'))->assertOk()->json();
        $this->assertSame('জামগড়া, আশুলিয়া, সাভার, ঢাকা', $json['location']['label_bn']);
        $this->assertSame('উত্তর পাড়া, মসজিদের পাশে', $json['address_line']);
        $this->assertStringStartsWith('•', $json['mobile_masked']);
    }

    public function test_a_village_from_another_union_is_refused(): void
    {
        $this->signedIn();
        $tree = $this->locationTree();

        $this->from(route('account.profile.edit'))->put(route('account.profile.update'), [
            'name' => 'রহিম উদ্দিন',
            'locale' => 'bn',
            'location_district' => $tree['district']->id,
            'location_upazila' => $tree['savar']->id,
            'location_union' => $tree['pourashava']->id,
            'location_village' => $tree['village']->id,
        ])->assertSessionHasErrors('location_village');
    }

    public function test_one_letter_name_and_long_address_are_refused_and_nothing_is_saved(): void
    {
        $user = $this->signedIn();

        $this->patchJson(route('account.api.me_update'), ['name' => 'র'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['fields' => ['name']]]);

        $this->patchJson(route('account.api.me_update'), ['address_line' => str_repeat('ক', 251)])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['fields' => ['address_line']]]);

        $this->assertSame('রহিম উদ্দিন', $user->fresh()->name);
    }

    public function test_saving_twice_writes_one_audit_event(): void
    {
        $user = $this->signedIn();

        $this->patchJson(route('account.api.me_update'), ['name' => 'রহিম উদ্দিন মিয়া'])->assertOk()->assertJsonPath('name', 'রহিম উদ্দিন মিয়া');
        $this->patchJson(route('account.api.me_update'), ['name' => 'রহিম উদ্দিন মিয়া'])->assertOk();

        $this->assertSame(1, AuditLog::query()->where('event', 'core.account.profile.updated')->where('subject_id', $user->getKey())->count());
    }

    public function test_switching_to_english_is_used_at_once(): void
    {
        $user = $this->signedIn();

        $this->put(route('account.profile.update'), ['name' => 'Rahim Uddin', 'locale' => 'en'])
            ->assertSessionHas('locale', 'en')
            ->assertSessionHas('status', 'Profile saved');

        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_bangla_digits_in_the_address_are_kept_as_typed(): void
    {
        $user = $this->signedIn();

        $this->patchJson(route('account.api.me_update'), ['address_line' => 'বাড়ি নং ১২/B'])->assertOk();

        $this->assertSame('বাড়ি নং ১২/B', $user->fresh()->address_line);
    }

    public function test_a_new_photo_replaces_the_old_one_and_the_old_file_goes_after_the_keep_days(): void
    {
        Storage::fake('local');
        $user = $this->signedIn();

        $this->post(route('account.profile.photo_store'), ['photo' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertRedirect();
        $first = UserPhoto::query()->where('user_id', $user->getKey())->firstOrFail();
        $this->assertSame(UserPhoto::ACTIVE, $first->status);

        $this->post(route('account.profile.photo_store'), ['photo' => UploadedFile::fake()->image('b.png', 300, 300)])->assertRedirect();
        $first->refresh();
        $this->assertSame(UserPhoto::REPLACED, $first->status);
        $this->assertNotSame((string) $first->id, (string) $user->fresh()->photo_attachment_id);

        $this->travel(31)->days();
        $this->assertSame(1, ProfilePhotos::purge());
        Storage::disk('local')->assertMissing($first->file_path);
        $this->assertNotNull($first->fresh()->purged_at);

        $this->get(route('account.profile.photo'))->assertOk();
    }

    public function test_a_photo_over_the_limit_is_refused_with_the_message(): void
    {
        Storage::fake('local');
        $this->signedIn();

        $this->from(route('account.profile.edit'))
            ->post(route('account.profile.photo_store'), ['photo' => UploadedFile::fake()->create('big.jpg', 10241, 'image/jpeg')])
            ->assertSessionHasErrors(['photo' => 'ছবিটি ১০ MB-এর বেশি। ছোট ছবি দিন।']);
    }

    public function test_api_upload_then_patch_puts_the_photo_on_the_profile(): void
    {
        Storage::fake('local');
        $user = $this->signedIn();

        $id = $this->post(route('account.api.photo'), ['photo' => UploadedFile::fake()->image('c.webp', 100, 100)], ['Accept' => 'application/json'])
            ->assertCreated()->json('attachment_id');

        $this->patchJson(route('account.api.me_update'), ['photo_attachment_id' => $id])->assertOk()->assertJsonPath('photo_attachment_id', $id);

        $other = User::factory()->create();
        $this->actingAs($other)->patchJson(route('account.api.me_update'), ['photo_attachment_id' => $id])->assertStatus(422);
        $this->assertNull($other->fresh()->photo_attachment_id);
        $this->assertSame($id, (string) $user->fresh()->photo_attachment_id);
    }
}
