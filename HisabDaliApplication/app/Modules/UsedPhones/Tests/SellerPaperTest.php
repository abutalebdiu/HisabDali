<?php

namespace App\Modules\UsedPhones\Tests;

use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\Home\Tests\Ids;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\UsedPhones\Models\UsedPhone;
use App\Modules\UsedPhones\Models\UsedPhonePaper;
use App\Modules\UsedPhones\Support\SellerPapers;
use App\Modules\UsedPhones\Support\UsedBook;
use App\Modules\UsedPhones\Support\UsedSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M63.04 The proof of who sold a used phone: only when the shop wants it and the seller was told, hidden, looked at by the right people only, and gone in time. Added by hand (batch 38). */
class SellerPaperTest extends TestCase
{
    use PhoneShopSetup;
    use RefreshDatabase;

    private const NID = '1987654321';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPhones();
        Storage::fake((string) SellerSettings::get('paper_disk'));
    }

    private function files(): array
    {
        return SellerStores::disk()->allFiles('businesses/'.$this->shop->getKey().'/used_phones');
    }

    private function send(array $more = []): TestResponse
    {
        return $this->from(route('panel.used_phones.create'))->post(route('panel.used_phones.store'), $this->used(11, $more + ['nid' => '১৯৮৭ ৬৫৪ ৩২১', 'photo' => UploadedFile::fake()->image('nid.jpg', 600, 400), 'told' => '1']));
    }

    public function test_nothing_is_kept_until_the_shop_says_yes(): void
    {
        $this->assertNull(UsedSettings::of($this->shop)['ask_paper']);
        $this->send()->assertSessionHasNoErrors();
        $this->assertSame(0, UsedPhonePaper::query()->count());
        $this->assertSame([], $this->files());
        $this->put(route('panel.used_phones.settings.save'), ['ask_paper' => '0', 'back' => '1'])->assertRedirect();
        $this->clean($this->get(route('panel.used_phones.create')))->assertDontSee('name="nid"', false)->assertDontSee('রাখবেন?');
    }

    public function test_kept_hidden_and_shown_to_the_right_people_only(): void
    {
        $this->put(route('panel.used_phones.settings.save'), ['ask_paper' => '1', 'paper_months' => '১২'])->assertSessionHasNoErrors();
        $this->clean($this->get(route('panel.used_phones.create')))->assertSee('name="nid"', false);
        // Not told, not kept; the number does not come back in the form or lie in the session.
        $this->send(['told' => null])->assertSessionHasErrors('told');
        $this->assertStringNotContainsString(self::NID, json_encode(session()->all()));
        $this->assertSame([], $this->files());
        $this->assertSame(0, UsedPhone::query()->count());
        $this->send(['nid' => '123'])->assertSessionHasErrors('nid');

        $this->send()->assertSessionHasNoErrors()->assertRedirectContains('/used_phones/');
        $phone = UsedPhone::query()->firstOrFail();
        $raw = (array) DB::table('used_phone_papers')->first();
        $this->assertStringNotContainsString(self::NID, json_encode($raw));
        $this->assertSame('4321', $raw['nid_last4']);
        $this->assertCount(1, $this->files());
        $this->assertStringNotContainsString('JFIF', (string) SellerStores::disk()->get($this->files()[0]));

        $this->clean($this->get(route('panel.used_phones.papers', $phone)))->assertSee('৪৩২১')->assertDontSee('১৯৮৭৬৫৪৩২১')->assertSee('২৬-১২-২০২৭');
        $this->clean($this->post(route('panel.used_phones.papers.number', $phone)))->assertSee('১৯৮৭৬৫৪৩২১');
        $photo = $this->get(route('panel.used_phones.papers.photo', $phone))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', (string) $photo->headers->get('Cache-Control'));

        // Neither the pages of the phone, the paper to print nor the change log tell the number.
        foreach (['show', 'paper', 'edit'] as $page) {
            $this->get(route('panel.used_phones.'.$page, $phone))->assertOk()->assertDontSee('4321')->assertDontSee('৪৩২১');
        }

        $this->assertStringNotContainsString('4321', Ids::without(DB::table('audit_logs')->where('event', 'like', 'commerce.phone_shop.used_paper%')->get()->toJson()));
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'commerce.phone_shop.used_paper.seen')->count());

        $this->only(['commerce.phone_shop.used.view', 'commerce.phone_shop.used.manage']);
        $this->get(route('panel.used_phones.papers.photo', $phone))->assertForbidden();
        $this->post(route('panel.used_phones.papers.number', $phone))->assertForbidden();
        $this->get(route('panel.used_phones.show', $phone))->assertDontSee(route('panel.used_phones.papers', $phone), false);
    }

    public function test_gone_on_a_press_after_the_months_and_with_the_buying(): void
    {
        UsedSettings::save($this->shop, ['ask_paper' => true, 'paper_months' => 24]);
        $this->send()->assertSessionHasNoErrors()->assertRedirectContains('/used_phones/');
        $phone = UsedPhone::query()->firstOrFail();
        $this->delete(route('panel.used_phones.papers.clear', $phone))->assertSessionHasErrors('yes');
        $this->delete(route('panel.used_phones.papers.clear', $phone), ['yes' => '1'])->assertSessionHasNoErrors();
        $this->assertSame([0, []], [UsedPhonePaper::query()->count(), $this->files()]);

        $second = UsedBook::buy($this->shop, $this->used(12, ['nid' => self::NID, 'told' => true]), $this->by, UploadedFile::fake()->image('bill.jpg', 300, 300));
        $third = UsedBook::buy($this->shop, $this->used(13, ['nid' => self::NID, 'told' => true]), $this->by, UploadedFile::fake()->image('bill.jpg', 300, 300));
        $this->assertCount(2, $this->files());
        UsedBook::undo($this->shop, $third, 'ভুলে লেখা হয়েছিল', $this->by);
        $this->assertCount(1, $this->files());
        $this->clock('2028-12-25 05:00');
        $this->assertSame(0, SellerPapers::run());
        $this->clock('2028-12-26 05:00');
        $this->assertSame(1, SellerPapers::run());
        $this->assertSame([0, []], [UsedPhonePaper::query()->count(), $this->files()]);
        $this->assertNotNull($second->fresh());
    }
}
