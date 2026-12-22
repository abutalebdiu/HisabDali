<?php

namespace App\Modules\AiDrafts\Tests;

use App\Models\Business;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Support\AiGateway;
use App\Modules\Ai\Support\AiProvider;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\Ai\Support\HttpProvider;
use App\Modules\Ai\Tests\AiTestSetup;
use App\Modules\AiDrafts\Models\AiDraft;
use App\Modules\AiDrafts\Models\AiDraftPhoto;
use App\Modules\AiDrafts\Support\DraftPhotos;
use App\Modules\AiDrafts\Support\EntryDrafts;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Support\Stores;
use App\Modules\UnitConversions\Database\Seeders\UnitConversionSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * M36.03 entry draft from a photo, on the panel with the offline
 * FakeProvider: the photo is shrunk, encrypted and shown only to those who
 * may see it; the draft is matched and marked; nothing is posted before the
 * confirm, which needs a look when the paper's total is off or a bill like
 * it exists; the same photo is noticed; read again as another paper; the
 * clean-up; pictures never go to a provider that is not opened for them.
 * Written by hand (batch 11); not run in the build box (no vendor/).
 */
class PhotoDraftsTest extends TestCase
{
    use AiTestSetup;
    use RefreshDatabase;

    private Business $business;

    private User $user;

    private Party $party;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->aiSetUp();
        $this->seed([UnitSeeder::class, UnitConversionSeeder::class, ProductCategorySeeder::class]);

        ['user' => $this->user, 'business' => $this->business] = $this->signInOwner('farm');
        BusinessBooks::setUp($this->business);
        Stores::ensureDefault($this->business);
        $this->enableAi($this->business);
        $this->consentAi($this->user);

        $this->party = new Party(['name' => 'নমুনা কৃষি ভান্ডার']);
        $this->party->business_id = $this->business->id;
        $this->party->save();
        $this->party->roles()->create(['role_key' => 'supplier']);

