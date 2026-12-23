<?php

namespace App\Modules\FarmKnowledge\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\BusinessModule;
use App\Models\User;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\CropCycles\Support\CropCycleService;
use App\Modules\FarmKnowledge\Database\Seeders\KnowledgeDemoSeeder;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgeReport;
use App\Modules\FarmKnowledge\Support\Entries;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\FarmKnowledge\Support\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** M27.03 What the farmer sees: own crops first, search, doses, the reckoner, telling of a mistake, pictures, who may not. Added by hand (batch 25). */
class KnowledgePanelTest extends TestCase
{
    use KnowledgeTestSetup;
    use RefreshDatabase;

    private User $owner;

    private Business $farm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedCrops();
        Carbon::setTestNow('2026-12-23 06:00:00');
        ['user' => $this->owner, 'business' => $this->farm] = $this->signInOwner('farm');
        $this->module(true);
    }

    protected function tearDown(): void
    {
        KnowledgeSettings::fake(null);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function module(bool $on): void
    {
        BusinessModule::query()->updateOrCreate(['business_id' => $this->farm->id, 'module' => 'M27'], ['enabled' => $on]);
        $this->freshAccess();
        $this->openBusinessAs($this->owner, $this->farm);
    }

    private function plot(string $name = 'উত্তরের জমি', float $area = 33): Asset
    {
        return AssetRegister::create('land', ['name' => $name, 'ownership' => 'own', 'area_value' => $area, 'area_unit' => 'decimal'], [], $this->farm);
    }

    private function noMissingWords(TestResponse $page): TestResponse
    {
        $page->assertOk();
        $this->assertDoesNotMatchRegularExpression('/farm_knowledge\.[a-z_]+(\.|<|"|\s)/', preg_replace('/(href|src|action)="[^"]*"/', '', $page->getContent()));

        return $page;
    }

    public function test_with_nothing_published_the_page_says_so(): void
    {
        $this->draftEntry();
        $this->noMissingWords($this->get('/panel/farm_knowledge'))->assertSee('বিশেষজ্ঞরা এখনো তথ্য লিখছেন')->assertDontSee('পরীক্ষার দাগ রোগ');
    }

    public function test_own_crops_first_and_search_by_sign_or_local_name(): void
    {
        $this->publishedEntry(['name_bn' => 'অ রোগ', 'name_en' => 'A one']);
        $this->publishedEntry(['name_bn' => 'হ রোগ', 'name_en' => 'Z two', 'crop_ids' => [$this->crop('potato')->id], 'local_names' => 'মড়ক', 'signs' => ['leaf' => 'ভেজা কালো দাগ ১২ দিন']]);
        $this->publishedEntry(['subject' => 'animal', 'animal_kinds' => ['cow'], 'name_bn' => 'গরুর রোগ', 'name_en' => 'Cow ill', 'signs' => ['skin' => 'গায়ে গুটি']], []);
        CropCycleService::save($this->farm, ['asset_id' => $this->plot()->id, 'crop_id' => $this->crop('potato')->id, 'crop_variety_id' => null, 'season_key' => 'rabi', 'planned_start_on' => '2026-12-01', 'planned_end_on' => '2027-02-28', 'area_value' => 33, 'area_unit' => 'decimal']);

        $this->noMissingWords($this->get('/panel/farm_knowledge'))->assertSee('আমার জমির ফসল')->assertSeeInOrder(['হ রোগ', 'অ রোগ'])->assertDontSee('গরুর রোগ');
        $this->get('/panel/farm_knowledge?crop=rice')->assertSee('অ রোগ')->assertDontSee('হ রোগ');

        // A word of the signs, a local name with ড় written the other way, a number in either digits, an English name.
        foreach (['ভেজা দাগ', "ম\u{09DC}ক", '12 দিন', '১২', 'z TWO', 'আলু'] as $term) {
            $this->get('/panel/farm_knowledge?'.http_build_query(['q' => $term]))->assertOk()->assertSee('হ রোগ')->assertDontSee('অ রোগ');
        }
        $this->get('/panel/farm_knowledge?q=%25')->assertOk();
        $this->get('/panel/farm_knowledge?q[]=x&crop[]=y&kind=no')->assertOk();
        $this->get('/panel/farm_knowledge?q=নেই-এমন-শব্দ')->assertSee('এই বাছাইয়ে কোনো যাচাই করা তথ্য নেই');
        $this->get('/panel/farm_knowledge?subject=animal&animal=cow')->assertSee('গরুর রোগ')->assertDontSee('অ রোগ');
        $this->get('/panel/farm_knowledge?subject=animal&animal=goat')->assertDontSee('গরুর রোগ');
    }

    public function test_an_entry_with_its_dose_days_and_checker(): void
    {
        $entry = $this->publishedEntry();
        $this->noMissingWords($this->get('/panel/farm_knowledge/'.$entry->id))->assertSee('Testazole')->assertSee('প্রতি লিটার পানিতে ২ মিলি')->assertSee('২১ দিন')->assertSee('মুখ ও হাত ঢেকে নিন')
            ->assertSee('ড. পরীক্ষক')->assertSee('কৃষি কর্মকর্তা, পরীক্ষা অফিস')->assertSee('পরীক্ষার বই')->assertSee('ফেব্রুয়ারি');
        $this->noMissingWords($this->get('/panel/farm_knowledge/'.$entry->id.'/print?area=33'))->assertSee('Testazole')->assertSee('১৩২ মিলি');
        $this->get('/panel/farm_knowledge/'.Str::uuid())->assertNotFound();
        $this->get('/panel/farm_knowledge/'.$this->draftEntry(['name_en' => 'Not yet'])->id)->assertNotFound();
    }

    public function test_the_reckoner_takes_the_own_plot_or_typed_bangla_digits(): void
    {
        $entry = $this->publishedEntry();
        $plot = $this->plot('দক্ষিণের জমি', 10);
        $url = '/panel/farm_knowledge/'.$entry->id;
        $this->get($url.'?plot='.$plot->id)->assertSee('৪০ মিলি')->assertSee('২০ লিটার')->assertSee('১০ শতাংশ × ২ লিটার = ২০ লিটার');
        $this->get($url.'?'.http_build_query(['area' => '৩৩', 'plot' => $plot->id]))->assertSee('১৩২ মিলি');
        foreach (['abc', '0', '-5', '99999'] as $wrong) {
            $this->get($url.'?area='.$wrong)->assertOk()->assertSee('জমির মাপ শতাংশে লিখুন, যেমন');
        }

        // Another farm's plot is not there.
        ['business' => $other] = $this->signInOwner('farm');
        $theirs = AssetRegister::create('land', ['name' => 'অন্যের জমি', 'ownership' => 'own', 'area_value' => 77, 'area_unit' => 'decimal'], [], $other);
        $this->actingAs($this->owner)->withSession([\App\Support\Access\CurrentBusiness::SESSION_KEY => $this->farm->id]);
        $this->freshAccess();
        $this->get($url.'?plot='.$theirs->id)->assertOk()->assertDontSee('অন্যের জমি')->assertDontSee('৩০৮ মিলি');
    }

    public function test_doses_of_an_outdated_or_unregistered_entry_are_hidden(): void
    {
        $entry = $this->publishedEntry([], [$this->dose(), $this->dose(['ingredient' => 'Banazole', 'registered' => false, 'dose_from' => '7'])]);
        $this->get('/panel/farm_knowledge/'.$entry->id)->assertSee('Testazole')->assertSee('Banazole')->assertSee('নিবন্ধিত নয়')->assertDontSee('৭ মিলি');

        Carbon::setTestNow('2028-01-05 06:00:00');
        $this->actingAs($this->owner);
        $this->get('/panel/farm_knowledge/'.$entry->id.'?area=33')->assertOk()->assertSee('পুরোনো তথ্য, আবার যাচাই চলছে')->assertDontSee('Testazole')->assertDontSee('১৩২ মিলি');
        $this->get('/panel/farm_knowledge')->assertSee('পুরোনো, যাচাই চলছে');

        Entries::withdraw($entry, 'ভুল পাওয়া গেছে', $this->writer);
        $this->get('/panel/farm_knowledge/'.$entry->id)->assertNotFound();
    }

    public function test_the_address_of_an_old_version_leads_to_the_new_one(): void
    {
        $old = $this->publishedEntry();
        $new = Entries::newVersion($old, $this->writer);
        $new = Entries::save($new, $this->entryData(['change_note' => 'বদল']), [], $new->rev, $this->writer);
        Entries::publish(Entries::send($new, $this->writer), 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা', $this->checker);
        $this->get('/panel/farm_knowledge/'.$old->id)->assertRedirect('/panel/farm_knowledge/'.$new->id);
    }

    public function test_telling_of_a_mistake(): void
    {
        KnowledgeSettings::fake(['reports_a_day' => 2]);
        $entry = $this->publishedEntry();
        $url = '/panel/farm_knowledge/'.$entry->id.'/report';
        $this->post($url, ['text' => ''])->assertSessionHasErrors('text');
        $this->post($url, ['text' => 'দাগের রং ভুল লেখা'])->assertRedirect('/panel/farm_knowledge/'.$entry->id);
        $this->post($url, ['text' => 'দাগের রং ভুল লেখা'])->assertSessionHasNoErrors();
        $this->assertSame(1, KnowledgeReport::query()->count(), 'Sent twice is told once.');
        $this->post($url, ['text' => 'মাসের কথাও ভুল'])->assertSessionHasNoErrors();
        $this->post($url, ['text' => 'আরও একটি ভুল'])->assertSessionHasErrors('text');

        $row = KnowledgeReport::query()->first();
        $this->assertSame([$this->farm->id, $this->owner->id], [$row->business_id, $row->user_id]);
        Reports::forget((string) $this->owner->id);
        $this->assertNull($row->refresh()->business_id);
    }

    public function test_pictures_only_of_what_is_shown_and_only_with_a_right(): void
    {
        Storage::fake(config('hisabdali.documents.disk', 'local'));
        $draft = $this->draftEntry();
        $photo = Entries::addPhoto($draft, UploadedFile::fake()->image('a.jpg', 300, 200), ['caption' => 'দাগ', 'taken_by' => 'আলোকচিত্রী', 'right' => 'own', 'right_note' => null], $this->writer);
        $url = '/panel/farm_knowledge/'.$draft->id.'/photos/'.$photo->id;
        $this->get($url)->assertNotFound();
        Entries::publish(Entries::send($draft, $this->writer), 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা', User::factory()->create());
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([240, 160], array_slice(getimagesizefromstring($this->get($url.'?s=1')->assertOk()->streamedContent()), 0, 2));
        $this->get('/panel/farm_knowledge')->assertSee($url.'?s=1', false);
        $this->get('/panel/farm_knowledge/'.$draft->id)->assertSee('আলোকচিত্রী');

        // Somebody without any right to advice.
        DB::table('role_permissions')->where('permission', 'like', 'agri.%')->delete();
        $this->signInStaff($this->farm, 'viewer');
        $this->get($url)->assertForbidden();
        $this->get('/panel/farm_knowledge')->assertForbidden();
    }

    public function test_switched_off_the_pages_are_closed(): void
    {
        $entry = $this->publishedEntry();
        $this->module(false);
        $this->assertNotSame(200, $this->get('/panel/farm_knowledge')->status());
        $this->assertNotSame(200, $this->get('/panel/farm_knowledge/'.$entry->id)->status());
    }

    public function test_in_english_no_word_is_missing(): void
    {
        $entry = $this->publishedEntry();
        $this->withSession(['locale' => 'en']);
        $this->owner->forceFill(['locale' => 'en'])->save();
        foreach (['', '?q=nothing-like-it', '?subject=animal', '?subject=fish', '/'.$entry->id.'?area=20', '/'.$entry->id.'?area=x', '/'.$entry->id.'/print?area=20'] as $page) {
            $this->noMissingWords($this->get('/panel/farm_knowledge'.$page));
        }
        $this->get('/panel/farm_knowledge/'.$entry->id.'?area=20')->assertSee('2 ml per litre of water')->assertSee('80 ml');
    }

    public function test_the_demo_rows_say_that_they_are_samples_and_hold_no_dose(): void
    {
        foreach (['+8801711000009', '+8801711000010'] as $mobile) {
            User::query()->where('mobile', $mobile)->exists() || User::factory()->create(['mobile' => $mobile]);
        }
        $this->seed(KnowledgeDemoSeeder::class);
        $this->seed(KnowledgeDemoSeeder::class);
        $this->assertSame(3, KnowledgeEntry::query()->where('name_bn', 'like', '%(নমুনা)')->count());
        $this->assertSame(1, KnowledgeEntry::query()->shown()->count());
        $this->assertSame(0, DB::table('farm_knowledge_treatments')->count());
        $this->get('/panel/farm_knowledge')->assertSee('ধানের ব্লাস্ট (নমুনা)');
    }
}
