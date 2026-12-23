<?php

namespace App\Modules\CropPhotos\Tests;

use App\Models\User;
use App\Modules\AccountSecurity\Support\AccountDeletion;
use App\Modules\Ai\Models\AiCall;
use App\Modules\Ai\Support\AiSettings;
use App\Modules\Ai\Support\FakeProvider;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Support\PlantLooks;
use App\Modules\CropPhotos\Support\PlantPictures;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmCases\Tests\FarmAdviceTestSetup;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Support\Entries;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** M27.01 Pictures of a sick plant: a first idea out of the checked entries, compared by the farmer; the dose only after that. Added by hand (batch 25). */
class CropPhotoTest extends TestCase
{
    use FarmAdviceTestSetup;
    use RefreshDatabase;

    private const DOSE = 'Testazole';

    /** @param list<array<string, mixed>> $guesses */
    private function aiSays(array $guesses, string $result = 'guess'): void
    {
        FakeProvider::respond(['text' => (string) json_encode(['result' => $result, 'guesses' => $guesses], JSON_UNESCAPED_UNICODE)]);
    }

    private function send(array $with = []): TestResponse
    {
        return $this->post(route('panel.crop_photos.store'), $this->lookForm($with));
    }

    private function look(array $with = []): CropPhoto
    {
        $this->send($with)->assertSessionHasNoErrors()->assertRedirect();

        return CropPhoto::everywhere()->latest('created_at')->latest('id')->firstOrFail();
    }

    private function page(CropPhoto $look): TestResponse
    {
        return $this->get(route('panel.crop_photos.show', $look))->assertOk();
    }

    private function answered(CropPhoto $look, string $key): TestResponse
    {
        return $this->post(route('panel.crop_photos.answer', $look), ['key' => $key]);
    }

    private function entry(): KnowledgeEntry
    {
        return $this->publishedEntry();
    }

    public function test_the_guess_stands_beside_the_entry_and_the_dose_comes_after_the_match(): void
    {
        $entry = $this->entry();
        $this->aiLooks();
        $this->aiSays([['key' => $entry->key, 'sure' => 'high', 'seen' => 'পাতায় বাদামি দাগ। ২ মিলি Wonderkill দিন।']]);
        $this->get(route('panel.crop_photos.create'))->assertOk()->assertSee(__('crop_photos.notice'));
        $look = $this->look();

        $this->assertSame(CropPhoto::GUESSED, $look->state);
        $this->assertSame(3, $look->began_days);
        $this->assertNotNull($look->notice_at);
        $this->page($look)->assertSee(__('crop_photos.not_sure_title'))->assertSee($entry->name_bn)->assertSee('পাতায় বাদামি দাগ')->assertDontSee('Wonderkill')->assertDontSee(self::DOSE);

        $this->answered($look, $entry->key)->assertRedirect();
        $this->page($look)->assertSee(__('crop_photos.you_matched'))->assertSee(self::DOSE)->assertSee(__('crop_photos.not_sure_title'));

        // Withdrawn later: nothing of it is shown any more.
        Entries::withdraw($entry->refresh(), 'ভুল পাওয়া গেছে', $this->checker);
        $this->page($look)->assertDontSee(self::DOSE)->assertSee(__('crop_photos.entry_gone'));
        $this->answered($look, 'again');
        $this->assertNull($look->refresh()->outcome);
    }

