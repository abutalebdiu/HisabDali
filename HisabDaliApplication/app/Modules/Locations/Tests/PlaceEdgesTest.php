<?php

namespace App\Modules\Locations\Tests;

use App\Models\Union;
use App\Models\Upazila;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\Locations\Models\LocationImport;
use App\Support\Site\Unions;
use App\Support\Site\Upazilas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Review of batch 50: clumsy and hostile files, old databases, merged places. */
class PlaceEdgesTest extends TestCase
{
    use LocationTree;
    use RefreshDatabase;

    private function send(string $csv, string $level = 'union', string $name = 'list.csv')
    {
        return $this->post(route('admin.location_imports.store'), ['level_type' => $level, 'scope' => 'country', 'source' => 'bbs', 'source_note' => 'Review test', 'file' => UploadedFile::fake()->createWithContent($name, $csv)]);
    }

    private function admin(): array
    {
        $this->withoutVite();
        Storage::fake('local');
        $tree = $this->locationTree();
        $this->signInAdmin(['operations']);

        return $tree;
    }

    public function test_files_that_would_stop_the_server(): void
    {
        $this->admin();
        $head = "type,parent_geo_code,name_bn,name_en\n";
        ini_set('memory_limit', (string) (memory_get_usage() + 100 * 1048576));

        // One line of 19 MB, in the head and further on; a quote that is never closed.
        foreach (['type,name_bn,parent_geo_code'.str_repeat(',a', 9_000_000), $head.str_repeat(',', 19_000_000), $head.'union,302672,"এক,Ek'."\n".str_repeat("union,302672,দুই,Dui\n", 20000)] as $csv) {
            $this->send($csv)->assertSessionHasErrors('file');
        }
        ini_set('memory_limit', '-1');
        $this->assertSame(0, LocationImport::count());
    }

    public function test_odd_letters_end_in_a_message_not_in_a_loop(): void
    {
        $this->admin();
        $head = "type,parent_geo_code,parent_name_bn,name_bn,name_en\n";
        $this->send($head."union,302672,,এ\0ক,Ek\n")->assertSessionHasErrors('file');
        $this->send($head."union,,সা\0ভার,এক,Ek\n")->assertSessionHasErrors('file');
        $this->send($head."union,302672,,\"এ\nক\",Ek\n")->assertSessionHasNoErrors();
        $this->assertSame('invalid', LocationImport::sole()->status);

        // Whatever goes wrong with the report, the file is not taken up again and again.
        $this->send($head."union,302672,,দুই,Dui\n", name: "li\xC3\x28st.csv")->assertRedirect();
        $this->assertSame([0, 0], [LocationImport::where('status', 'validating')->count(), LocationImport::where('status', 'uploaded')->count()]);
    }

    public function test_formulas_and_tags_in_a_file(): void
    {
        $this->admin();
        $head = "type,parent_geo_code,parent_name_bn,name_bn,name_en\n";
        $this->send($head."union,,=cmd|calc!A1,এক,Ek\nunion,,\t@SUM(1),দুই,Dui\nunion,302672,,=1+1 <script>alert(1)</script>তিন,Tin\nunion,302672,,\"\"\"চার\"\"\",Char\n")->assertSessionHasNoErrors();
        $import = LocationImport::sole();
        $this->get(route('admin.location_imports.show', $import->id))->assertOk()->assertDontSee('<script>alert(1)', false);
        foreach (['errors', 'diff'] as $what) {
            foreach (array_slice(explode("\n", trim($this->get(route('admin.location_imports.file', [$import->id, $what]))->streamedContent())), 1) as $line) {
                foreach (str_getcsv($line, ',', '"', '') as $cell) {
                    $this->assertDoesNotMatchRegularExpression('/^\s*[=+@-]/', $cell);
                }
            }
        }
        $this->get('/admin/location_imports/'.$import->id.'/../../.env.csv')->assertNotFound();
        $this->get('/admin/location_imports/'.$import->id.'/config.csv')->assertNotFound();
    }

    /** A place that had a name before, and another one that has it now with a code of its own. */
    public function test_a_former_name_does_not_hide_a_new_place(): void
    {
        $tree = $this->admin();
        $tree['savar']->update(['name_bn' => 'সাভার মহানগর']);
        $this->send("type,geo_code,parent_geo_code,name_bn,name_en\nupazila,302672,3026,সাভার মহানগর,Savar\nupazila,302699,3026,সাভার,Savar North\n", 'upazila')->assertSessionHasNoErrors();
        $import = LocationImport::sole();
        $this->assertSame([0, 1], [$import->counted('error'), $import->counted('new')], json_encode($import->samples, JSON_UNESCAPED_UNICODE));
    }

