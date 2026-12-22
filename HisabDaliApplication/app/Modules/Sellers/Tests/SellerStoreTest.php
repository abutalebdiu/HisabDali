<?php

namespace App\Modules\Sellers\Tests;

use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\Sellers;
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
            ->assertSee(__('seller_store.public.products_soon'))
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
