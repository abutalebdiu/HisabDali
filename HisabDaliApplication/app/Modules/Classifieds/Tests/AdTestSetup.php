<?php

namespace App\Modules\Classifieds\Tests;

use App\Models\User;
use App\Modules\Categories\Database\Seeders\ProductCategorySeeder;
use App\Modules\Classifieds\Database\Seeders\AdCategorySeeder;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdModel;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\AdSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** A person of Savar with a proved mobile, the starting categories, real pictures, and short ways to a draft and to a sent ad. Added by hand (batch 19). */
trait AdTestSetup
{
    use RefreshDatabase;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake(config('filesystems.default'));
        Storage::fake('local');
        AdSettings::fake();
        $this->seed(ProductCategorySeeder::class);
        $this->seed(AdCategorySeeder::class);
        $this->person = $this->newPerson(['name' => 'রহিম মিয়া', 'mobile' => '+8801712345678']);
        $this->actingAs($this->person, 'web');
    }

    protected function tearDown(): void
    {
        AdSettings::fake(null);
        $this->travelBack();
        parent::tearDown();
    }

    /** @param array<string, mixed> $over */
    private function newPerson(array $over = []): User
    {
        return User::factory()->create($over + ['district' => 'dhaka', 'upazila' => 'সাভার']);
    }

    private function kind(string $key): AdCategory
    {
        return AdCategory::query()->where('key', $key)->firstOrFail();
    }

    private function brandOf(string $category, string $name): AdBrand
    {
        return AdBrand::query()->where('ad_category_id', $this->kind($category)->getKey())->where('name_en', $name)->firstOrFail();
    }

    private function modelOf(string $category, string $brand, string $name): AdModel
    {
        return AdModel::query()->where('ad_brand_id', $this->brandOf($category, $brand)->getKey())->where('name', $name)->firstOrFail();
    }

    /** A picture with something to see in it; the same seed gives the same picture. */
    private function picture(int $seed = 1, string $name = 'photo.jpg', int $width = 1200, int $height = 900): UploadedFile
    {
        return $this->file($this->scene($seed, $width, $height), $name);
    }

    private function file(string $bytes, string $name = 'photo.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function scene(int $seed, int $width, int $height, int $quality = 90, ?int $shownWidth = null): string
    {
        mt_srand($seed);
        $image = imagecreatetruecolor($width, $height);

        for ($i = 0; $i < 50; $i++) {
            imagefilledrectangle($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }

        if ($shownWidth !== null) {
            $image = imagescale($image, $shownWidth);
        }

        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    /** A draft with only its first words. */
    private function begin(string $title = 'Walton ফ্রিজ ২৫২ লিটার, ভালো আছে', ?string $category = null): Ad
    {
        $this->post(route('ads.store'), ['title' => $title, 'category' => $category === null ? null : $this->kind($category)->getKey()])->assertSessionHasNoErrors()->assertRedirect();

        return Ad::query()->where('user_id', auth()->id())->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** The whole form of a used fridge, as a browser sends it. @param array<string, mixed> $over @return array<string, mixed> */
    private function form(array $over = []): array
    {
        return array_replace([
            'do' => 'save', 'title' => 'Walton ফ্রিজ ২৫২ লিটার, ভালো আছে', 'category' => $this->kind('fridges')->getKey(), 'condition' => 'good', 'price' => '১৮,০০০', 'price_type' => 'total', 'negotiable' => '1',
            'brand' => $this->brandOf('fridges', 'Walton')->getKey(), 'brand_name' => '', 'model' => '', 'model_name' => '', 'details' => ['litres' => '২৫২', 'warranty' => 'none', 'used_for' => '২ বছর', 'problem' => ''],
            'description' => 'বাসা বদলের কারণে বিক্রি করছি। ঠান্ডা ঠিক আছে, কোনো সমস্যা নেই।', 'business' => '', 'district' => 'dhaka', 'upazila' => 'সাভার', 'area' => 'ব্যাংক কলোনি',
            'name' => 'রহিম মিয়া', 'mobile' => auth()->user()->localMobile(), 'contact' => 'phone_chat',
        ], $over);
    }

    /** @param array<string, mixed> $over */
    private function write(Ad $ad, array $over = []): TestResponse
    {
        return $this->post(route('ads.save', $ad), $this->form($over));
    }

    /** A finished draft with one picture. @param array<string, mixed> $over */
    private function finished(int $picture = 1, array $over = []): Ad
    {
        $ad = $this->begin();
        $this->write($ad, $over + ['photos' => [$this->picture($picture)]])->assertSessionHasNoErrors();

        return $ad->refresh();
    }

    private function sendIt(Ad $ad): TestResponse
    {
        return $this->post(route('ads.send', $ad), ['rules' => '1']);
    }

    /** An ad in review. @param array<string, mixed> $over */
    private function sentAd(int $picture = 1, array $over = []): Ad
    {
        $ad = $this->finished($picture, $over);
        $this->sendIt($ad)->assertSessionHasNoErrors()->assertRedirect(route('account.ads'));

        return $ad->refresh();
    }

    private function files(): int
    {
        return count(AdPhotos::disk()->allFiles('platform/ads'));
    }

    private function heard(string $userId, string $type): int
    {
        return DB::table('notifications')->where('user_id', $userId)->where('type', $type)->where('channel', 'in_app')->count();
    }

    private function signedOut(): void
    {
        auth('web')->logout();
        session()->flush();
        $this->freshAccess();
    }
}
