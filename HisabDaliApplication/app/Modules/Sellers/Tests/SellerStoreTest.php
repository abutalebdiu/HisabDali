<?php

namespace App\Modules\Sellers\Tests;

use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerStores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M15.03 The store page: its form, and what a visitor sees. Added by hand (batch 10). */
class SellerStoreTest extends TestCase
{
    use RefreshDatabase;
    use SellerTestSetup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
    }

    private function form(array $over = []): array
    {
        return array_replace([
            'name' => 'রহিমের খামার', 'slug' => 'rahim-farm', 'about' => 'দেশি মুরগি আর ডিম', 'district' => 'dhaka', 'upazila' => 'সাভার',
            'open_days' => ['sat', 'sun'], 'opens_at' => '০৯:০০', 'closes_at' => '20:00', 'has_pickup' => '1',
        ], $over);
    }

    public function test_it_is_saved_before_verification_but_cannot_go_live(): void
    {
        $this->seller();

        $this->get(route('panel.seller_store.edit'))->assertOk();
        $this->put(route('panel.seller_store.update'), $this->form(['is_published' => '1']))->assertSessionHasErrors('is_published');
        $this->put(route('panel.seller_store.update'), $this->form())->assertSessionHasNoErrors();

        $store = SellerStore::query()->firstOrFail();
        $this->assertSame('09:00', substr((string) $store->opens_at, 0, 5));
        $this->get(route('shop.store', 'rahim-farm'))->assertNotFound();
    }

    public function test_a_verified_store_is_public_until_the_seller_is_suspended(): void
    {
        $owner = $this->seller();
        $admin = $this->signInAdmin();
        $profile = $this->approveSeller($owner['business'], $owner['user'], $admin);
        $this->approvedLicence($owner['business'], $admin, ['number' => 'TRAD-998877']);

        $this->backAs($owner);
        $this->put(route('panel.seller_store.update'), $this->form(['is_published' => '1', 'logo' => UploadedFile::fake()->image('logo.png', 900, 900)]))->assertSessionHasNoErrors();

        $this->get(route('shop.store', 'rahim-farm'))->assertOk()
            ->assertSee('রহিমের খামার')
            ->assertSee(__('seller_store.public.verified'))
            ->assertSee(__('seller_store.public.no_products'))
            ->assertSee('সাভার')
            // Never the licence's full number, the NID or the owner's mobile.
            ->assertDontSee('TRAD-998877')->assertDontSee('TRAD-৯৯৮৮৭৭')
            ->assertDontSee('1234567890')->assertDontSee('01712345678')->assertDontSee('০১৭১২৩৪৫৬৭৮');
        $this->get(route('shop.store_image', ['rahim-farm', 'logo']))->assertOk();
        $this->get(route('shop.store_image', ['rahim-farm', 'cover']))->assertNotFound();

        Sellers::decide($profile, 'suspend', 'অভিযোগ এসেছে', (string) $admin->getKey());
        $this->get(route('shop.store', 'rahim-farm'))->assertNotFound();
        $this->get(route('shop.store_image', ['rahim-farm', 'logo']))->assertNotFound();
    }

    /** Batch 25: a phone keeps the picture as the chip saw it and only notes how it was held; drawing it again lost that note. */
    public function test_a_phone_picture_is_turned_upright_before_it_is_drawn_again(): void
    {
        $image = imagecreatetruecolor(90, 60);
        imagefill($image, 0, 0, imagecolorallocate($image, 0, 0, 255));
        ob_start();
        imagejpeg($image, null, 95);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, 6, 0).pack('V', 0);
        $held = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $this->assertSame([60, 90], array_slice(getimagesizefromstring((string) SellerStores::redraw($held, 400)), 0, 2));
        $this->assertSame([90, 60], array_slice(getimagesizefromstring((string) SellerStores::redraw($jpeg, 400)), 0, 2));
        $this->assertNull(SellerStores::redraw('not a picture', 400));
    }

    public function test_the_address_is_checked_and_belongs_to_one_store(): void
    {
        $this->seller();
        $this->put(route('panel.seller_store.update'), $this->form())->assertSessionHasNoErrors();
        // Saving again keeps its own address.
        $this->put(route('panel.seller_store.update'), $this->form(['name' => 'নতুন নাম']))->assertSessionHasNoErrors();
        $this->put(route('panel.seller_store.update'), $this->form(['slug' => 'admin']))->assertSessionHasErrors('slug');
        $this->put(route('panel.seller_store.update'), $this->form(['slug' => 'রহিম']))->assertSessionHasErrors('slug');
        $this->put(route('panel.seller_store.update'), $this->form(['closes_at' => '09:00']))->assertSessionHasErrors('closes_at');
        $this->put(route('panel.seller_store.update'), $this->form(['show_phone' => '1']))->assertSessionHasErrors('phone');

        $this->seller();
        $this->put(route('panel.seller_store.update'), $this->form())->assertSessionHasErrors('slug');
    }
}
