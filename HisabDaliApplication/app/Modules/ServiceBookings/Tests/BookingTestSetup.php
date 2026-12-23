<?php

namespace App\Modules\ServiceBookings\Tests;

use App\Models\User;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\ServiceBookings\Models\ServiceBooking;
use App\Modules\ServiceBookings\Support\Bookings;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\ServiceSettings;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Tests\ProviderTestSetup;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A service with two options, two providers in Savar (কুল কেয়ার ৳500/৳800, ঠান্ডা ঘর ৳600/৳900) and a buyer. The clock stands at Sunday
 * 27 December 2026, 8 in the morning in Bangladesh (ProviderTestSetup). Added by hand (batch 22).
 */
trait BookingTestSetup
{
    use ProviderTestSetup;

    private ServiceItem $item;

    private Provider $cool;

    private Provider $cold;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake((string) SellerSettings::get('paper_disk'));
        $this->startProviderClock();
        $this->item = $this->serviceItem();
        $this->cool = $this->provider([[$this->item, [500, 800]]], ['name' => 'কুল কেয়ার']);
        $this->cold = $this->provider([[$this->item, [600, 900]]], ['name' => 'ঠান্ডা ঘর']);
        $this->buyer = User::factory()->create(['name' => 'মো. করিম উদ্দিন', 'mobile' => '+8801755667788', 'district' => 'dhaka', 'upazila' => 'সাভার']);
    }

    protected function tearDown(): void
    {
        $this->stopProviderClock();
        parent::tearDown();
    }

    /** @param array<string, mixed> $over @return array<string, mixed> what the form sends */
    private function fields(array $over = []): array
    {
        return array_replace([
            'option' => (string) $this->item->options[0]->getKey(), 'quantity' => '1', 'district' => 'dhaka', 'upazila' => 'সাভার', 'address' => 'বাড়ি ১২, কলেজ রোড, ৩ তলা', 'day' => '2026-12-28', 'slot' => '11-13',
            'provider' => $this->cool->slug, 'seen' => [$this->cool->slug => '50000-x-50000', $this->cold->slug => '60000-x-60000'], 'problem' => 'ঠান্ডা হয় না', 'name' => 'মো. করিম উদ্দিন', 'mobile' => '০১৭৫৫৬৬৭৭৮৮', 'payment' => 'cash', 'form_key' => (string) Str::uuid(),
        ], $over);
    }

    /** @param array<string, mixed> $over */
    private function send(array $over = []): TestResponse
    {
        return $this->post(route('services.book.store', $this->item->slug), $this->fields($over));
    }

    /** A booking of the buyer, made without the pages. @param array<string, mixed> $over */
    private function booking(array $over = [], ?User $user = null): ServiceBooking
    {
        $data = $this->fields($over);
        $data['seen'] = null;

        return Bookings::place($user ?? $this->buyer, $this->item, ['quantity' => (int) $data['quantity']] + $data)->refresh();
    }

    private function asBuyer(?User $user = null): static
    {
        $this->freshAccess();

        return $this->actingAs($user ?? $this->buyer, 'web');
    }

    private function asProvider(?Provider $p = null): User
    {
        $p ??= $this->cool;
        $owner = $p->business->owner;
        $this->freshAccess();
        $this->actingAs($owner, 'web')->withSession([CurrentBusiness::SESSION_KEY => $p->business_id]);

        return $owner;
    }

    private function heard(User $user, string $type): int
    {
        return DB::table('notifications')->where('user_id', $user->getKey())->where('type', $type)->where('channel', 'in_app')->count();
    }

    private function picture(): UploadedFile
    {
        return UploadedFile::fake()->image('ac.jpg', 900, 600);
    }

    /** @param array<string, mixed> $values */
    private function rules(array $values): void
    {
        ServiceSettings::fake($values);
    }
}
