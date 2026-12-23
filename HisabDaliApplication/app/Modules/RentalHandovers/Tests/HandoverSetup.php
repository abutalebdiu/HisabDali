<?php

namespace App\Modules\RentalHandovers\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\User;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Support\Handovers;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\Bookings;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\Vehicles\Support\Vehicles;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** M39.02 A business with a car that is booked for a day, for the tests of handing over. Added by hand (batch 24). */
trait HandoverSetup
{
    protected User $owner;

    protected Business $business;

    protected Asset $car;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $this->seed(EntityTypeSeeder::class);
        Storage::fake((string) SellerSettings::get('paper_disk'));
        $this->clock('2026-12-24 08:00');
        ['user' => $this->owner, 'business' => $this->business] = $this->signInOwner('transport');
        $this->switchOn($this->business);
        $this->car = $this->vehicle('ঢাকা মেট্রো গ ১২-৩৪৫৬');
    }

    protected function clock(string $dhaka): void
    {
        $this->travelTo(CarbonImmutable::parse($dhaka, 'Asia/Dhaka')->utc());
    }

    protected function switchOn(Business $business): void
    {
        foreach (['M37', 'M39'] as $module) {
            DB::table('business_modules')->where('business_id', $business->getKey())->where('module', $module)->exists()
                ? DB::table('business_modules')->where('business_id', $business->getKey())->where('module', $module)->update(['enabled' => true])
                : DB::table('business_modules')->insert(['id' => (string) Str::uuid(), 'business_id' => $business->getKey(), 'module' => $module, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->freshAccess();
        $this->openBusinessAs(User::query()->findOrFail($business->owner_id), $business);
    }

    protected function vehicle(string $reg, string $fuel = 'octane', ?Business $business = null): Asset
    {
        return Vehicles::save($business ?? $this->business, null, ['name' => $reg, 'ownership' => 'own', 'vehicle_kind' => 'car', 'reg_no' => $reg, 'fuel' => $fuel]);
    }

    /** A booking of one day, 9 in the morning to 9 in the morning. @param array<string, mixed> $more */
    protected function booking(array $more = [], ?Asset $car = null, ?Business $business = null): Rental
    {
        $dhaka = fn (string $at) => CarbonImmutable::parse($at, 'Asia/Dhaka')->utc();

        return Bookings::make($business ?? $this->business, $more + ['asset_id' => (string) ($car ?? $this->car)->getKey(), 'from_at' => $dhaka('2026-12-24 09:00'), 'to_at' => $dhaka('2026-12-25 09:00'), 'unit' => 'day', 'units' => 1, 'rate_paisa' => 500000,
            'km_included' => 100, 'extra_km_paisa' => 2000, 'extra_hour_paisa' => 30000, 'with_driver' => false, 'papers_seen' => true, 'fuel_by' => 'customer', 'name' => 'Karim Customer', 'mobile' => '+8801711000009', 'same_person' => true, 'key' => (string) Str::uuid()], (string) $this->owner->getKey());
    }

    /** What the form sends; things all fine but for those named. @param array<string, mixed> $more @param array<string, string> $things */
    protected function form(string $at, ?string $km, ?int $fuel, array $things = [], array $more = []): array
    {
        $sent = collect(HandoverSettings::list($this->business->fresh()))->mapWithKeys(fn ($t) => [$t['key'] => ['state' => $things[$t['key']] ?? 'ok', 'note' => '']])->all();

        return $more + ['at' => str_replace(' ', 'T', $at), 'km' => $km, 'fuel' => $fuel === null ? '' : (string) $fuel, 'things' => $sent, 'giver' => 'Owner Rahim', 'taker' => 'Karim Customer', 'key' => (string) Str::uuid()];
    }

    protected function give(Rental $rental, array $form): RentalHandover
    {
        $this->post(route('panel.rental_handovers.out.store', $rental), $form)->assertRedirect()->assertSessionHasNoErrors();

        return $this->side($rental, 'out');
    }

    protected function takeBack(Rental $rental, array $form): RentalHandover
    {
        $this->post(route('panel.rental_handovers.back.store', $rental), $form)->assertRedirect()->assertSessionHasNoErrors();

        return $this->side($rental, 'back');
    }

    protected function side(Rental $rental, string $side): RentalHandover
    {
        return Handovers::of($rental)[$side];
    }

    /** A photo with a word hidden in the file, as phones hide the place. */
    protected function photo(string $name = 'car.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor(900, 600);
        imagefilledrectangle($image, 100, 100, 700, 400, imagecolorallocate($image, random_int(60, 250), 90, 30));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $hidden = "Exif\0\0GPS-23.8103-90.4125";

        return UploadedFile::fake()->createWithContent($name, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($hidden) + 2).$hidden.substr($jpeg, 2));
    }

    protected function asStaff(string $role): User
    {
        return $this->signInStaff($this->business, $role);
    }
}
