<?php

namespace App\Modules\Complaints\Tests;

use App\Models\User;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Support\ComplaintPhotos;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\ShopOrders\Tests\ShopOrderTestSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** The shop of ShopOrderTestSetup, one buyer with an account and short ways to a complaint. Added by hand (batch 15). */
trait ComplaintTestSetup
{
    use ShopOrderTestSetup {
        setUp as setUpShop;
        tearDown as tearDownShop;
    }

    private User $buyer;

    protected function setUp(): void
    {
        $this->setUpShop();
        ComplaintSettings::fake();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        $this->buyer = User::factory()->create(['district' => null, 'upazila' => null, 'mobile' => '01755667788']);
    }

    protected function tearDown(): void
    {
        ComplaintSettings::fake(null);
        $this->travelBack();
        $this->tearDownShop();
    }

    /** One kilo ordered by the buyer, not answered by the seller yet. */
    private function bought(): SellerOrder
    {
        $this->asBuyer($this->buyer);
        $this->add('1');

        return $this->place(160)->parts()->sole();
    }

    /** @param array<string, mixed> $over */
    private function complainAbout(SellerOrder $part, array $over = [])
    {
        return $this->post(route('shop.order.complaint', [$part->shopOrder->number, $part->number]), array_replace(['kind' => 'wrong', 'body' => 'মসুর চেয়ে খেসারি পেয়েছি'], $over));
    }

    private function complaint(array $over = []): Complaint
    {
        $this->complainAbout($this->bought(), $over)->assertSessionHasNoErrors()->assertRedirect();

        return Complaint::query()->orderByDesc('number')->firstOrFail();
    }

    private function picture(string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 400, 300);
    }

    private function files(): int
    {
        return count(ComplaintPhotos::disk()->allFiles('platform/complaints'));
    }

    private function heard(string $userId, string $type): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }
}
