<?php

namespace App\Modules\ShopChats\Tests;

use App\Models\User;
use App\Modules\Sellers\Support\SellerStores;
use App\Modules\ShopChats\Models\ShopChat;
use App\Modules\ShopChats\Support\ChatPhotos;
use App\Modules\ShopChats\Support\ChatSettings;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** The shop of ShopOrderTestSetup, a buyer with an account, and short ways to a talk. Added by hand (batch 17). */
trait ShopChatTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private User $buyer;

    protected function setUp(): void
    {
        $this->setUpShop();
        ChatSettings::fake();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        SellerStores::save($this->business, ['is_published' => true, 'name' => 'রহিমের দোকান', 'slug' => 'rahim-shop', 'district' => 'dhaka', 'upazila' => null, 'show_phone' => false, 'has_pickup' => true], [], []);
        $this->buyer = User::factory()->create(['name' => 'করিম মিয়া', 'district' => null, 'upazila' => null, 'mobile' => '+8801755667788']);
    }

    protected function tearDown(): void
    {
        ChatSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** @param array<string, mixed> $over */
    private function begin(string $body = 'এই ডাল কি নতুন?', array $over = []): TestResponse
    {
        return $this->post(route('account.chats.store'), $over + ['listing' => $this->listing->slug, 'body' => $body]);
    }

    private function talk(string $body = 'এই ডাল কি নতুন?'): ShopChat
    {
        $this->asBuyer($this->buyer);
        $this->begin($body)->assertSessionHasNoErrors()->assertRedirect();

        return ShopChat::query()->sole();
    }

    private function picture(): UploadedFile
    {
        return UploadedFile::fake()->image('photo.jpg', 400, 300);
    }

    private function files(): int
    {
        return count(ChatPhotos::disk()->allFiles('platform/shop_chats'));
    }

    private function heard(User $user, string $type): int
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->count();
    }
}
