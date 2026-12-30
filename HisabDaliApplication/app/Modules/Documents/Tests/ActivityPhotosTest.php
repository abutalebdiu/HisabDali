<?php

namespace App\Modules\Documents\Tests;

use App\Models\Activity;
use App\Models\Crop;
use App\Models\Document;
use App\Models\Operation;
use App\Modules\Assets\Database\Seeders\AssetTypeSeeder;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\CropCycles\Support\CropCycleService;
use App\Modules\Crops\Database\Seeders\CropSeeder;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\EntityTypes\Database\Seeders\EntityTypeSeeder;
use App\Modules\Sync\Support\SyncEntities;
use Carbon\CarbonImmutable;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * M41.02 Photos on field work: with a new entry and later, drawn again without what a camera hides in the file, at most five, seen
 * by who may see the entry and by nobody else, gone for good after the days of the thrown away papers. Added by hand (batch 50).
 */
class ActivityPhotosTest extends TestCase
{
    use RefreshDatabase;

    private array $owner;

    private Operation $cycle;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00:00', 'Asia/Dhaka'));
        $this->seed([UnitSeeder::class, EntityTypeSeeder::class, AssetTypeSeeder::class, CropSeeder::class]);
        $this->owner = $this->signInOwner('farm');
        $plot = AssetRegister::create('land', ['name' => 'উত্তরের জমি', 'ownership' => 'own', 'area_value' => 33, 'area_unit' => 'decimal'], [], $this->owner['business']);
        $this->cycle = CropCycleService::save($this->owner['business'], [
            'asset_id' => $plot->getKey(), 'crop_id' => (string) Crop::query()->where('key', 'potato')->value('id'), 'season_key' => 'rabi',
            'planned_start_on' => '2026-11-20', 'area_value' => '33', 'area_unit' => 'decimal',
        ], null, (string) $this->owner['user']->getKey());
    }

    private function picture(int $w = 60, int $h = 40): UploadedFile
    {
        return UploadedFile::fake()->image('IMG_'.$w.'.jpg', $w, $h);
    }

    private function record(array $photos, array $changes = []): TestResponse
    {
        return $this->post(route('panel.activities.store'), array_replace(['operation_id' => $this->cycle->getKey(), 'activity_type' => 'land_preparation', 'done_on' => '2026-11-20', 'photos' => $photos], $changes));
    }

    private function add(Activity $activity, array $photos): TestResponse
    {
        return $this->post(route('panel.record_photos.store', ['activity', $activity->getKey()]), ['photos' => $photos]);
    }

    private function one(): Activity
    {
        return Activity::query()->withoutGlobalScope('business')->latest('created_at')->firstOrFail();
    }

    private function photosOf(Activity $activity)
    {
        return Document::query()->withoutGlobalScope('business')->active()->where('documentable_type', 'activity')->where('documentable_id', $activity->getKey())->orderBy('created_at')->orderBy('id')->get();
    }

    public function test_photos_come_with_the_entry_smaller_and_without_what_the_camera_hides(): void
    {
        // A phone writes the place into the file: an EXIF block right after the first two bytes.
        $jpeg = $this->picture(2400, 1200)->getContent();
        $hidden = "Exif\0\0II*\0\x08\0\0\0\0\0GPS23.7104-90.4074";
        $path = tempnam(sys_get_temp_dir(), 'exif');
        file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($hidden) + 2).$hidden.substr($jpeg, 2));

        $this->record([new UploadedFile($path, 'করিম মাঠে.jpg', 'image/jpeg', null, true), $this->picture()])->assertSessionHasNoErrors()->assertRedirect();
        unlink($path);

        $activity = $this->one();
        $photos = $this->photosOf($activity);
        $this->assertCount(2, $photos);
        $kept = Storage::disk('local')->get($photos[0]->file_path);
        $this->assertStringNotContainsString('GPS23', $kept);
        $this->assertSame([1600, 800], array_slice(getimagesizefromstring($kept), 0, 2));
        $this->assertSame(['photo.jpg', 'photo', 'image/jpeg', strlen($kept), hash('sha256', $kept)],
            [$photos[0]->original_name, $photos[0]->kind, $photos[0]->mime, $photos[0]->size_bytes, $photos[0]->sha256]);
        $this->assertSame((int) $photos->sum('size_bytes'), DocumentStore::usedBytes($this->owner['business']), 'counted in the storage of the business');

        $this->get(route('panel.activities.show', $activity))->assertOk()->assertSee(route('panel.record_photos.show', $photos[0]))->assertSee(__('record_photos.titles.activity'));
        $this->get(route('panel.record_photos.show', $photos[0]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('panel.activities.index'))->assertOk()->assertSee('ছবি ২টা');
        $this->get(route('panel.crop_cycles.show', ['cycle' => $this->cycle, 'tab' => 'work']))->assertOk()->assertSee('ছবি ২টা');
    }

    public function test_what_is_no_picture_or_too_much_is_refused_and_nothing_is_written(): void
    {
        $this->record(array_map(fn (int $i) => $this->picture(50 + $i), range(1, 6)))->assertSessionHasErrors(['photos' => 'এখানে সর্বোচ্চ ৫টা ছবি রাখা যায়।']);
        $this->record([UploadedFile::fake()->create('bill.pdf', 10, 'application/pdf')])->assertSessionHasErrors(['photos.0' => __('record_photos.errors.kind')]);
        $this->record([UploadedFile::fake()->image('big.jpg')->size(10241)])->assertSessionHasErrors(['photos.0' => 'একটা ফাইল সর্বোচ্চ ১০ MB হতে পারে।']);
        $path = tempnam(sys_get_temp_dir(), 'half');
        file_put_contents($path, substr($this->picture()->getContent(), 0, 30));
        $this->record([new UploadedFile($path, 'half.jpg', 'image/jpeg', null, true)])->assertSessionHasErrors('photos');
        unlink($path);

        $this->assertSame(0, Activity::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());

        // A step that is refused later leaves no file behind either.
        $this->record([$this->picture()], ['cost' => '৫০০', 'pay' => '1', 'expense_account_id' => null, 'asset_id' => null, 'schedule_occurrence_id' => 'x'])->assertSessionHasErrors('schedule_occurrence_id');
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_photos_are_added_and_removed_later_while_the_entry_stands(): void
    {
        $this->record([])->assertSessionHasNoErrors();
        $activity = $this->one();
        $bag = 'photos_'.$activity->getKey();
        $this->get(route('panel.activities.show', $activity))->assertOk()->assertSee(__('record_photos.none'))->assertSee(__('record_photos.add'));

        $this->add($activity, [])->assertSessionHasErrors(['photos' => __('record_photos.errors.none')], null, $bag);
        $this->add($activity, [$this->picture()])->assertSessionHasNoErrors()->assertSessionHas('success', '১টা ছবি রাখা হয়েছে');
        $this->add($activity, [$this->picture()])->assertSessionHasErrors(['photos' => __('record_photos.errors.same')], null, $bag);
        $this->add($activity, array_map(fn (int $i) => $this->picture(70 + $i), range(1, 5)))->assertSessionHasErrors('photos', null, $bag);
        $this->assertCount(1, $this->photosOf($activity));
        $this->assertCount(1, Storage::disk('local')->allFiles());

        $photo = $this->photosOf($activity)[0];
        $this->delete(route('panel.record_photos.destroy', $photo))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertCount(0, $this->photosOf($activity));
        $this->get(route('panel.record_photos.show', $photo))->assertNotFound();
        $this->delete(route('panel.record_photos.destroy', $photo))->assertNotFound();

        // The file goes with the other thrown away papers.
        Storage::disk('local')->assertExists($photo->file_path);
        $this->travel(31)->days();
        $this->assertSame(1, DocumentStore::purge());
        Storage::disk('local')->assertMissing($photo->file_path);
        $this->travelBack();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00', 'Asia/Dhaka'));

        $this->add($activity, [$this->picture()])->assertSessionHasNoErrors();
        $this->post(route('panel.activities.cancel', $activity), ['reason' => 'ভুল চক্রে লেখা হয়েছিল'])->assertSessionHasNoErrors();
        $this->add($activity, [$this->picture(90)])->assertForbidden();
        $this->delete(route('panel.record_photos.destroy', $this->photosOf($activity)[0]))->assertForbidden();
        $this->get(route('panel.activities.show', $activity))->assertOk()->assertSee(route('panel.record_photos.show', $this->photosOf($activity)[0]))->assertDontSee(__('record_photos.add'));
    }

    public function test_only_who_may_see_the_entry_sees_the_photo(): void
    {
        $this->record([$this->picture()])->assertSessionHasNoErrors();
        $activity = $this->one();
        $photo = $this->photosOf($activity)[0];
        $url = route('panel.record_photos.show', $photo);

        // Not a paper of the list of papers, nor a place to put papers.
        $this->partsOn($this->owner['business'], 'M34'); // the list of papers is optional for a farm; photos of the work are not
        $this->get(route('panel.documents.index'))->assertOk()->assertDontSee((string) $photo->getKey());
        $this->get(route('panel.documents.show', $photo))->assertNotFound();
        $this->get(route('panel.documents.file', $photo))->assertNotFound();
        $this->get(route('panel.documents.create', ['owner' => 'activity:'.$activity->getKey()]))->assertNotFound();
        $this->post(route('panel.documents.store'), ['owner' => 'activity:'.$activity->getKey(), 'kind' => 'photo', 'files' => [$this->picture(77)]])->assertSessionHasErrors('owner');
        // Nor does it go to the phone with the papers.
        $papers = (SyncEntities::get('document')['filter'])(Document::query(), $this->owner['business'], $this->owner['user'], []);
        $this->assertSame(0, $papers->count());
        // And a paper of the list does not open here.
        $paper = DocumentStore::store($this->picture(33), $this->owner['business'], ['kind' => 'other'], $this->owner['business']);
        $this->get(route('panel.record_photos.show', $paper))->assertNotFound();

        $this->signInStaff($this->owner['business'], 'viewer');
        $this->get($url)->assertOk();
        $this->get(route('panel.activities.show', $activity))->assertOk()->assertDontSee(__('record_photos.add'));
        $this->add($activity, [$this->picture(81)])->assertForbidden();
        $this->delete(route('panel.record_photos.destroy', $photo))->assertForbidden();

        // Own entries of today only (update_own).
        $this->signInStaff($this->owner['business'], 'data_entry');
        $this->add($activity, [$this->picture(81)])->assertForbidden();
        $this->travel(1)->minutes();
        $this->record([$this->picture(82)], ['activity_type' => 'weeding'])->assertSessionHasNoErrors();
        $own = $this->one();
        $this->assertNotSame($activity->getKey(), $own->getKey());
        $this->add($own, [$this->picture(83)])->assertSessionHasNoErrors();
        $this->assertCount(2, $this->photosOf($own));
        $this->travel(1)->days();
        $this->add($own, [$this->picture(84)])->assertForbidden();

        $this->signInOwner('farm');
        $this->get($url)->assertNotFound();
        $this->add($activity, [$this->picture(85)])->assertNotFound();
        $this->delete(route('panel.record_photos.destroy', $photo))->assertNotFound();
        $this->post('/panel/record_photos/party/'.$activity->getKey(), [])->assertNotFound();
    }

    public function test_the_pages_in_english_have_all_their_words(): void
    {
        $this->owner['user']->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        app()->setLocale('en');
        $this->get(route('panel.activities.create', ['operation_id' => $this->cycle->getKey(), 'activity_type' => 'weeding']))->assertOk()
            ->assertSee('Photos of the work (optional)')->assertSee('enctype="multipart/form-data"', false)->assertDontSee('record_photos.field');
        $this->record([$this->picture()])->assertSessionHasNoErrors();
        $this->get(route('panel.activities.show', $this->one()))->assertOk()->assertSee('Photos of the work')->assertDontSee('record_photos.titles')->assertDontSee('record_photos.help');
    }
}
