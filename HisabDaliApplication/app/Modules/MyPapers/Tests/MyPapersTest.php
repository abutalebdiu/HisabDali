<?php

namespace App\Modules\MyPapers\Tests;

use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\MyBills\Tests\MySetup;
use App\Modules\MyPapers\Models\MyPaper;
use App\Modules\MyPapers\Support\PaperNews;
use App\Modules\MyPapers\Support\Papers;
use App\Modules\MyPapers\Support\Today;
use App\Modules\Sync\Support\SyncEntities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M56.02 The own papers and their last days. Added by hand (batch 34). */
class MyPapersTest extends TestCase
{
    use MySetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMine();
    }

    /** @param array<string, mixed> $with @param list<UploadedFile> $pictures */
    private function paper(array $with = [], array $pictures = []): MyPaper
    {
        return Papers::save($this->home, null, $with + ['kind' => 'passport', 'whose' => 'জরিনা খালা', 'expires_on' => '2027-03-24', 'words' => 'আলমারির নিচে'], $pictures, [], $this->homeUserId);
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('BX0912345.jpg', 60, 40);
    }

    public function test_a_paper_with_a_picture_and_without_a_number(): void
    {
        $this->get(route('panel.my_papers.create'))->assertOk()->assertSee('নম্বর লেখার দরকার নেই');
        $form = ['kind' => 'passport', 'whose' => 'জরিনা খালা', 'expires_on' => '2027-03-24', 'pictures' => [$this->photo()], 'form_key' => (string) Str::uuid()];
        $this->post(route('panel.my_papers.store'), $form)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('panel.my_papers.store'), $form)->assertRedirect();
        $row = MyPaper::query()->sole();
        $this->assertSame(['passport', '2027-03-24', null, 'জরিনা খালা'], [$row->kind, $row->expires_on->toDateString(), $row->number_last4, $row->content()['whose']]);
        $picture = $row->pictures()->sole();
        $this->assertSame([true, 'passport', 'passport.jpg', null, null, null], [$picture->sealed, $picture->kind, $picture->original_name, $picture->title, $picture->number, $picture->expires_on]);
        // Not a picture on the disk, one again on its page; each look is written down.
        $raw = (string) Storage::disk('local')->get($picture->file_path);
        $this->assertStringStartsNotWith("\xFF\xD8", $raw);
        $this->assertStringStartsWith("\xFF\xD8", (string) $this->get(route('panel.my_papers.picture', [$row, $picture->id]))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->getContent());
        $this->assertSame(1, AuditLog::query()->where('event', 'home.assistant.paper.seen')->count());
        $this->get(route('panel.my_papers.index'))->assertOk()->assertSee('পাসপোর্ট')->assertSee('জরিনা খালা')->assertSee('সামনে শেষ হবে')->assertSee('আর ৯০ দিন');
        $this->get(route('panel.my_papers.print'))->assertOk()->assertSee('জরিনা খালা');
    }

    public function test_the_number_is_shown_whole_only_after_a_press(): void
    {
        $this->post(route('panel.my_papers.store'), ['kind' => 'nid', 'no_end' => '1', 'number' => '1990 5512 7788', 'words' => 'আলমারির নিচে'])->assertSessionHasNoErrors();
        $row = MyPaper::query()->sole();
        $this->assertNull($row->expires_on);
        $this->assertSame('1990 5512 7788', $row->number);
        $this->get(route('panel.my_papers.show', $row))->assertOk()->assertSee('৭৭৮৮')->assertDontSee('৫৫১২')->assertDontSee('5512')->assertSee('মেয়াদ নেই');
        $this->get(route('panel.my_papers.edit', $row))->assertOk()->assertDontSee('5512')->assertDontSee('৫৫১২');
        $this->get(route('panel.my_papers.print'))->assertOk()->assertDontSee('7788')->assertDontSee('৭৭৮৮');
        $this->post(route('panel.my_papers.number', $row))->assertOk()->assertSee('১৯৯০ ৫৫১২ ৭৭৮৮');
        $this->assertSame(1, AuditLog::query()->where('event', 'home.assistant.paper.seen')->count());
        // A refused form does not carry the number back.
        $this->from(route('panel.my_papers.edit', $row))->put(route('panel.my_papers.update', $row), ['kind' => 'nid', 'number' => '99887766'])->assertSessionHasErrors('expires_on')->assertSessionMissing('_old_input.number');
        // Left empty it stays, with a tick it goes.
        $this->put(route('panel.my_papers.update', $row), ['kind' => 'nid', 'no_end' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('7788', $row->refresh()->number_last4);
        $this->put(route('panel.my_papers.update', $row), ['kind' => 'nid', 'no_end' => '1', 'remove_number' => '1']);
        $this->assertNull($row->refresh()->number_enc);
        $this->assertStringNotContainsString('5512', $this->stored(['my_papers', 'documents']));
    }

    public function test_nothing_stands_in_plain_text_and_the_general_pages_know_nothing(): void
    {
        $row = $this->paper(['number' => 'BX0912345'], [$this->photo()]);
        $picture = $row->pictures()->sole();
        PaperNews::run();

        foreach (['জরিনা', 'আলমারি', 'BX091'] as $word) {
            $this->assertStringNotContainsString($word, $this->stored(['my_papers', 'documents']), $word);
        }
        $this->get(route('panel.documents.index'))->assertOk()->assertDontSee($picture->id);
        $this->get(route('panel.documents.show', $picture))->assertNotFound();
        $this->get(route('panel.documents.file', $picture))->assertNotFound();
        $this->get(route('panel.documents.create', ['owner' => 'my_paper:'.$row->id]))->assertNotFound();
        $query = Document::query()->withoutGlobalScope('business')->where('business_id', $this->home->id);
        $this->assertSame(0, (SyncEntities::all()['document']['filter'])($query, $this->home, $this->homeOwner, [])->count());
    }

    public function test_each_step_is_told_once_and_m34_says_nothing(): void
    {
        $this->paper([], [$this->photo()]);
        $this->paper(['kind' => 'visa', 'expires_on' => '2027-01-01', 'remind_days' => '7']);
        $this->assertSame([90, 30, 7], Papers::daysOfKind('passport'));
        // 90 days before the passport and 7 before the visa: one notice for both.
        $this->homeClock('2026-12-25 08:30');
        $this->assertSame(1, PaperNews::run());
        $this->assertSame(0, PaperNews::run());
        $this->homeClock('2027-01-02 08:30');
        $this->assertSame(1, PaperNews::run());
        $this->homeClock('2027-02-22 08:30');
        $this->assertSame(1, PaperNews::run());
        $this->homeClock('2027-03-17 08:30');
        $this->assertSame(1, PaperNews::run());
        $this->homeClock('2027-03-25 08:30');
        $this->assertSame(1, PaperNews::run());
        $this->assertSame(0, PaperNews::run());
        $this->assertSame(['কয়েকটা কাগজের মেয়াদ সামনে শেষ হবে, দেখুন।', 'একটা কাগজের মেয়াদ শেষ হয়ে গেছে, দেখুন।', 'একটা কাগজের মেয়াদ সামনে শেষ হবে, দেখুন।', 'একটা কাগজের মেয়াদ সামনে শেষ হবে, দেখুন।', 'একটা কাগজের মেয়াদ শেষ হয়ে গেছে, দেখুন।'], $this->told('my.paper'));
        ExpiryReminders::run('2027-03-17');
        $this->assertSame(0, DB::table('document_reminders')->count());

        foreach (DB::table('notifications')->where('type', 'my.paper')->where('channel', 'in_app')->pluck('url') as $url) {
            $this->get(url($url))->assertOk();
        }
    }

    public function test_a_renewal_keeps_the_old_picture_or_not(): void
    {
        $row = $this->paper([], [$this->photo()]);
        $old = $row->pictures()->sole();
        $this->get(route('panel.my_papers.renew', $row))->assertOk()->assertSee('২৪-০৩-২০২৭');
        $this->from(route('panel.my_papers.renew', $row))->post(route('panel.my_papers.renew.store', $row), ['expires_on' => '2027-03-01'])->assertSessionHasErrors('expires_on');
        $this->post(route('panel.my_papers.renew.store', $row), ['expires_on' => '2037-03-23', 'pictures' => [$this->photo()], 'keep_old' => '1'])->assertRedirect(route('panel.my_papers.show', $row))->assertSessionHasNoErrors();
        $this->assertSame('2037-03-23', $row->refresh()->expires_on->toDateString());
        $new = $row->pictures()->sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame($old->id, $row->pictures(true)->sole()->id);
        $this->get(route('panel.my_papers.show', $row))->assertOk()->assertSee('নবায়নের আগের ছবি');
        $this->delete(route('panel.my_papers.picture.drop', [$row, $old->id]))->assertRedirect();
        Storage::disk('local')->assertMissing($old->file_path);
        // Without the tick the old one goes at once; without a new picture nothing goes.
        $this->post(route('panel.my_papers.renew.store', $row), ['expires_on' => '2047-03-23'])->assertSessionHasNoErrors();
        $this->assertSame($new->id, $row->pictures()->sole()->id);
        $this->post(route('panel.my_papers.renew.store', $row), ['no_end' => '1', 'pictures' => [$this->photo()]])->assertSessionHasNoErrors();
        $this->assertNull($row->refresh()->expires_on);
        Storage::disk('local')->assertMissing($new->file_path);
        $this->assertSame([1, 0], [$row->pictures()->count(), $row->pictures(true)->count()]);
    }

    public function test_what_is_refused(): void
    {
        $post = fn (array $with) => $this->from(route('panel.my_papers.create'))->post(route('panel.my_papers.store'), $with + ['kind' => 'passport', 'expires_on' => '2027-03-24']);
        $post(['kind' => 'secret'])->assertSessionHasErrors('kind');
        $post(['expires_on' => ''])->assertSessionHasErrors('expires_on');
        $post(['remind_days' => 'কাল, ৭'])->assertSessionHasErrors('remind_days');
        $post(['remind_days' => '৯০০'])->assertSessionHasErrors('remind_days');
        $post(['pictures' => [UploadedFile::fake()->create('a.exe', 5)]])->assertSessionHasErrors('pictures.0');
        $post(['pictures' => array_fill(0, 5, $this->photo())])->assertSessionHasErrors('pictures');
        $this->assertSame(0, MyPaper::query()->count());
        $post(['remind_days' => '৬০, ১৫, ৩'])->assertSessionHasNoErrors();
        $row = MyPaper::query()->sole();
        $this->assertSame([60, 15, 3], Papers::days($row));
        Papers::save($this->home, $row, ['kind' => 'passport', 'expires_on' => '2027-03-24'], array_fill(0, 3, $this->photo()), [], $this->homeUserId);
        // Two more are one too many; nothing is left behind.
        $files = count(Storage::disk('local')->allFiles());
        $this->from(route('panel.my_papers.edit', $row))->put(route('panel.my_papers.update', $row), ['kind' => 'passport', 'expires_on' => '2027-03-24', 'pictures' => [$this->photo(), $this->photo()]])->assertSessionHasErrors('pictures');
        $this->assertSame($files, count(Storage::disk('local')->allFiles()));
        config(['hisabdali.documents.quota_bytes' => 10]);
        $this->put(route('panel.my_papers.update', $row), ['kind' => 'passport', 'expires_on' => '2027-03-24', 'pictures' => [$this->photo()]])->assertSessionHasErrors('pictures');
    }

    public function test_removing_a_paper_takes_everything(): void
    {
        $row = $this->paper(['number' => 'BX0912345'], [$this->photo()]);
        $path = $row->pictures()->sole()->file_path;
        $this->delete(route('panel.my_papers.destroy', $row))->assertRedirect(route('panel.my_papers.index'));
        $this->assertSame(0, MyPaper::query()->count());
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, DocumentStore::purge());
        // The same when the account goes.
        $path = ($row = $this->paper([], [$this->photo()]))->pictures()->sole()->file_path;
        $this->home->forceFill(['status' => 'closed'])->save();
        Papers::forget($this->homeUserId);
        $this->assertSame(0, DB::table('my_papers')->count());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_the_rows_of_today_and_who_may_see_them(): void
    {
        $over = $this->paper(['expires_on' => '2026-12-20']);
        $this->paper(['kind' => 'nid', 'expires_on' => null]);
        $this->paper(['kind' => 'visa', 'whose' => null, 'expires_on' => '2026-12-26']);
        $this->assertSame([['2026-12-20', true, 'পাসপোর্ট, জরিনা খালা: মেয়াদ শেষ হয়ে গেছে'], ['2026-12-26', false, 'ভিসা: মেয়াদ শেষ']], array_map(fn (array $r) => [$r['day'], $r['late'], $r['title']], Today::rows($this->home, $this->homeOwner, '2026-12-31')));
        $this->post(route('panel.my_papers.watch', $over), ['on' => '0'])->assertRedirect();
        $this->assertCount(1, Today::rows($this->home, $this->homeOwner, '2026-12-31'));
        $picture = $this->paper([], [$this->photo()])->pictures()->sole();

        $staff = $this->asMyStaff(['core.document.document.view']);
        $this->assertSame([], Today::rows($this->home, $staff, '2026-12-31'));

        foreach (['index', 'print'] as $page) {
            $this->get(route('panel.my_papers.'.$page))->assertForbidden();
        }
        $this->post(route('panel.my_papers.number', $over))->assertForbidden();
        $this->asMyStaff(['home.assistant.paper.view']);
        $this->get(route('panel.my_papers.show', $over))->assertOk()->assertDontSee(route('panel.my_papers.edit', $over));
        // A picture opens only with the paper it belongs to.
        $this->get(route('panel.my_papers.picture', [$over, $picture->id]))->assertNotFound();
        $this->post(route('panel.my_papers.store'), [])->assertForbidden();
        $this->delete(route('panel.my_papers.destroy', $over))->assertForbidden();
        $this->signInOwner('assistant');
        $this->get(route('panel.my_papers.show', $over))->assertNotFound();
        $this->post(route('panel.my_papers.number', $over))->assertNotFound();
    }

    public function test_every_page_in_english(): void
    {
        $row = $this->paper(['number' => 'BX0912345'], [$this->photo()]);
        $this->paper(['expires_on' => '2026-12-01']);
        Papers::renew($row, '2037-01-01', [$this->photo()], true);

        foreach (['index', 'create', 'print'] as $page) {
            $this->assertEnglish(route('panel.my_papers.'.$page), 'my_papers');
        }
        foreach (['show', 'edit', 'renew'] as $page) {
            $this->assertEnglish(route('panel.my_papers.'.$page, $row), 'my_papers');
        }
    }
}
