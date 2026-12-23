<?php

namespace App\Modules\FarmKnowledge\Tests;

use App\Models\User;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgePhoto;
use App\Modules\FarmKnowledge\Models\KnowledgeTreatment;
use App\Modules\FarmKnowledge\Support\DoseWords;
use App\Modules\FarmKnowledge\Support\Entries;
use App\Modules\FarmKnowledge\Support\Knowledge;
use App\Modules\FarmKnowledge\Support\KnowledgeException;
use App\Modules\FarmKnowledge\Support\KnowledgePhotos;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\FarmKnowledge\Support\Reckoner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** M27.03 Rules of the entries: two people, versions, the day to check again, what other parts get, the reckoner. Added by hand (batch 25). */
class KnowledgeEntriesTest extends TestCase
{
    use KnowledgeTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedCrops();
    }

    protected function tearDown(): void
    {
        KnowledgeSettings::fake(null);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function refused(string $reason, callable $step): void
    {
        try {
            $step();
            $this->fail('Not refused: '.$reason);
        } catch (KnowledgeException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertNotSame('farm_knowledge.errors.'.$reason, $e->userMessage());
        }
    }

    public function test_whoever_wrote_it_never_checks_it(): void
    {
        $entry = Entries::send($this->draftEntry(), $this->writer);
        $this->refused('own_entry', fn () => Entries::publish($entry, 'লেখক', 'কর্মকর্তা', $this->writer));

        // A second person who changed one word is a writer too.
        $second = User::factory()->create();
        $entry = Entries::giveBack($entry, 'একটা কথা বদলান', $second);
        $entry = Entries::save($entry, $this->entryData(['prevention' => 'জমি পরিষ্কার রাখুন।']), [$this->dose()], $entry->rev, $second);
        $entry = Entries::send($entry, $second);
        $this->refused('own_entry', fn () => Entries::publish($entry, 'দ্বিতীয়', 'কর্মকর্তা', $second));
        $this->assertCount(0, Knowledge::published('crop'));

        $entry = Entries::publish($entry, 'ড. তৃতীয়', 'কৃষি কর্মকর্তা', User::factory()->create());
        $this->assertSame('published', $entry->state);
        $this->assertSame(['test-spot'], Knowledge::published('crop', $this->crop()->getKey())->pluck('key')->all());
        $this->assertCount(0, Knowledge::published('crop', $this->crop('potato')->getKey()));
        $this->assertCount(0, Knowledge::published('animal'));
    }

    public function test_what_is_missing_stops_the_check(): void
    {
        $entry = $this->draftEntry(['crop_ids' => [], 'signs' => [], 'sources' => [], 'first_steps' => null, 'see_somebody' => null], [$this->dose(['wait_harvest' => null, 'registered' => null])]);
        $this->assertSame(['crops', 'signs', 'first_steps', 'see_somebody', 'sources', 'treatments'], Entries::missing($entry));
        $this->assertSame(['registered', 'wait_harvest'], Entries::missingIn($entry->treatments->first(), $entry));
        $this->assertSame('{}', DB::table('farm_knowledge_entries')->where('id', $entry->id)->value('signs'));
        $this->refused('missing', fn () => Entries::send($entry, $this->writer));

        // Milk and meat for a cow, meat and eggs for a hen; a fertilizer has no days to wait.
        $cow = $this->draftEntry(['subject' => 'animal', 'animal_kinds' => ['cow'], 'name_en' => 'Cow test', 'signs' => ['skin' => 'গুটি']], [$this->dose(['dose_per' => 'kg_weight', 'water_litre' => null, 'water_per' => null, 'wait_harvest' => null])]);
        $this->assertSame(['wait_milk', 'wait_meat'], Entries::missingIn($cow->treatments->first(), $cow));
        $this->assertSame(['wait_meat', 'wait_eggs'], Entries::waitsOf((new KnowledgeEntry)->forceFill(['subject' => 'animal', 'animal_kinds' => ['hen']])));
        $food = $this->draftEntry(['name_en' => 'Food test'], [$this->dose(['is_medicine' => false, 'wait_harvest' => null, 'group_name' => null])]);
        $this->assertSame([], Entries::missing($food));
    }

    public function test_a_new_version_stands_beside_the_old_one_until_it_is_checked(): void
    {
        $first = $this->publishedEntry();
        $this->refused('not_draft', fn () => Entries::save($first, $this->entryData(), [], $first->rev, $this->writer));

        $second = Entries::newVersion($first, $this->writer);
        $this->assertSame([2, 'draft', 'test-spot'], [$second->version, $second->state, $second->key]);
        $this->assertTrue(Entries::newVersion($first, $this->checker)->is($second), 'Only one version is written at a time.');
        $second = Entries::save($second, $this->entryData(['prevention' => 'নতুন কথা']), [$this->dose(['dose_from' => '1.5'])], $second->rev, $this->writer);
        $this->refused('missing', fn () => Entries::send($second, $this->writer));
        $second = Entries::save($second, $this->entryData(['prevention' => 'নতুন কথা', 'change_note' => 'মাত্রা কমেছে']), [$this->dose(['dose_from' => '1.5'])], $second->rev, $this->writer);
        $this->assertSame('2.0000', Knowledge::byKey('test-spot')->treatments->first()->dose_from);

        Entries::publish(Entries::send($second, $this->writer), 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা', $this->checker);
        $this->assertSame('replaced', $first->refresh()->state);
        $this->assertFalse($first->mayShowDose());
        // The id of the old version leads to the new one: an old answer never tells an old dose.
        $this->assertTrue(Knowledge::find($first->id)->is($second));
        $this->assertSame(['prevention', 'treatments'], Entries::changedFields($second->refresh(), $first));
        $this->assertCount(1, Knowledge::menu($this->crop()->getKey()));
    }

    public function test_two_people_saving_one_draft(): void
    {
        $entry = $this->draftEntry();
        Entries::save($entry, $this->entryData(['prevention' => 'প্রথম জনের কথা']), [], $entry->rev, $this->writer);
        $this->refused('changed_meanwhile', fn () => Entries::save($entry, $this->entryData(), [], $entry->rev, User::factory()->create()));
        $this->assertSame('প্রথম জনের কথা', $entry->refresh()->prevention);
    }

    public function test_the_database_keeps_one_shown_version_of_a_key(): void
    {
        $entry = $this->publishedEntry();
        $copy = (array) DB::table('farm_knowledge_entries')->where('id', $entry->id)->first();
        $this->expectException(QueryException::class);
        DB::table('farm_knowledge_entries')->insert(['id' => (string) str()->uuid(), 'version' => 9] + $copy);
    }

    public function test_past_its_day_the_doses_are_hidden_and_a_second_check_brings_them_back(): void
    {
        Carbon::setTestNow('2026-12-23 06:00:00');
        $entry = $this->publishedEntry();
        $this->assertSame('2027-12-23', $entry->check_again_on->toDateString());
        $this->signInAdmin(['agronomist']);
        $told = fn () => DB::table('notifications')->where('type', 'farm_knowledge.for_admin')->where('channel', 'in_app')->count();
        $before = $told();

        Carbon::setTestNow('2027-12-01 06:00:00');
        Entries::run();
        Entries::run();
        $this->assertSame($before + 1, $told(), 'Told once that the day comes near.');
        $this->assertTrue($entry->refresh()->mayShowDose());

        // Over the day: hidden at once, before the nightly job ran.
        Carbon::setTestNow('2027-12-24 00:30:00');
        $this->assertFalse($entry->mayShowDose());
        $this->assertNull(Knowledge::find($entry->id));
        Entries::run();
        $this->assertSame('outdated', $entry->refresh()->state);
        $this->assertSame($before + 2, $told());

        $this->refused('own_entry', fn () => Entries::recheck($entry, 'লেখক', 'কর্মকর্তা', $this->writer));
        $entry = Entries::recheck($entry, 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা', $this->checker);
        $this->assertSame(['published', '2028-12-24'], [$entry->state, $entry->check_again_on->toDateString()]);
        $this->assertNotNull(Knowledge::find($entry->id));
    }

    public function test_withdrawn_is_gone_at_once_and_may_be_written_anew(): void
    {
        $entry = $this->publishedEntry();
        Entries::withdraw($entry, 'মাত্রা ভুল', $this->writer);
        $this->assertNull(Knowledge::find($entry->id));
        $this->assertSame([], Knowledge::menu($this->crop()->getKey()));
        $this->refused('not_shown', fn () => Entries::recheck($entry, 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা', $this->checker));
        $this->assertSame(2, Entries::newVersion($entry, $this->writer)->version);
    }

    public function test_the_menu_for_the_ai_holds_no_treatment(): void
    {
        $this->publishedEntry();
        $menu = Knowledge::menu($this->crop()->getKey());
        $this->assertSame(['key', 'name', 'signs'], array_keys($menu[0]));
        $this->assertStringContainsString('পাতায় বাদামি দাগ', $menu[0]['signs']);
        $this->assertStringNotContainsString('Testazole', json_encode($menu));
        $this->assertNull(Knowledge::byKey('test-spot', $this->crop('potato')->getKey()));
        $this->assertNull(Knowledge::find('no-uuid'));
    }

    public function test_pictures_are_shared_by_versions_and_go_with_the_last(): void
    {
        Storage::fake(config('hisabdali.documents.disk', 'local'));
        $data = ['caption' => 'পাতার দাগ', 'taken_by' => 'পরীক্ষক', 'right' => 'own', 'right_note' => null];
        $entry = $this->draftEntry();
        KnowledgeSettings::fake(['photos_max' => 1]);
        $photo = Entries::addPhoto($entry, UploadedFile::fake()->image('a.jpg', 2400, 1600), $data, $this->writer);
        $this->assertSame([1200, 800], [$photo->width, $photo->height]);
        $this->refused('photos_max', fn () => Entries::addPhoto($entry, UploadedFile::fake()->image('b.jpg'), $data, $this->writer));
        $this->refused('photo', fn () => Entries::addPhoto($entry, UploadedFile::fake()->create('c.jpg', 5), $data, $this->writer));

        $this->checker = User::factory()->create();
        $entry = Entries::publish(Entries::send($entry->refresh(), $this->writer), 'ড. পরীক্ষক', 'কৃষি কর্মকর্তা', $this->checker);
        $new = Entries::newVersion($entry, $this->writer);
        $this->assertSame(2, KnowledgePhoto::query()->where('path', $photo->path)->count());
        Entries::delete($new);
        $this->assertTrue(KnowledgePhotos::disk()->exists($photo->path));

        $only = Entries::addPhoto($draft = $this->draftEntry(['name_en' => 'Other']), UploadedFile::fake()->image('d.png'), $data, $this->writer);
        Entries::removePhoto($draft, (string) $only->id, $this->writer);
        $this->assertFalse(KnowledgePhotos::disk()->exists($only->path));
        $this->assertFalse(KnowledgePhotos::disk()->exists(KnowledgePhotos::small($only->path)));
    }

    public function test_the_reckoner_is_exact_and_only_where_units_fit(): void
    {
        app()->setLocale('en');
        $t = fn (array $with) => (new KnowledgeTreatment)->forceFill($this->dose($with));

        $sum = Reckoner::of($t([]), '33');
        $this->assertSame(['132 ml', '66 litres'], [$sum['amount'], $sum['water']]);
        $this->assertSame(['Water: 33 decimal × 2 litres = 66 litres', 'Medicine: 66 litres × 2 ml = 132 ml'], $sum['sums']);

        // A third of a bigha: 11 of 33; a range; cut, never rounded up.
        $sum = Reckoner::of($t(['dose_per' => 'bigha', 'dose_from' => '100', 'dose_to' => '150', 'dose_unit' => 'gram', 'water_litre' => null, 'water_per' => null]), '11');
        $this->assertSame('33.33 – 50 g', $sum['amount']);
        $this->assertNull($sum['water']);
        $this->assertSame('0.333 kg', Reckoner::of($t(['dose_per' => 'acre', 'dose_from' => '1', 'dose_unit' => 'kg']), '33.333')['amount']);

        $this->assertNull(Reckoner::of($t(['water_litre' => null]), '33'), 'No water for land in the entry.');
        $this->assertNull(Reckoner::of($t(['dose_per' => 'kg_seed']), '33'));
        $this->assertNull(Reckoner::of($t(['registered' => false]), '33'));
        $this->assertNull(Reckoner::of($t([]), '0'));
    }

    #[DataProvider('doses')]
    public function test_a_dose_among_words_is_found(string $text, bool $found): void
    {
        $this->assertSame($found, DoseWords::found($text), $text);
    }

    public static function doses(): array
    {
        return [
            ['প্রতি লিটার পানিতে ২ মিলি মিশিয়ে দিন', true], ['২ গ্রাম/লিটার হারে', true], ['Mix 2.5 ml per litre', true], ['প্রতি শতকে ১০-১৫ গ্রাম', true], ['দুই মিলি প্রতি লিটার পানিতে', true], ['10gm in 1 litre water', true],
            ['২ মি.লি. প্রতি লিটারে', true], ['আক্রান্ত পাতা তুলে পুড়িয়ে ফেলুন', false], ['৩ ইঞ্চি পানি ধরে রাখুন', false], ['৭ দিন পর আবার দেখুন', false], ['প্রতি সপ্তাহে জমি ঘুরে দেখুন', false], ['৫ গ্রামের কৃষক একসঙ্গে', false],
        ];
    }
}
