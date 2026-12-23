<?php

namespace App\Modules\FarmKnowledge\Tests;

use App\Models\User;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Models\KnowledgePhoto;
use App\Modules\FarmKnowledge\Models\KnowledgeReport;
use App\Modules\FarmKnowledge\Support\Entries;
use App\Modules\FarmKnowledge\Support\KnowledgeSettings;
use App\Modules\FarmKnowledge\Support\Reports;
use App\Support\Business\BusinessSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M27.03 The admin pages: writing with Bangla digits, a second person checks, versions, pictures, reports, rules, who may what. Added by hand (batch 25). */
class KnowledgeAdminTest extends TestCase
{
    use KnowledgeTestSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedCrops();
    }

    protected function tearDown(): void
    {
        KnowledgeSettings::fake(null);
        parent::tearDown();
    }

    /** What the form sends: empty rows too, numbers in Bangla digits. */
    private function form(array $with = []): array
    {
        $treatment = array_replace($this->dose(), ['is_medicine' => '1', 'registered' => '1', 'dose_from' => '১.৫', 'dose_to' => '২', 'water_litre' => '২', 'times_max' => '২', 'gap_days' => '১০', 'wait_harvest' => '২১']);
        $blank = array_fill_keys(array_keys($treatment), '') + [];
        $blank['is_medicine'] = '1';

        return array_replace($this->entryData(), [
            'sources' => [['org' => '', 'title' => '', 'year' => '', 'url' => ''], ['org' => 'পরীক্ষা প্রতিষ্ঠান', 'title' => 'পরীক্ষার বই', 'year' => '২০২৪', 'url' => 'https://example.org/book']],
            'treatments' => [$treatment, $blank],
        ], $with);
    }

    public function test_written_by_one_and_published_by_another(): void
    {
        $writer = $this->signInAdmin(['content']);
        $this->get('/admin/farm_knowledge/create')->assertOk()->assertSee('নতুন তথ্য');
        $this->post('/admin/farm_knowledge', $this->form())->assertSessionHasNoErrors();
        $entry = KnowledgeEntry::query()->with('treatments')->sole();
        $this->assertSame(['test-spot', 'draft', 1, [(string) $writer->id]], [$entry->key, $entry->state, $entry->version, $entry->writers]);
        $this->assertSame([1, '1.5000', '2.0000', 21, true], [$entry->treatments->count(), $entry->treatments[0]->dose_from, $entry->treatments[0]->dose_to, $entry->treatments[0]->wait_harvest, $entry->treatments[0]->registered]);
        $this->assertSame([['org' => 'পরীক্ষা প্রতিষ্ঠান', 'title' => 'পরীক্ষার বই', 'year' => 2024, 'url' => 'https://example.org/book']], array_map(fn ($s) => array_replace(['org' => 0, 'title' => 0, 'year' => 0, 'url' => 0], $s), $entry->sources));

        $url = '/admin/farm_knowledge/'.$entry->id;
        $this->get($url)->assertOk()->assertSee('Testazole')->assertSee('যাচাইয়ে পাঠান');
        $this->get($url.'/edit')->assertOk()->assertSee('পরীক্ষার বই');
        $this->put($url, $this->form(['rev' => '১', 'prevention' => 'জমি পরিষ্কার রাখুন']))->assertRedirect($url);
        $this->post($url.'/send')->assertRedirect($url);
        $sure = ['checker_name' => 'ড. রেহানা', 'checker_post' => 'কৃষি কর্মকর্তা, পরীক্ষা অফিস', 'sure' => '1'];
        $this->post($url.'/publish', $sure)->assertForbidden();

        $this->signInAdmin(['agronomist']);
        $this->get($url)->assertOk()->assertSee('যাচাই করে প্রকাশ করুন');
        $this->post($url.'/publish', ['sure' => null] + $sure)->assertSessionHasErrors('sure');
        $this->post($url.'/publish', $sure)->assertSessionHasNoErrors();
        $this->assertSame(['published', 'ড. রেহানা'], [$entry->refresh()->state, $entry->checker_name]);
        $this->get('/admin/farm_knowledge')->assertSee('পরীক্ষার দাগ রোগ');
        $this->get('/admin/farm_knowledge?state=draft')->assertDontSee('পরীক্ষার দাগ রোগ');
        $this->get('/admin/farm_knowledge?q=ছিটা&subject=crop&kind=disease&crop=rice')->assertSee('পরীক্ষার দাগ রোগ');
        $this->get('/admin/farm_knowledge?kind=pest')->assertDontSee('পরীক্ষার দাগ রোগ');
        $this->assertTrue(DB::table('audit_logs')->where('event', 'platform.farm_knowledge.published')->exists());
    }

    public function test_only_those_who_check_hear_of_a_new_one_and_the_writer_hears_when_it_comes_back(): void
    {
        $checker = $this->signInAdmin(['agronomist']);
        $writer = $this->signInAdmin(['content']);
        $told = fn (User $u) => DB::table('notifications')->where('type', 'farm_knowledge.for_admin')->where('user_id', $u->id)->where('channel', 'in_app')->count();
        $this->post('/admin/farm_knowledge', $this->form());
        $entry = KnowledgeEntry::query()->sole();
        $this->post('/admin/farm_knowledge/'.$entry->id.'/send')->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [$told($checker), $told($writer)]);
        Entries::giveBack($entry, 'সূত্রের সাল দেখুন', $checker);
        $this->assertSame([1, 1], [$told($checker), $told($writer)]);
        $this->get('/admin/farm_knowledge/'.$entry->id)->assertSee('সূত্রের সাল দেখুন');
    }

    public function test_the_own_words_cannot_be_published_even_by_a_super_admin(): void
    {
        $this->signInAdmin(['super']);
        $this->post('/admin/farm_knowledge', $this->form());
        $url = '/admin/farm_knowledge/'.KnowledgeEntry::query()->value('id');
        $this->post($url.'/send');
        $this->get($url)->assertSee('তাই অন্য একজন যাচাই করবেন')->assertDontSee('যাচাই করে প্রকাশ করুন');
        $this->post($url.'/publish', ['checker_name' => 'ড. নিজে', 'checker_post' => 'কৃষি কর্মকর্তা', 'sure' => '1'])->assertSessionHasErrors('state');
        $this->assertSame('in_check', KnowledgeEntry::query()->value('state'));
        $this->post($url.'/back', ['back_note' => 'আরেকবার দেখি'])->assertSessionHasNoErrors();
        $this->assertSame('draft', KnowledgeEntry::query()->value('state'));
    }

    public function test_what_the_form_refuses(): void
    {
        $this->signInAdmin(['content']);
        $post = fn (array $with) => $this->post('/admin/farm_knowledge', $this->form($with));
        $post(['first_steps' => 'প্রতি লিটার পানিতে ২ মিলি মিশিয়ে দিন'])->assertSessionHasErrors('first_steps');
        $post(['signs' => ['leaf' => 'দাগ হলে 2 gm per litre']])->assertSessionHasErrors('signs.leaf');
        $post(['name_en' => 'বাংলা'])->assertSessionHasErrors('name_en');
        $post(['sources' => [3 => ['org' => 'ক', 'title' => '', 'year' => '2024', 'url' => 'javascript:alert(1)']]])->assertSessionHasErrors(['sources.3.title', 'sources.3.url']);
        $post(['treatments' => [array_replace($this->dose(), ['is_medicine' => '1', 'registered' => '1', 'dose_from' => '5', 'dose_to' => '2'])]])->assertSessionHasErrors('treatments.0.dose_to');
        $post(['treatments' => [array_replace($this->dose(), ['is_medicine' => '1', 'registered' => '1', 'dose_per' => 'kg_weight'])]])->assertSessionHasErrors('treatments.0.dose_per');
        $post(['months' => ['13']])->assertSessionHasErrors('months.0');
        $this->assertSame(0, KnowledgeEntry::query()->count());

        // The words typed stay in the form after a refusal.
        $this->from('/admin/farm_knowledge/create')->post('/admin/farm_knowledge', $this->form(['name_en' => '']));
        $this->get('/admin/farm_knowledge/create')->assertSee('Testazole')->assertSee('পরীক্ষার বই');
    }

    public function test_a_draft_changed_by_somebody_else_in_between(): void
    {
        $entry = $this->draftEntry();
        $this->signInAdmin(['content']);
        Entries::save($entry, $this->entryData(), [], 1, $this->writer);
        $this->followingRedirects()->from('/admin/farm_knowledge/'.$entry->id.'/edit')->put('/admin/farm_knowledge/'.$entry->id, $this->form(['rev' => '1']))->assertSee('এর মধ্যে আরেকজন এই খসড়া বদলেছেন');
    }

    public function test_pictures_need_a_name_and_a_right(): void
    {
        Storage::fake(config('hisabdali.documents.disk', 'local'));
        $entry = $this->draftEntry();
        $this->signInAdmin(['content']);
        $url = '/admin/farm_knowledge/'.$entry->id.'/photos';
        $file = fn () => UploadedFile::fake()->image('a.jpg', 400, 300);
        $this->post($url, ['photo' => $file(), 'taken_by' => '', 'right' => 'open', 'right_note' => ''])->assertSessionHasErrors(['taken_by', 'right_note']);
        $this->post($url, ['photo' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), 'taken_by' => 'ক', 'right' => 'own'])->assertSessionHasErrors('photo');
        $this->post($url, ['photo' => $file(), 'taken_by' => 'আলোকচিত্রী', 'right' => 'open', 'right_note' => 'CC BY 4.0'])->assertSessionHasNoErrors();
        $photo = KnowledgePhoto::query()->sole();
        $this->get($url.'/'.$photo->id)->assertOk();
        $this->get('/admin/farm_knowledge/'.$entry->id)->assertSee('আলোকচিত্রী')->assertSee('/admin/farm_knowledge/'.$entry->id.'/photos/'.$photo->id);
        $this->get('/admin/farm_knowledge/'.$this->draftEntry(['name_en' => 'Other'])->id.'/photos/'.$photo->id)->assertNotFound();
        $this->delete($url.'/'.$photo->id)->assertSessionHasNoErrors();
        $this->assertSame(0, KnowledgePhoto::query()->count());
    }

    public function test_new_version_withdrawing_and_checking_again(): void
    {
        $entry = $this->publishedEntry();
        $url = '/admin/farm_knowledge/'.$entry->id;
        $this->signInAdmin(['agronomist']);
        $this->get($url.'/edit')->assertRedirect($url);
        $this->put($url, $this->form(['rev' => $entry->rev]))->assertSessionHasErrors('state');
        $this->post($url.'/recheck', ['checker_name' => 'ড. নতুন', 'checker_post' => 'কৃষি কর্মকর্তা', 'sure' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('ড. নতুন', $entry->refresh()->checker_name);

        $this->post($url.'/version');
        $new = KnowledgeEntry::query()->where('version', 2)->sole();
        $this->get('/admin/farm_knowledge/'.$new->id.'/edit')->assertOk()->assertSee('এবার কী বদলানো হলো');
        $this->get($url)->assertOk()->assertSee('সংস্করণ ২');

        $this->post($url.'/withdraw', ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post($url.'/withdraw', ['reason' => 'মাত্রায় ভুল পাওয়া গেছে'])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('মাত্রায় ভুল পাওয়া গেছে');
        $this->delete('/admin/farm_knowledge/'.$new->id)->assertSessionHasNoErrors();
        $this->delete($url)->assertSessionHasErrors('state');
        $this->assertSame(1, KnowledgeEntry::query()->count());
    }

    public function test_reports_name_the_business_and_never_a_number(): void
    {
        $entry = $this->publishedEntry();
        $farmer = User::factory()->create();
        $farm = BusinessSetup::create($farmer, ['name' => 'পরীক্ষার খামার', 'type' => 'farm', 'district' => 'dhaka', 'upazila' => 'সাভার']);
        Reports::write($entry, $farm, $farmer, 'দাগের রং ভুল');
        $this->signInAdmin(['content']);
        $this->get('/admin/farm_knowledge/reports')->assertOk()->assertSee('দাগের রং ভুল')->assertSee('পরীক্ষার খামার')->assertDontSee(substr($farmer->mobile, -8));
        $this->get('/admin/farm_knowledge')->assertSee('১ টি ভুল জানানো হয়েছে');
        $this->patch('/admin/farm_knowledge/reports/'.KnowledgeReport::query()->value('id'), ['note' => 'ঠিক করা হবে'])->assertSessionHasNoErrors();
        $this->get('/admin/farm_knowledge/reports')->assertDontSee('দাগের রং ভুল');
        $this->get('/admin/farm_knowledge/reports?show=done')->assertSee('ঠিক করা হবে');

        $this->travel(13)->months();
        Reports::purge();
        $this->assertSame(0, KnowledgeReport::query()->count());
    }

    public function test_the_rules_are_for_those_who_check(): void
    {
        $this->signInAdmin(['content']);
        $this->get('/admin/farm_knowledge/settings')->assertOk()->assertSee('শুধু যাচাইকারী');
        $values = ['check_months' => '৬', 'remind_days' => '১৫', 'photos_max' => '৪', 'reports_a_day' => '৩'];
        $this->put('/admin/farm_knowledge/settings', $values)->assertForbidden();
        $this->signInAdmin(['agronomist']);
        $this->put('/admin/farm_knowledge/settings', ['check_months' => '0'] + $values)->assertSessionHasErrors('check_months');
        $this->put('/admin/farm_knowledge/settings', $values)->assertSessionHasNoErrors();
        KnowledgeSettings::fake(null);
        $this->assertSame(6, KnowledgeSettings::get('check_months'));
    }

    public function test_others_do_not_get_in(): void
    {
        $entry = $this->draftEntry();
        $this->signInAdmin(['finance']);
        foreach (['', '/create', '/reports', '/settings', '/'.$entry->id] as $page) {
            $this->get('/admin/farm_knowledge'.$page)->assertForbidden();
        }
    }

    public function test_in_english_no_word_is_missing(): void
    {
        $entry = $this->publishedEntry();
        $draft = $this->draftEntry(['name_en' => 'Second', 'sources' => [], 'signs' => []], [$this->dose(['safety' => null])]);
        $admin = $this->signInAdmin(['super']);
        $admin->forceFill(['locale' => 'en'])->save();
        $this->withSession(['locale' => 'en']);
        foreach (['', '?state=due', '/create', '/'.$draft->id.'/edit', '/'.$entry->id, '/'.$draft->id, '/reports', '/settings'] as $page) {
            $html = $this->get('/admin/farm_knowledge'.$page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/farm_knowledge\.[a-z_]+(\.|<|"|\s)/', preg_replace('/(href|src|action)="[^"]*"/', '', $html), $page);
        }
        $this->get('/admin/farm_knowledge/'.$draft->id)->assertSee('Needed before it can be sent')->assertSee('Missing: Safety');
    }
}