    /** Batch 49 kept no former names: a place renamed there still has records under the name of the list. */
    public function test_an_upazila_renamed_before_batch_50_keeps_its_people(): void
    {
        $this->seed(LocationSeeder::class);
        DB::table('location_imports')->delete();
        DB::table('unions')->whereNotIn('id', DB::table('villages')->select('union_id'))->delete();
        DB::table('upazilas')->update(['geo_code' => null]);
        $chakaria = Upazila::findByDistrictKey('coxsbazar', 'চকরিয়া');
        DB::table('upazilas')->where('id', $chakaria->id)->update(['name_bn' => 'চকোরিয়া', 'name_key' => Upazila::nameKey('চকোরিয়া')]);

        $this->seed(LocationSeeder::class);

        // The old list wrote "য়" as one letter, and so do the records.
        $old = "চকরি\u{09DF}া";
        $this->assertSame(Upazila::nameKey('চকোরিয়া'), Upazilas::current('coxsbazar', $old));
        $this->assertContains($old, Upazilas::spellings('coxsbazar', 'চকোরিয়া'));
        $this->assertTrue($chakaria->is(Upazila::findByDistrictKey('coxsbazar', $old)));
        $this->assertNotSame([], Unions::of('coxsbazar', $old));
        $this->assertSame('202216', $chakaria->refresh()->geo_code);
    }

    /** A file written by cron as another user could not be removed by the website: an admin's change would not show for an hour. */
    public function test_a_command_keeps_the_names_for_itself(): void
    {
        $tree = $this->locationTree();
        Cache::store('file')->flush();
        config(['cache.default' => 'database']);
        $this->app['env'] = 'production';
        $files = fn () => array_filter(File::allFiles(storage_path('framework/cache/data')), fn ($f) => str_contains($f->getContents(), 'Savar'));

        $this->assertContains('সাভার', Upazilas::names('dhaka'));
        $this->assertSame([], $files());
        DB::enableQueryLog();
        Upazilas::names('dhaka');
        $this->assertSame([], DB::getQueryLog());
        $tree['savar']->update(['name_bn' => 'সাভার নতুন']);
        $this->assertContains('সাভার নতুন', Upazilas::names('dhaka'));

        // The website writes it, and a command reads and forgets it.
        $this->app['env'] = 'testing';
        $this->app->forgetScopedInstances();
        Upazilas::names('dhaka');
        $this->assertCount(1, $files());
        $this->app['env'] = 'production';
        $tree['savar']->update(['name_bn' => 'সাভার মহানগর']);
        $this->assertSame([], $files());
        $this->app['env'] = 'testing';
        Cache::store('file')->flush();
    }

    /** FR-M03.09-02: who lives in a merged place is in the one it went into, also after a second merge. */
    public function test_a_merged_place_leads_to_the_one_it_went_into(): void
    {
        $this->seed(LocationSeeder::class);
        [$a, $b, $c] = array_map(fn (string $n) => Upazila::findByDistrictKey('dhaka', $n), ['দোহার', 'নবাবগঞ্জ', 'সাভার']);
        $a->forceFill(['status' => 'merged', 'replaced_by_id' => $b->id])->save();
        $b->forceFill(['status' => 'merged', 'replaced_by_id' => $c->id])->save();
        $this->assertSame('সাভার', Upazilas::label('dhaka', 'দোহার'));
        $this->assertTrue(Upazilas::valid('dhaka', 'নবাবগঞ্জ'));
        $this->assertNotContains('নবাবগঞ্জ', Upazilas::names('dhaka'));
        $this->assertContains('দোহার', Upazilas::spellings('dhaka', 'সাভার'));
        $this->assertSame(13, count(Unions::of('dhaka', 'দোহার')));

        [$x, $y] = array_map(fn (string $n) => Union::query()->where('upazila_id', $c->id)->where('name_bn', $n)->sole(), ['আশুলিয়া', 'ভাকুর্তা']);
        $x->forceFill(['status' => 'merged', 'replaced_by_id' => $y->id])->save();
        $this->assertSame('ভাকুর্তা', Unions::current('dhaka', 'সাভার', 'আশুলিয়া'));

        // Into another district: only the old name is left to show.
        $c->forceFill(['status' => 'merged', 'replaced_by_id' => Upazila::findByDistrictKey('gazipur', 'কাপাসিয়া')->id])->save();
        $this->assertFalse(Upazilas::valid('dhaka', 'সাভার'));
        $this->assertSame('সাভার', Upazilas::label('dhaka', 'সাভার'));
    }
}