    public function test_the_ai_gets_the_menu_and_the_words_and_no_dose(): void
    {
        $entry = $this->entry();
        $this->aiLooks();
        $this->look(['words' => 'আমার নম্বর 01711223344']);
        $call = FakeProvider::$calls[0];
        $sent = json_encode($call['messages'], JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString($entry->key.' = ', $sent);
        $this->assertStringContainsString('পাতায় বাদামি দাগ', $sent);
        $this->assertStringNotContainsString(self::DOSE, $sent);
        $this->assertStringNotContainsString('01711223344', $sent);
        $this->assertStringNotContainsString('{menu}', $sent);
        $this->assertCount(1, $call['opts']['pictures']);
        $this->assertSame(1, AiCall::query()->where('feature', 'crop_photo')->where('status', AiCall::OK)->count());
    }

    public function test_unsure_unknown_and_unclear_lead_to_the_expert_without_a_match_button(): void
    {
        $entry = $this->entry();
        $this->aiLooks();

        foreach ([[[['key' => $entry->key, 'sure' => 'low', 'seen' => '']], 'guess', 'too_unsure'], [[], 'none', 'nothing_known'], [[], 'bad_picture', 'bad_picture'], [[['key' => 'no_such', 'sure' => 'high']], 'guess', 'nothing_known']] as [$guesses, $result, $words]) {
            $this->aiSays($guesses, $result);
            $look = $this->look();
            $this->page($look)->assertSee(__('crop_photos.'.$words))->assertSee(__('crop_photos.ask_expert'))->assertDontSee(__('crop_photos.it_matches'))->assertDontSee(self::DOSE);
        }

        // An unsure one cannot be answered either, nor a key that was never guessed.
        $look = CropPhoto::everywhere()->whereJsonContains('guesses', [['sure' => 'low']])->sole();
        $this->answered($look, $entry->key)->assertSessionHas('error');
        $this->assertNull($look->refresh()->outcome);
    }

    public function test_none_of_them_matches(): void
    {
        $entry = $this->entry();
        $this->aiLooks();
        $look = $this->look();
        $this->answered($look, 'not_there')->assertSessionHas('error');
        $this->answered($look, 'none')->assertSessionMissing('error');
        $this->assertSame('no_match', $look->refresh()->outcome);
        $this->page($look)->assertSee(__('crop_photos.none_matched'))->assertSee(__('crop_photos.ask_expert'))->assertDontSee(self::DOSE);
        $this->get(route('panel.crop_photos.index'))->assertOk()->assertSee(__('crop_photos.outcomes.no_match'));
        $this->assertNotSame('', $entry->key);
    }

    public function test_without_the_ai_the_pictures_are_kept_and_lead_on(): void
    {
        $this->entry();
        $this->assertFalse(AiSettings::featureEnabled('crop_photo'), 'off at the start');
        $this->get(route('panel.crop_photos.create'))->assertOk()->assertSee(__('crop_photos.no_ai.off'))->assertDontSee(__('crop_photos.fields.notice'));
        $look = $this->look(['ask' => '0', 'notice' => null]);
        $this->assertSame(CropPhoto::NO_AI, $look->state);
        $this->page($look)->assertSee(__('crop_photos.compare_yourself'))->assertSee(__('crop_photos.no_ai.off'))->assertSee(route('panel.farm_cases.create', ['photo' => $look->id]), false);

        // A form that asks for it all the same.
        $this->assertSame('off', $this->look()->ai_error);
        $this->assertSame([], FakeProvider::$calls);

        // Later it is there: the kept pictures can be shown, once.
        $this->aiLooks();
        $this->post(route('panel.crop_photos.ask', $look))->assertSessionHasErrors('notice');
        $this->post(route('panel.crop_photos.ask', $look), ['notice' => '1'])->assertRedirect();
        $this->post(route('panel.crop_photos.ask', $look), ['notice' => '1'])->assertRedirect();
        $this->assertSame(CropPhoto::GUESSED, $look->refresh()->state);
        $this->assertCount(1, FakeProvider::$calls);
    }

    public function test_no_consent_no_entries_and_a_made_up_ai_on_the_real_site(): void
    {
        $this->aiLooks();
        $this->assertSame('no_entries', $this->look()->ai_error);
        $this->entry();
        $this->assertNull(PlantLooks::whyNoAi($this->farm, $this->farmer, (string) $this->crop()->getKey()));
        $this->app['env'] = 'production';
        $this->assertSame('off', PlantLooks::whyNoAi($this->farm, $this->farmer));
        $this->app['env'] = 'testing';
        $other = User::factory()->create();
        $this->assertSame('consent', PlantLooks::whyNoAi($this->farm, $other));
        $this->assertSame([], FakeProvider::$calls);
    }

    public function test_an_ai_that_fails_loses_nothing(): void
    {
        $this->entry();
        $this->aiLooks();
        FakeProvider::failNext(new RuntimeException('down'));
        $look = $this->look();
        $this->assertSame(CropPhoto::NO_AI, $look->state);
        $this->page($look)->assertSee(__('crop_photos.no_ai.failed'))->assertSee(__('crop_photos.show_ai'));
        FakeProvider::respond(['text' => 'no json']);
        $this->post(route('panel.crop_photos.ask', $look), ['notice' => '1']);
        $this->assertSame('invalid_output', $look->refresh()->ai_error);
    }

    public function test_the_same_form_twice_asks_once_and_a_look_that_hangs_can_be_asked_again(): void
    {
        $this->entry();
        $this->aiLooks();
        $form = $this->lookForm();
        $this->post(route('panel.crop_photos.store'), $form)->assertRedirect();
        $this->post(route('panel.crop_photos.store'), ['photos' => [$this->picture()]] + $form)->assertRedirect();
        $look = CropPhoto::everywhere()->sole();
        $this->assertCount(1, FakeProvider::$calls);
        $this->assertSame(1, $this->keptFiles('crop_photos'));

        $look->forceFill(['state' => CropPhoto::WAITING, 'asked_at' => now()])->save();
        $this->page($look)->assertSee(__('crop_photos.waiting'));
        $this->post(route('panel.crop_photos.ask', $look), ['notice' => '1']);
        $this->assertCount(1, FakeProvider::$calls, 'somebody is asking now');
        $this->travel(5)->minutes();
        $this->post(route('panel.crop_photos.ask', $look), ['notice' => '1']);
        $this->assertCount(2, FakeProvider::$calls);
    }

    public function test_what_the_form_refuses(): void
    {
        $this->aiLooks();
        $this->send(['notice' => null])->assertSessionHasErrors('notice');
        $this->send(['photos' => []])->assertSessionHasErrors('photos');
        $this->send(['photos' => array_map(fn () => $this->picture(), range(1, 4))])->assertSessionHasErrors('photos');
        $this->send(['photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->send(['photos' => [UploadedFile::fake()->createWithContent('a.jpg', "\xFF\xD8\xFF\xE0 no picture")]])->assertSessionHasErrors();
        $this->send(['plant' => 'crop:x'])->assertSessionHasErrors('plant');
        $this->send(['began_days' => '৪০০'])->assertSessionHasErrors('began_days');
        $this->assertSame(0, CropPhoto::everywhere()->count());
        $this->assertSame(0, $this->keptFiles('crop_photos'));

        CaseSettings::fake(['open' => 1, 'photo_per_day' => 1]);
        $this->look(['ask' => '0']);
        $this->send(['ask' => '0'])->assertSessionHasErrors('photos');
        $this->assertSame(1, $this->keptFiles('crop_photos'), 'the file of the refused one is gone');
        $this->travel(1)->days();
        $this->look(['ask' => '0']);
    }

    public function test_the_place_and_time_of_a_picture_are_not_kept(): void
    {
        // A JPEG with an EXIF part that names a place.
        $source = $this->picture();
        $jpeg = (string) file_get_contents($source->getRealPath());
        $exif = "Exif\0\0MM\0*GPS-23.8103-90.4125";
        $file = UploadedFile::fake()->createWithContent('leaf.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));
        $look = $this->look(['photos' => [$file], 'ask' => '0']);
        $kept = (string) PlantPictures::bytes((string) $look->files()->sole()->path);
        $this->assertStringStartsWith("\xFF\xD8", $kept);
        $this->assertStringNotContainsString('GPS', $kept);
        $this->assertStringNotContainsString('Exif', $kept);
    }

    public function test_the_crop_comes_from_the_running_cycle(): void
    {
        $cycle = $this->cycle();
        $this->get(route('panel.crop_photos.create'))->assertOk()->assertSee('value="cycle:'.$cycle->id.'" selected', false);
        $look = $this->look(['plant' => 'cycle:'.$cycle->id, 'ask' => '0']);
        $this->assertSame((string) $cycle->crop_id, (string) $look->crop_id);
        $this->assertSame((string) $cycle->id, (string) $look->operation_id);
        $this->page($look)->assertSee($cycle->title);
    }

    public function test_other_businesses_and_people_without_the_right_see_nothing(): void
    {
        $look = $this->look(['ask' => '0']);
        $cycle = $this->cycle();
        $this->get(route('panel.crop_photos.picture', [$look, 1]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('panel.crop_photos.picture', [$look, 2]))->assertNotFound();

        $this->signInStaff($this->farm, 'viewer');
        $this->get(route('panel.crop_photos.show', $look))->assertForbidden();
        $this->get(route('panel.crop_photos.picture', [$look, 1]))->assertForbidden();
        $this->signInStaff($this->farm, 'data_entry');
        $this->get(route('panel.crop_photos.show', $look))->assertOk();

        $other = $this->signInOwner('farm');
        $this->get(route('panel.crop_photos.index'))->assertRedirect(route('panel.home'));
        $this->adviceOn($other['business']);
        $this->freshAccess();
        $this->get(route('panel.crop_photos.index'))->assertOk()->assertSee(__('crop_photos.empty'));
        $this->get(route('panel.crop_photos.show', $look))->assertNotFound();
        $this->get(route('panel.crop_photos.picture', [$look, 1]))->assertNotFound();
        $this->delete(route('panel.crop_photos.destroy', $look))->assertNotFound();
        $this->send(['plant' => 'cycle:'.$cycle->id, 'ask' => '0'])->assertSessionHasErrors('plant');
    }

    public function test_pictures_go_when_deleted_after_their_days_and_with_the_account(): void
    {
        $look = $this->look(['ask' => '0']);
        $this->delete(route('panel.crop_photos.destroy', $look))->assertRedirect(route('panel.crop_photos.index'));
        $this->assertSame(0, $this->keptFiles('crop_photos'));

        $this->look(['ask' => '0']);
        $this->travel(179)->days();
        $this->assertSame(0, PlantLooks::run());
        $this->travel(2)->days();
        $this->assertSame(1, PlantLooks::run());
        $this->assertSame(0, CropPhoto::everywhere()->count() + $this->keptFiles('crop_photos'));

        $this->look(['ask' => '0']);
        $this->farm->forceFill(['status' => 'closed'])->save();
        PlantLooks::forget((string) $this->farmer->id);
        $this->assertSame(0, CropPhoto::everywhere()->count() + $this->keptFiles('crop_photos'));
        $this->assertStringContainsString('PlantLooks::forget', (string) file_get_contents((string) (new \ReflectionClass(AccountDeletion::class))->getFileName()));
    }

    public function test_every_page_in_english_has_all_its_words(): void
    {
        $entry = $this->entry();
        $this->aiLooks();
        app()->setLocale('en');
        $this->farmer->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        $pages = [route('panel.crop_photos.index'), route('panel.crop_photos.create')];
        $look = $this->look();
        $pages[] = route('panel.crop_photos.show', $look);
        $kept = $this->look(['ask' => '0', 'notice' => null]);
        $pages[] = route('panel.crop_photos.show', $kept);

        foreach ($pages as $page) {
            $html = (string) $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(crop_photos|farm_cases|farm_knowledge)\.[a-z_]+/', (string) preg_replace('/(href|src|action|name|for|id)="[^"]*"/', '', $html), $page);
        }

        $this->answered($look, $entry->key);
        $this->page($look)->assertSee('A first idea, not certain');
    }
}
