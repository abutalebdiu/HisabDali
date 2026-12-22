<?php

namespace App\Modules\ShopReviews\Tests;

use App\Models\User;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use App\Modules\ShopReviews\Models\ShopReview;
use App\Modules\ShopReviews\Support\ReviewPhotos;
use App\Modules\ShopReviews\Support\ReviewSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** The shop of ShopOrderTestSetup, a buyer with an account who got one kilo, and short ways to a review. Added by hand (batch 17). */
trait ReviewTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private User $buyer;

    protected function setUp(): void
    {
        $this->setUpShop();
        ReviewSettings::fake();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        Cache::flush();
        $this->buyer = User::factory()->create(['district' => null, 'upazila' => null, 'mobile' => '01755667788']);
    }

    protected function tearDown(): void
    {
        ReviewSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** One kilo in the buyer's hands; null = a visitor. */
    private function got(?User $buyer = null, array $form = []): SellerOrder
    {
        $buyer === null ? $this->visitor() : $this->asBuyer($buyer);
        $part = $this->sent($form, 1);

        return SellerOrders::delivered($this->business, $part, $this->cash, $this->ownerId)->refresh();
    }

    /** @param array<string, mixed> $over */
    private function review(SellerOrder $part, array $over = []): TestResponse
    {
        return $this->post(route('shop.order.review.save', [$part->shopOrder->number, $part->number, $part->lines->first()->id]), array_replace(['stars' => '৪', 'body' => 'ডালটা পরিষ্কার, ওজনও ঠিক ছিল'], $over));
    }

    private function reviewed(array $over = [], ?SellerOrder $part = null): ShopReview
    {
        $part ??= $this->got($this->buyer);
        $this->review($part, $over)->assertSessionHasNoErrors()->assertRedirect();

        return ShopReview::query()->where('seller_order_id', $part->id)->sole();
    }

    /** Another buyer's review of the same product. */
    private function another(int $stars): ShopReview
    {
        return $this->reviewed(['stars' => $stars, 'body' => null], $this->got(User::factory()->create()));
    }

    private function picture(string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 900, 700);
    }

    private function files(): int
    {
        return count(ReviewPhotos::disk()->allFiles('platform/reviews'));
    }

    private function heard(string $userId, string $type): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }
}
