<?php

namespace App\Modules\Locations\Tests;

use App\Models\AuditLog;
use App\Models\Union;
use App\Models\Upazila;
use App\Models\Village;
use App\Modules\Locations\Jobs\ApplyLocationImport;
use App\Modules\Locations\Jobs\ValidateLocationImport;
use App\Modules\Locations\Models\LocationImport;
use App\Modules\Locations\Support\Import\ImportException;
use App\Modules\Locations\Support\Import\ImportLevels;
use App\Modules\Locations\Support\Import\PlaceImports;
use App\Modules\Locations\Support\LocationsVersion;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M03.05 (batch 50): the import of places, SRS Part 2a: AC-M03.05-01 to 03, FR-M03.05-01 to 06, BR-M03.05-01 to 03. */
class LocationImportTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    private const HEAD = 'type,geo_code,parent_geo_code,parent_name_bn,name_bn,name_en,lat,lng,valid_from,district_geo_code,police';

    private array $tree;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->tree = $this->locationTree();
        $this->signInAdmin(['operations']);
    }

    /** @param array<string, mixed> $form */
    private function send(string $csv, string $level = 'union', array $form = [])
    {
        return $this->post(route('admin.location_imports.store'), $form + [
            'level_type' => $level, 'scope' => 'district:'.$this->tree['district']->id, 'source' => 'bbs', 'source_note' => 'BBS ২০২২, পরীক্ষা', 'file' => UploadedFile::fake()->createWithContent('list.csv', $csv),
        ]);
    }

    private function bring(string $csv, string $level = 'union', array $form = []): LocationImport
    {
        $this->send($csv, $level, $form)->assertSessionHasNoErrors()->assertRedirect();

        return LocationImport::query()->latest('id')->firstOrFail();
    }

    private function apply(LocationImport $import, array $form = []): LocationImport
    {
        $this->post(route('admin.location_imports.apply', $import->id), $form)->assertRedirect(route('admin.location_imports.show', $import->id));

        return $import->refresh();
    }

    /** AC-M03.05-01 with BR-M03.05-01's numbers: 600 rows, 395 there; 212 new, 3 renamed, 385 the same, 7 not in the file. */
    public function test_the_example_of_the_srs(): void
    {
        $this->tree['village']->delete();
        $union = $this->tree['union'];
        $union->update(['geo_code' => '30267201']);
        for ($i = 1; $i <= 395; $i++) {
            $row[] = ['id' => (string) \Illuminate\Support\Str::uuid7(), 'union_id' => $union->id, 'type' => 'village', 'name_bn' => $bn = 'গ্রাম '.\App\Support\Display::digits((string) $i), 'name_key' => Village::nameKey($bn), 'geo_code' => $i <= 3 ? '3026720100'.$i : null, 'status' => 'active'];
        }
        DB::table('villages')->insert($row);
        $csv = "type;geo_code;parent_geo_code;name_bn\r\n"; // semicolons, other line ends, Bangla digits, few columns
        for ($i = 1; $i <= 3; $i++) {
            $csv .= 'village;'.strtr('3026720100'.$i, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])).";30267201;নতুন নাম {$i}\r\n";
        }
        for ($i = 4; $i <= 388; $i++) {
            $csv .= "village;;৩০২৬৭২০১;গ্রাম {$i}\r\n";
        }
        for ($i = 1; $i <= 212; $i++) {
            $csv .= "village;;30267201;পাড়া {$i}\r\n";
        }

        $before = LocationsVersion::current();
        $import = $this->bring("\xEF\xBB\xBF".$csv, 'village', ['scope' => 'union:'.$union->id]);
        $this->assertSame('ready', $import->status, (string) $import->reason);
        $this->assertSame([212, 3, 0, 385, 0, 7, 600], [...array_map($import->counted(...), ['new', 'renamed', 'moved', 'unchanged', 'error', 'missing']), $import->rows_total]);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('তুলনা তৈরি: নতুন ২১২, নাম বদল ৩, স্থান বদল ০, অনুপস্থিত ৭')->assertSee('তালিকায় বসান');
        $this->assertSame(395, Village::count());

        $this->assertSame('applied', $this->apply($import)->status, (string) $import->reason);
        $this->assertSame(607, Village::active()->count());
        $first = Village::where('geo_code', '30267201001')->sole();
        $this->assertSame(['নতুন নাম ১', ['গ্রাম ১']], [$first->name_bn, $first->former_names]);
        $this->assertSame($before + 1, LocationsVersion::current());
        // One line for each changed place and one for the import, under the admin's name.
        $this->assertSame([212, 3, 1], array_map(fn ($e) => AuditLog::where('event', $e)->where('actor_type', 'admin')->count(), ['core.location.location.created', 'core.location.location.renamed', 'core.location.import.applied']));
        $this->assertSame(['গ্রাম ১', 'নতুন নাম ১'], AuditLog::where('event', 'core.location.location.renamed')->where('subject_id', $first->id)->sole()->changes['name_bn']);
    }

    /** AC-M03.05-02 and BR-M03.05-02: every kind of fault, each with its row in the file of errors. */
    public function test_rows_with_errors_are_named_and_nothing_can_be_applied(): void
    {
        $csv = self::HEAD."\n".implode("\n", [
            'union,,999999,,ভাকুর্তা,Bhakurta,,,,,',               // 2: no such parent
            'union,,3026,,ভাকুর্তা,Bhakurta,,,,,',                 // 3: a district is no parent of a union
            'union,,302672,,Bhakurta,Bhakurta,,,,,',                // 4: no Bangla
            'union,,302672,,বিরুলিয়া,Birulia,51.5,0.1,,,',         // 5: outside
            'village,,302672,,বনগাঁও,Bongaon,,,,,',                 // 6: other kind
            'union,302672x,302672,,ধামসোনা,Dhamsona,,,,,',          // 7: no digits
            'union,99,302672,,কাউন্দিয়া,Kaundia,,,,,',             // 8: not under the parent's code
            'union,,302672,,শিমুলিয়া,Shimulia,,,,,',               // 9: good
            'union,,302672,,শিমুলিয়া ,Shimulia,,,,,',              // 10: twice
            'union,,,,ইয়ারপুর,Yearpur,,,,,',                       // 11: no parent
            'union,,,সাভার,পাথালিয়া,পাথালিয়া,,,01-07-2026,,DMP',  // 12: name, date, police
        ])."\n";
        $import = $this->bring($csv);
        $this->assertSame(['invalid', 10, 1], [$import->status, $import->counted('error'), $import->counted('new')]);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('১০টি সারিতে ভুল আছে')->assertDontSee('তালিকায় বসান');

        $errors = $this->get(route('admin.location_imports.file', [$import->id, 'errors']))->assertOk()->streamedContent();
        foreach ([2 => '999999', 3 => '3026', 4 => 'বাংলা অক্ষরে', 5 => 'বাইরে', 10 => '৯ নম্বর', 11 => 'নেই', 12 => '2026-07-01'] as $row => $word) {
            $this->assertMatchesRegularExpression('/^'.$row.',.*'.preg_quote($word, '/').'/mu', $errors);
        }

        $this->post(route('admin.location_imports.apply', $import->id))->assertRedirect()->assertSessionHas('error');
        $this->assertSame(2, Union::count());
        // An invalid file may be mended and come again; the same one too.
        $this->bring($csv);
    }

    /** AC-M03.05-03. */
    public function test_a_database_error_in_the_middle_leaves_nothing_behind(): void
    {
        $import = $this->bring(self::HEAD."\nunion,,302672,,এক,Ek,,,,,\nunion,,302672,,দুই,Dui,,,,,\n");
        DB::unprepared("create function no_dui() returns trigger as \$\$ begin if NEW.name_en = 'Dui' then raise exception 'no'; end if; return NEW; end; \$\$ language plpgsql; create trigger no_dui before insert on unions for each row execute function no_dui();");
        $this->assertSame('failed', $this->apply($import)->status);
        $this->assertSame([2, 0, 0], [Union::count(), LocationsVersion::current(), AuditLog::where('event', 'like', 'core.location.location.%')->count()]);
        $this->assertSame(1, AuditLog::where('event', 'core.location.import.failed')->count());
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('কিছুই বদলায়নি')->assertDontSee('raise')->assertSee('আবার চেষ্টা করুন');

        DB::unprepared('drop trigger no_dui on unions');
        $this->assertSame('applied', $this->apply($import)->status);
        $this->assertSame(4, Union::count());
    }

    public function test_names_change_places_and_a_place_moves_with_what_is_below(): void
    {
        $savar = $this->tree['savar'];
        $a = $this->tree['union'];
        $a->update(['geo_code' => '30267201']);
        $b = Union::create(['upazila_id' => $savar->id, 'type' => 'union', 'name_bn' => 'বিরুলিয়া', 'name_en' => 'Birulia', 'geo_code' => '30267202']);
        $c = Union::create(['upazila_id' => $savar->id, 'type' => 'union', 'name_bn' => 'সোমভাগ', 'name_en' => 'Sombhag', 'geo_code' => '30261401']);

        $import = $this->bring(self::HEAD."\nunion,30267201,302672,,বিরুলিয়া,Birulia,,,,,\nunion,30267202,302672,,আশুলিয়া,Ashulia,,,,,\nunion,30261401,302614,,সোমভাগ,Sombhag,,,,,\n");
        $this->assertSame(['ready', 2, 1, 0], [$import->status, $import->counted('renamed'), $import->counted('moved'), $import->counted('missing')]);
        $this->assertStringContainsString('parent: সাভার, ঢাকা,"parent: ধামরাই', str_replace('"parent: সাভার, ঢাকা"', 'parent: সাভার, ঢাকা', $this->get(route('admin.location_imports.file', [$import->id, 'diff']))->streamedContent()));
        // Batch 51: names that go to a neighbour need their own tick.
        $this->assertSame('applied', $this->apply($import, ['swaps' => '1'])->status);
        $this->assertSame(['বিরুলিয়া', 'আশুলিয়া', $this->tree['dhamrai']->id], [$a->refresh()->name_bn, $b->refresh()->name_bn, $c->refresh()->upazila_id]);
        $this->assertSame('জামগড়া, বিরুলিয়া, সাভার, ঢাকা', $this->tree['village']->refresh()->displayLabel());

        // A name another place keeps is refused.
        $import = $this->bring(self::HEAD."\nunion,30267201,302672,,আশুলিয়া,Ashulia,,,,,\n");
        $this->assertSame(['invalid', 1], [$import->status, $import->counted('error')]);
    }

    /** Two upazilas of one name: the district or the code above tells them apart. */
    public function test_a_parent_by_its_name(): void
    {
        $other = \App\Models\District::create(['division_id' => $this->tree['division']->id, 'key' => 'gazipur', 'name_bn' => 'গাজীপুর', 'name_en' => 'Gazipur', 'geo_code' => '3033']);
        $twin = Upazila::create(['district_id' => $other->id, 'type' => 'upazila', 'name_bn' => 'সাভার', 'name_en' => 'Savar']);
        $row = fn (string $code, string $district) => self::HEAD."\nunion,,{$code},সাভার,নতুন ইউনিয়ন,Notun,,,,{$district},\n";

        $this->assertSame('invalid', $this->bring($row('', ''), 'union', ['scope' => 'country'])->status);
        $import = $this->bring($row('', '৩০৩৩'), 'union', ['scope' => 'country']);
        $this->assertSame('applied', $this->apply($import)->status);
        $this->assertSame($twin->id, Union::where('name_en', 'Notun')->sole()->upazila_id);
        // The code of the parent is not in the list, but begins like its district's.
        $import = $this->bring($row('302699', ''), 'union', ['scope' => 'country']);
        $this->assertSame(['ready', 1], [$import->status, $import->counted('new')]);
        // Inside a chosen upazila the parent needs no column at all.
        $this->assertSame('ready', $this->bring("type,name_bn\nunion,আরেকটা\n", 'union', ['scope' => 'upazila:'.$twin->id])->status);
        // A place outside the chosen one is an error.
        $this->assertSame('invalid', $this->bring($row('', '3033'))->status);
    }

    public function test_what_an_admin_retired_or_renamed_stays(): void
    {
        $this->tree['pourashava']->forceFill(['status' => 'retired'])->save();
        $this->tree['union']->update(['name_bn' => 'আশুলিয়া নতুন']);
        $import = $this->bring(self::HEAD."\nunion,30267201,302672,,আশুলিয়া,Ashulia,,,,,\n");
        $this->assertSame(['ready', 1, 0], [$import->status, $import->counted('filled'), $import->counted('new')]);
        $this->apply($import);
        $this->assertSame(['আশুলিয়া নতুন', '30267201'], [$this->tree['union']->refresh()->name_bn, $this->tree['union']->geo_code]);

        $import = $this->bring(self::HEAD."\npourashava,,302672,,সাভার পৌরসভা,Savar Pourashava,,,,,\n", 'pourashava');
        $this->assertSame(['ready', 1], [$import->status, $import->counted('unchanged')]);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('নতুন কিছু নেই')->assertDontSee('তালিকায় বসান')->assertSee('বাতিল বা একত্র করা আছে');
    }

    /** BR-M03.05-03 and the comparison an admin saw. */
    public function test_two_at_once_and_a_change_in_between(): void
    {
        $one = $this->bring(self::HEAD."\nunion,,302672,,এক,Ek,,,,,\n");
        $two = $this->bring(self::HEAD."\nunion,,302672,,দুই,Dui,,,,,\n");

        Queue::fake();
        $this->apply($one);
        Queue::assertPushedOn('imports', ApplyLocationImport::class);
        $this->post(route('admin.location_imports.apply', $two->id))->assertSessionHas('error', 'আরেকটা ফাইল বসানো হচ্ছে। শেষ হলে চেষ্টা করুন।');
        $this->post(route('admin.location_imports.apply', $one->id))->assertSessionHas('error');
        $this->post(route('admin.location_imports.cancel', $one->id))->assertSessionHas('error');
        $this->get(route('admin.location_imports.show', $one->id))->assertOk()->assertSee('বসানো হচ্ছে');
        PlaceImports::apply($one->id);
        PlaceImports::apply($one->id); // the same job a second time
        $this->assertSame(['applied', 3], [$one->refresh()->status, Union::count()]);

        // Somebody added the same union by hand: nothing is written before the admin has seen the new comparison.
        Union::create(['upazila_id' => $this->tree['savar']->id, 'type' => 'union', 'name_bn' => 'দুই']);
        PlaceImports::startApply($two->refresh(), null);
        PlaceImports::apply($two->id);
        $this->assertSame(['ready', 0, 1], [$two->refresh()->status, $two->counted('new'), $two->counted('filled')]);
        $this->assertStringContainsString('নতুন করে তুলনা', $two->reason);
        $this->assertNull(Union::where('name_bn', 'দুই')->sole()->name_en);
        $this->post(route('admin.location_imports.cancel', $two->id))->assertSessionHas('success');
        $this->assertSame('cancelled', $two->refresh()->status);
    }

    public function test_the_scheduler_takes_up_what_no_worker_took(): void
    {
        Queue::fake();
        $import = $this->bring(self::HEAD."\nunion,,302672,,এক,Ek,,,,,\n");
        Queue::assertPushedOn('imports', ValidateLocationImport::class);
        $this->assertSame('uploaded', $import->status);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('অপেক্ষায় আছে');
        $this->assertFalse(PlaceImports::waiting());
        $this->travel(3)->minutes();
        $this->artisan('hisab:locations-import', ['--waiting' => true])->assertSuccessful();
        $this->assertSame('ready', $import->refresh()->status);
        // A worker that died in the middle wrote nothing: the admin may press again.
        $import->forceFill(['status' => 'applying', 'started_at' => now()->subHour()])->save();
        $this->assertTrue(PlaceImports::waiting());
        PlaceImports::runWaiting();
        $this->assertSame('failed', $import->refresh()->status);
        $this->assertSame(2, Union::count());
    }

    public function test_a_new_name_of_an_upazila_reaches_the_drop_downs(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $this->signInAdmin(['operations']);
        $user->forceFill(['district' => 'dhaka', 'upazila' => 'সাভার'])->save();
        $this->assertContains('সাভার', Upazilas::names('dhaka'));

        $import = $this->bring(self::HEAD."\nupazila,302672,3026,,সাভার মহানগর,Savar,23.9,90.3,,,\nupazila,,3026,,নতুন উপজেলা,Notun,,,,,\n", 'upazila', ['scope' => '']);
        $this->assertSame([1, 1, 1], [$import->counted('renamed'), $import->counted('businesses'), $import->counted('people')]);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('১টি ব্যবসা ও ১ জন মানুষের ঠিকানায়');
        $this->apply($import);
        $this->assertSame(['নতুন উপজেলা', 'সাভার মহানগর'], array_values(array_diff(Upazilas::names('dhaka'), ['ধামরাই'])));
        $this->assertTrue(Upazilas::valid('dhaka', $business->fresh()->upazila));
        // The place of today has its police only as a thana; a missing English name is an error.
        $this->assertSame('invalid', $this->bring(self::HEAD."\nupazila,,3026,,আরেক উপজেলা,,,,,,\n", 'upazila', ['scope' => ''])->status);
        $this->apply($thanas = $this->bring(self::HEAD."\nthana,,3026,,ধানমন্ডি,Dhanmondi,,,,,dmp\n", 'thana', ['scope' => '']));
        $this->assertSame(['applied', 'DMP'], [$thanas->status, Upazila::where('type', 'thana')->sole()->police]);
        $this->assertNotContains('ধানমন্ডি', Upazilas::names('dhaka'));
    }

    public function test_files_that_are_refused(): void
    {
        $good = self::HEAD."\nunion,,302672,,এক,Ek,,,,,\n";
        $this->bring($good);
        $this->send($good)->assertSessionHasErrors(['file' => 'এই ফাইলটি আগেই আপলোড হয়েছে']);
        $this->send("name\nx\n")->assertSessionHasErrors('file');
        $this->send('')->assertSessionHasErrors('file');
        $this->send("\xFF\xFEt\0y\0")->assertSessionHasErrors('file');
        config(['hisabdali.locations.import.max_rows' => 1]);
        $this->send($good."union,,302672,,দুই,Dui,,,,,\n")->assertSessionHasErrors('file');
        config(['hisabdali.locations.import.max_rows' => 100]);
        $this->assertSame(['invalid', 'ফাইলে কোনো সারি নেই'], array_values($this->bring(self::HEAD."\n")->only(['status', 'reason'])));
        // What the form asks: a place, a source with words, a CSV file.
        $this->send($good, 'union', ['scope' => '', 'source' => 'web', 'source_note' => 'BBS', 'file' => UploadedFile::fake()->create('list.xlsx', 1)])->assertSessionHasErrors(['scope', 'source', 'source_note', 'file']);
        $this->send($good, 'thana')->assertSessionHasNoErrors();
        $this->send($good, 'union', ['scope' => 'village:'.$this->tree['village']->id])->assertSessionHasErrors('scope');
        $this->send($good, 'upazila', ['scope' => 'upazila:'.$this->tree['savar']->id])->assertSessionHasErrors('scope');
        $this->send($good, 'union', ['scope' => ['x']])->assertSessionHasErrors('scope');
        $this->tree['savar']->forceFill(['status' => 'retired'])->save();
        $this->send($good, 'union', ['scope' => 'upazila:'.$this->tree['savar']->id])->assertSessionHasErrors('scope');
    }

    public function test_only_the_right_admins_and_every_page_in_english(): void
    {
        $import = $this->bring(self::HEAD."\nunion,,302672,,=এক,Ek,,,,,\nunion,,999,,দুই,Dui,,,,,\n");
        $pages = [route('admin.location_imports.index'), route('admin.location_imports.create', ['scope' => 'upazila:'.$this->tree['savar']->id, 'level' => 'union']), route('admin.location_imports.show', $import->id), route('admin.locations.index')];

        foreach (['en', 'bn'] as $locale) {
            foreach ($pages as $page) {
                $this->withSession(['locale' => $locale])->get($page)->assertOk()->assertDontSee('location_imports.')->assertDontSee('ui.upload');
            }
        }

        $this->get($pages[1])->assertSee('value="upazila:'.$this->tree['savar']->id.'" selected', false)->assertSee('জনশুমারির গ্রামের তালিকা');
        foreach (array_keys(ImportLevels::ALL) as $level) {
            $sample = $this->get(route('admin.location_imports.sample', $level))->assertOk()->streamedContent();
            $this->assertStringContainsString(implode(',', ImportLevels::COLUMNS), $sample);
        }
        // A cell like a formula is only text in the files we give.
        $this->assertStringContainsString("'=এক", $this->get(route('admin.location_imports.file', [$import->id, 'diff']))->streamedContent());

        $this->signInAdmin(['support']);
        foreach ($pages as $i => $page) {
            $this->get($page)->assertStatus($i === 3 ? 200 : 403);
        }
        $this->post(route('admin.location_imports.apply', $import->id))->assertForbidden();
        $this->get(route('admin.location_imports.file', [$import->id, 'file']))->assertForbidden();
        $this->get($pages[3])->assertDontSee($pages[0]);
    }

    public function test_the_command(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'places').'.csv';
        file_put_contents($file, self::HEAD."\nunion,,302672,,এক,Ek,,,,,\n");
        $this->artisan('hisab:locations-import', ['file' => $file, '--level' => 'union'])->assertExitCode(2);
        $this->artisan('hisab:locations-import', ['file' => $file, '--level' => 'union', '--source' => 'bbs', '--note' => 'BBS 2022', '--apply' => true])->assertSuccessful();
        $this->assertSame(3, Union::count());
        $this->artisan('hisab:locations-import', ['file' => $file, '--level' => 'union', '--note' => 'BBS 2022'])->assertFailed();
        file_put_contents($file, self::HEAD."\nunion,,1,,দুই,Dui,,,,,\n");
        $this->artisan('hisab:locations-import', ['file' => $file, '--level' => 'union', '--note' => 'BBS 2022', '--apply' => true])->assertFailed();
        $this->assertSame(3, Union::count());
        unlink($file);
    }

    public function test_the_files_go_after_ninety_days(): void
    {
        $import = $this->bring(self::HEAD."\nunion,,302672,,এক,Ek,,,,,\n");
        $path = $import->file_path;
        Storage::disk('local')->assertExists($path);
        $this->assertSame(0, PlaceImports::purgeFiles());
        $this->travel(91)->days();
        $this->assertSame(1, PlaceImports::purgeFiles());
        Storage::disk('local')->assertMissing($path);
        $this->signInAdmin(['operations']);
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertSee('৯০ দিন পেরিয়েছে')->assertDontSee('তালিকায় বসান');
        $this->expectException(ImportException::class);
        PlaceImports::startApply($import->refresh(), null);
    }

    /** 5,000 rows in one go; the 90,000 of the whole country were measured by hand: 4 s to compare, 12 s to write, 105 MB. */
    public function test_a_long_file(): void
    {
        $csv = "type,parent_name_bn,name_bn\n";
        for ($i = 0; $i < 5000; $i++) {
            $csv .= "village,আশুলিয়া,নমুনা গ্রাম {$i}\n";
        }
        $import = $this->bring($csv, 'village');
        $this->assertSame([5000, 1, 5000], [$import->counted('new'), $import->counted('missing'), $import->rows_done]);
        $this->assertSame('applied', $this->apply($import)->status);
        $this->assertSame(5001, Village::count());
    }
}
