<?php

namespace App\Modules\ShopOrders\Tests;

use App\Models\User;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\OnlineStock\Support\OnlineStock;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\SellerOrders\Support\DeliveryRules;
use App\Modules\SellerOrders\Support\SellerOrders;
use App\Modules\SellerOrders\Tests\SellerOrderTestSetup;
use App\Modules\ShopOrders\Models\ShopOrder;
use App\Support\Access\CurrentBusiness;
use App\Support\Site\ShopBag;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** The seller of SellerOrderTestSetup with pickup on, and short ways to act as a visitor or a buyer in the shop. Added by hand (batch 13). */
trait ShopOrderTestSetup
{
    use SellerOrderTestSetup;

    /** The seller's first cash account. */
    private string $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSeller();
        $this->withPickup();
        $this->cash = (string) array_key_first(MoneyAccounts::options());
    }

    private function withPickup(): void
    {
        DeliveryRules::save($this->business, ['sends' => true, 'widest_scope' => 'country', 'ready_hours' => 12, 'pickup' => true, 'pickup_place' => 'কলেজ রোড, সাভার'], $this->ownerId);
    }

    /** Nobody signed in, no business open. */
    private function visitor(): void
    {
        auth('web')->logout();
        session()->forget(CurrentBusiness::SESSION_KEY);
        $this->freshAccess();
    }

    private function asBuyer(?User $user = null): User
    {
        $this->visitor();
        $user ??= User::factory()->create(['district' => null, 'upazila' => null]);
        $this->actingAs($user, 'web');

        return $user;
    }

    /** The seller at the panel again. */
    private function asSeller(): void
    {
        $this->backAs($this->owner);
    }

    /** @return array{0: int, 1: int} on hand and reserved, kg */
    private function stock(): array
    {
        $n = OnlineStock::of($this->business, (string) $this->item->id, (string) $this->store->id);

        return [intdiv($n['on_hand'], 1000), intdiv($n['reserved'], 1000)];
    }

    private function add(string $qty, ?OnlineListing $listing = null): TestResponse
    {
        return $this->post(route('shop.cart.add'), ['slug' => ($listing ?? $this->listing)->slug, 'qty' => $qty])->assertSessionHasNoErrors();
    }

    private function bagKey(?OnlineListing $listing = null): string
    {
        $listing ??= $this->listing;

        return ShopBag::key($listing->slug, (string) $listing->variants()->value('id'));
    }

    /** @param array<string, mixed> $over */
    private function form(int $totalTaka, array $over = []): array
    {
        return array_replace([
            'key' => (string) Str::uuid(), 'total' => $totalTaka * 100, 'name' => 'করিম মিয়া', 'mobile' => '০১৭১২-৩৪৫৬৭৮', 'district' => 'dhaka', 'thana' => 'ধামরাই',
            'address' => 'বাসা ৫, কলেজ রোড', 'note' => 'বিকালে দেবেন', 'payment' => 'cod',
        ], $over);
    }

    private function place(int $totalTaka, array $over = []): ShopOrder
    {
        $this->post(route('shop.checkout.store'), $this->form($totalTaka, $over))->assertSessionHasNoErrors();

        return ShopOrder::query()->orderByDesc('created_at')->orderByDesc('number')->firstOrFail();
    }

    /** One order of 5 kg (৳550 and ৳50 delivery) on its way to the buyer. */
    private function sent(array $over = [], int $kg = 5): SellerOrder
    {
        $this->add((string) $kg);
        $part = $this->place(110 * $kg + 50, $over)->parts()->sole();
        SellerOrders::accept($this->business, $part, $this->ownerId);
        SellerOrders::pack($this->business, $part, $this->ownerId);

        return SellerOrders::handOver($this->business, $part, ['carrier_kind' => 'own'], $this->ownerId);
    }
}
