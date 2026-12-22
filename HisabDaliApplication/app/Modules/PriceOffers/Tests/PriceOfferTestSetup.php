<?php

namespace App\Modules\PriceOffers\Tests;

use App\Models\User;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\PriceOffers\Models\PriceOffer;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\PriceOffers\Support\PriceTalks;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** The lentils of ShopOrderTestSetup at ৳110 a kg, whose price can be talked about from 10 kg, and a buyer with an account. Added by hand (batch 17). */
trait PriceOfferTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private User $buyer;

    private string $variantId;

    protected function setUp(): void
    {
        $this->setUpShop();
        PriceOfferSettings::fake();
        ChatSettings::fake();
        $this->variantId = (string) $this->listing->variants()->value('id');
        $this->talk();
        $this->buyer = User::factory()->create(['name' => 'করিম মিয়া', 'district' => null, 'upazila' => null, 'mobile' => '+8801755667788']);
    }

    protected function tearDown(): void
    {
        PriceOfferSettings::fake(null);
        ChatSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    private function talk(?string $lowest = null, bool $auto = false, bool $on = true): void
    {
        PriceTalks::save($this->business, $this->listing->load('variants.item'), [$this->variantId => ['is_on' => $on, 'min_qty' => '10', 'lowest' => $lowest, 'auto_accept' => $auto]], $this->ownerId);
    }

    /** @param array<string, mixed> $over */
    private function ask(string $rate = '৯০', string $qty = '২০', array $over = []): TestResponse
    {
        return $this->post(route('shop.offer.store', $this->listing->slug), $over + ['variant' => $this->variantId, 'qty' => $qty, 'rate' => $rate, 'district' => 'dhaka', 'note' => 'হোটেলের জন্য']);
    }

    /** The buyer asks 20 kg at this price. */
    private function offer(string $rate = '90'): PriceOffer
    {
        $this->asBuyer($this->buyer);
        $this->ask($rate)->assertSessionHasNoErrors()->assertRedirect();

        return PriceOffer::query()->orderByDesc('number')->firstOrFail();
    }

    /** @return array<string, array<string, mixed>> the form's lines, the same figures for each line */
    private function figures(PriceOffer $offer, string $rate, string $qty = '20', array $over = []): array
    {
        return $offer->lines()->get()->mapWithKeys(fn ($l) => [(string) $l->id => $over + ['give' => '1', 'qty' => $qty, 'rate' => $rate]])->all();
    }

    private function heard(User $user, string $type): int
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->count();
    }

    private function other(): OnlineListing
    {
        return $this->makeListing($this->makeItem('মুগ ডাল'));
    }
}