        foreach (['ইউরিয়া সার', 'ডিএপি সার'] as $name) {
            (new Item)->forceFill([
                'business_id' => $this->business->id, 'item_type' => 'goods', 'name' => $name,
                'category_id' => ProductCategory::query()->value('id'), 'base_unit_id' => (string) Unit::query()->where('key', 'bag')->value('id'),
                'buy_price' => 1000, 'sell_price' => 1100, 'track_stock' => false, 'status' => Item::ACTIVE,
            ])->save();
        }
    }

    protected function tearDown(): void
    {
        $this->aiTearDown();
        parent::tearDown();
    }

    private function send(array $data = [], ?UploadedFile $file = null)
    {
        return $this->post(route('panel.ai_photos.store'), $data + [
            'photos' => [$file ?? UploadedFile::fake()->image('memo.jpg', 2600, 1300)], 'paper' => 'receipt', 'notice' => '1',
        ]);
    }

    private function draft(array $data = []): AiDraft
    {
        $this->send($data)->assertRedirect();

        return AiDraft::everywhere()->latest('created_at')->firstOrFail();
    }

    private function purchases(): int
    {
        return Voucher::withoutGlobalScope('business')->where('business_id', $this->business->id)->where('voucher_type', 'purchase')->count();
    }

    public function test_a_photo_becomes_a_matched_draft_and_is_kept_encrypted(): void
    {
        $this->get(route('panel.ai_photos.create'))->assertOk()->assertSee(__('ai_photos.notice'));
        $draft = $this->draft();

        $this->assertSame('photo', $draft->input_mode);
        $this->assertSame('receipt', $draft->paper_kind);
        $this->assertNotNull($draft->notice_at);
        $this->assertSame(AiDraft::DRAFTED, $draft->status);
        $this->assertSame('purchase', $draft->draft_kind);
        $values = $draft->draft['values'];
        $this->assertSame((string) $this->party->id, $values['party_id']);
        $this->assertCount(2, $values['lines']);
        $this->assertSame('1400.00', $values['lines'][0]['rate']);
        $this->assertSame(EntryDrafts::today($this->business)->toDateString(), $values['voucher_date']);
        $this->assertSame('partial', $values['payment_state']);
        $this->assertSame(0, $this->purchases());

        $photo = $draft->photos()->firstOrFail();
        $this->assertSame(2000, max($photo->width, $photo->height));
        $this->assertStringNotContainsString('JFIF', (string) Storage::disk('local')->get($photo->file_path), 'encrypted on the disk');
        $this->get(route('panel.ai_photos.photo', $photo))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('panel.ai_drafts.show', $draft))->assertOk()->assertSee(route('panel.ai_photos.photo', $photo), false);

        // The log holds no picture and no name.
        $call = AiCall::query()->where('feature', 'photo_draft')->firstOrFail();
        $this->assertStringNotContainsString('নমুনা কৃষি ভান্ডার', (string) $call->masked_output);
        $this->assertCount(1, FakeProvider::$calls[0]['opts']['pictures']);
    }

    public function test_confirm_posts_the_purchase_and_the_photo_goes_with_it(): void
    {
        $draft = $this->draft();
        $this->post(route('panel.ai_drafts.confirm', $draft), $draft->draft['values'] + ['checks_seen' => '1'])->assertSessionHas('success');

        $draft->refresh();
        $this->assertTrue($draft->isSaved());
        $photo = $draft->photos()->firstOrFail();
        $this->assertSame((string) $draft->voucher_id, (string) $photo->voucher_id);
        $this->assertCount(1, DraftPhotos::ofVoucher((string) $draft->voucher_id));

        // A manager who may open purchases sees it; the draft itself stays the maker's.
        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.ai_photos.photo', $photo))->assertOk();
        $this->get(route('panel.ai_drafts.show', $draft))->assertNotFound();
    }

    public function test_another_person_or_business_cannot_see_the_photo_of_a_draft(): void
    {
        $photo = $this->draft()->photos()->firstOrFail();

        $this->signInStaff($this->business, 'manager');
        $this->get(route('panel.ai_photos.photo', $photo))->assertNotFound();

        $this->signInOwner();
        $this->get(route('panel.ai_photos.photo', $photo))->assertNotFound();
    }

    public function test_a_total_that_is_off_needs_a_look(): void
    {
        $draft = $this->draft();
        $values = $draft->draft['values'];
        $values['lines'][0]['qty'] = '3';
        // Leave no other question open, so only the total stops the save.
        $draft->forceFill(['draft' => array_replace($draft->draft, ['fields' => []])])->save();

        $this->get(route('panel.ai_drafts.show', $draft))->assertOk();
        $this->post(route('panel.ai_drafts.confirm', $draft), $values)->assertSessionHas('error', __('ai_drafts.messages.checks_needed'));
        $this->assertSame(0, $this->purchases());
        $this->post(route('panel.ai_drafts.confirm', $draft), $values + ['checks_seen' => '1'])->assertSessionHas('success');
    }

    public function test_the_same_photo_and_a_bill_like_it_are_noticed(): void
    {
        $image = UploadedFile::fake()->image('a.jpg', 800, 600); // held here: its temporary file goes away with it
        $bytes = (string) file_get_contents($image->getRealPath());
        $file = fn () => UploadedFile::fake()->createWithContent('a.jpg', $bytes);

        $this->send([], $file())->assertRedirect();
        $first = AiDraft::everywhere()->firstOrFail();
        $this->send([], $file())->assertSessionHas('error', __('ai_photos.messages.photo_same'));
        $this->assertSame(1, AiDraft::everywhere()->count());
        $this->assertCount(1, FakeProvider::$calls, 'nothing was sent the second time');

        $this->post(route('panel.ai_drafts.confirm', $first), $first->draft['values'] + ['checks_seen' => '1'])->assertSessionHas('success');
        $this->send(['same_is_fine' => '1'], $file())->assertRedirect();
        $second = AiDraft::everywhere()->where('status', AiDraft::DRAFTED)->firstOrFail();
        $this->get(route('panel.ai_drafts.show', $second))->assertOk()->assertSee(__('ai_photos.similar'));
    }

    public function test_read_again_as_a_challan_asks_for_the_rates(): void
    {
        $draft = $this->draft();
        $this->post(route('panel.ai_photos.again', $draft), ['paper' => 'challan'])->assertRedirect();

        $this->assertSame('superseded', $draft->refresh()->discard_reason);
        $new = AiDraft::everywhere()->where('status', AiDraft::DRAFTED)->firstOrFail();
        $this->assertSame('challan', $new->paper_kind);
        $this->assertSame('challan_no_price', $new->draft['fields']['lines.0.rate']['reason']);
        $this->assertSame('none', $new->draft['values']['payment_state']);
        $this->assertSame(1, $new->photos()->count());
    }

    public function test_the_notice_a_real_picture_and_the_kind_of_paper_are_needed(): void
    {
        $this->send(['notice' => null])->assertSessionHasErrors('notice');
        $this->send(['paper' => 'letter'])->assertSessionHasErrors('paper');
        $this->send(['photos' => [UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->send(['photos' => array_map(fn ($i) => UploadedFile::fake()->image("$i.jpg"), range(1, 4))])->assertSessionHasErrors('photos');
        $this->assertCount(0, FakeProvider::$calls);
    }

    public function test_pictures_go_only_to_a_provider_opened_for_them(): void
    {
        // An adapter that reads words only.
        AiGateway::useProvider(new class implements AiProvider
        {
            public function complete(array $messages, array $opts): array
            {
                throw new \RuntimeException('must not be called');
            }
        });
        $this->send()->assertSessionHas('error', __('ai_photos.messages.photo_off'));

        // The HTTP adapter, without and with the server switch.
        Http::fake(['*' => Http::response(['text' => json_encode(FakeProvider::photoDraft(['paper' => 'receipt', 'allowed_kinds' => ['purchase'], 'today' => now()->toDateString()]))])]);
        config(['hisabdali.ai.http' => ['url' => 'https://ai.test/v1', 'key' => 'k', 'model' => 'm', 'pictures' => false, 'picture_model' => null]]);
        AiGateway::useProvider(new HttpProvider);
        $this->send()->assertSessionHas('error', __('ai_photos.messages.photo_off'));
        Http::assertNothingSent();

        config(['hisabdali.ai.http.pictures' => true]);
        $this->send()->assertRedirect();
        Http::assertSent(fn ($r) => str_starts_with($r['messages'][1]['content'][1]['image_url']['url'], 'data:image/jpeg;base64,'));
        $this->assertSame(1, AiDraft::everywhere()->count());
    }

    public function test_the_switch_of_the_feature_stops_it_and_old_saved_settings_do_not(): void
    {
        AiSettings::fake(['features' => ['entry_draft' => true]]);
        $this->assertTrue(AiSettings::featureEnabled('photo_draft'), 'saved before the feature existed');

        AiSettings::fake(['features' => ['entry_draft' => true, 'photo_draft' => false]]);
        $this->send()->assertSessionHas('error', __('ai_photos.messages.photo_off'));
    }

    public function test_photos_of_drafts_nobody_saved_are_deleted(): void
    {
        $draft = $this->draft();
        $photo = $draft->photos()->firstOrFail();
        EntryDrafts::discard($draft, 'changed_mind', $this->user);

        $this->assertSame(0, DraftPhotos::purge(), 'not yet');
        $this->travel(8)->days();
        $this->assertSame(1, DraftPhotos::purge());
        $this->assertNotNull(AiDraftPhoto::everywhere()->findOrFail($photo->id)->purged_at);
        Storage::disk('local')->assertMissing($photo->file_path);
        $this->get(route('panel.ai_photos.photo', $photo))->assertNotFound();
    }
}
