<?php

namespace App\Modules\Travellers\Tests;

use App\Models\AuditLog;
use App\Models\Document;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Travellers\Models\Traveller;
use App\Modules\Travellers\Support\TravellerPapers;
use App\Modules\Travellers\Support\Travellers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** M44.02 Pages of travellers, whole numbers, sealed papers in M34 and deleting them. Added by hand (batch 27). */
class TravellerPagesTest extends TestCase
{
    use RefreshDatabase;
    use TravelSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('hisabdali.documents.disk'));
        $this->setUpTravel();
    }

    public function test_every_page_opens_in_both_languages_without_a_number(): void
    {
        Travellers::save($this->agency, $this->fatema, ['mobile' => '+8801811556677', 'visa' => 'V99887766', 'visa_until' => '2027-04-01', 'health_note' => 'হুইলচেয়ার', 'health_agreed' => true], (string) $this->agencyOwner->getKey());
        $urls = [route('panel.travellers.index'), route('panel.travellers.index', ['show' => 'ending']), route('panel.travellers.index', ['show' => 'off']), route('panel.travellers.index', ['party' => $this->rahim->getKey()]), route('panel.travellers.create', ['party' => $this->rahim->getKey()]),
            route('panel.travellers.show', $this->fatema), route('panel.travellers.show', ['traveller' => $this->karim, 'group' => $this->group->getKey()]), route('panel.travellers.edit', $this->fatema), route('panel.travellers.old')];

        foreach (['bn', 'en'] as $locale) {
            foreach ($urls as $url) {
                $page = $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent();

                foreach (['A01234567', 'B07654321', 'V99887766', '1811556677', 'হুইলচেয়ার<', 'travellers.', 'travel_packages.', '1711223344'] as $never) {
                    $this->assertStringNotContainsString($never, preg_replace('/(href|action|src)="[^"]*"/', '', $page), $url.' '.$locale);
                }
            }
        }
    }

    public function test_adding_with_bangla_digits_and_a_new_customer(): void
    {
        $this->post(route('panel.travellers.store'), ['name' => 'salma khatun', 'name_bn' => 'সালমা', 'nationality' => 'Bangladeshi', 'new_name' => 'জামাল হোসেন', 'new_mobile' => '০১৯১১২২৩৩৪৪', 'passport' => 'c০৯৮৭ ৬৫৪৩', 'passport_until' => '2031-01-01', 'birth_on' => '1990-01-01'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $row = Traveller::query()->where('name', 'SALMA KHATUN')->firstOrFail();
        $this->assertSame('C09876543', $row->passport);
        $this->assertSame('জামাল হোসেন', $row->party->name);

        // The same passport again is refused, and the number is not kept in the session.
        $this->from(route('panel.travellers.create'))->post(route('panel.travellers.store'), ['name' => 'OTHER ONE', 'nationality' => 'Bangladeshi', 'passport' => 'C09876543'])->assertSessionHasErrors('passport');
        $this->assertNull(session()->getOldInput('passport'));
        $this->post(route('panel.travellers.store'), ['name' => 'X', 'nationality' => 'Bangladeshi', 'passport' => 'C09876543'])->assertSessionHasErrors('name');
        $this->assertNull(session()->getOldInput('passport'));
        $this->post(route('panel.travellers.store'), ['name' => 'HEALTH ONE', 'nationality' => 'Bangladeshi', 'health_note' => 'ওষুধ'])->assertSessionHasErrors('health_agreed');
    }

    public function test_an_empty_box_keeps_a_number_and_a_tick_takes_it_away(): void
    {
        $data = ['name' => 'FATEMA BEGUM', 'nationality' => 'Bangladeshi', 'active' => '1', 'passport' => '', 'passport_until' => '2030-06-01'];
        $this->put(route('panel.travellers.update', $this->fatema), $data)->assertSessionHasNoErrors();
        $this->assertSame('A01234567', $this->fatema->fresh()->passport);
        $this->put(route('panel.travellers.update', $this->fatema), $data + ['drop' => ['passport']])->assertSessionHasNoErrors();
        $this->assertNull($this->fatema->fresh()->passport);
        $this->assertNull($this->fatema->fresh()->passport_last4);
    }

    public function test_search_by_name_customer_whole_number_and_last_four(): void
    {
        foreach (['ফাতেমা' => [1, 0], 'রহিম' => [1, 1], 'a০১২৩৪৫৬৭' => [1, 0], '৪৩২১' => [0, 1], 'A0123' => [0, 0]] as $term => [$one, $two]) {
            $page = $this->get(route('panel.travellers.index', ['q' => $term]))->assertOk();
            $one ? $page->assertSee('ফাতেমা বেগম') : $page->assertDontSee('ফাতেমা বেগম');
            $two ? $page->assertSee('আব্দুল করিম') : $page->assertDontSee('আব্দুল করিম');
        }
    }

    public function test_whole_numbers_need_the_right_and_each_look_is_written_down(): void
    {
        $this->get(route('panel.travellers.numbers', $this->fatema))->assertOk()->assertSee('A01234567');
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'service.travel.traveller.seen')->sole();
        $this->assertStringNotContainsString('01234567', json_encode($log->toArray()));

        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.travellers.show', $this->fatema))->assertOk()->assertDontSee(route('panel.travellers.numbers', $this->fatema));
        $this->get(route('panel.travellers.numbers', $this->fatema))->assertForbidden();
        $this->get(route('panel.travellers.edit', $this->fatema))->assertOk();
        $this->post(route('panel.travellers.clear', $this->fatema))->assertForbidden();
        $this->delete(route('panel.travellers.destroy', $this->fatema))->assertForbidden();

        $this->asAgencyStaff('viewer');
        $this->get(route('panel.travellers.index'))->assertForbidden();
        $this->get(route('panel.travellers.show', $this->fatema))->assertForbidden();
    }

    public function test_another_agency_sees_nothing(): void
    {
        $paper = $this->paper();
        $this->signInOwner('travel');
        $this->get(route('panel.travellers.show', $this->fatema))->assertNotFound();
        $this->get(route('panel.travellers.numbers', $this->fatema))->assertNotFound();
        $this->put(route('panel.travellers.update', $this->fatema), ['name' => 'X'])->assertNotFound();
        $this->get(route('panel.documents.file', $paper))->assertNotFound();
        $this->get(route('panel.travellers.index', ['q' => 'A01234567']))->assertOk()->assertDontSee('ফাতেমা');
    }

    public function test_the_file_of_a_paper_is_not_readable_on_the_disk(): void
    {
        $paper = $this->paper();
        $this->assertTrue($paper->sealed);
        $this->assertNull($paper->number);
        $this->assertSame('passport.pdf', $paper->original_name);
        $raw = DocumentStore::disk()->get($paper->file_path);
        $this->assertStringNotContainsString('PDF', $raw);
        $this->assertStringNotContainsString('A01234567', $raw);
        $this->assertStringNotContainsString(base64_encode('A01234567'), $raw);
        // The last day of the paper came to the traveller.
        $this->assertSame('2030-05-31', $this->fatema->fresh()->passport_until->toDateString());

        $file = $this->get(route('panel.documents.file', $paper))->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertStringContainsString('A01234567', $file->streamedContent());
        $this->assertSame(1, AuditLog::query()->withoutGlobalScopes()->where('event', 'core.document.document.opened')->count());
        $this->get(route('panel.documents.show', $paper))->assertOk()->assertDontSee('<iframe', false)->assertSee(__('documents.sealed_open'));

        // The form offers papers of travellers only and has no box for a number; renewing keeps the new file closed too.
        $form = $this->get(route('panel.documents.create', ['owner' => 'traveller:'.$this->fatema->getKey(), 'kind' => 'visa']))->assertOk()->assertDontSee('name="number"', false)->assertSee('value="vaccine_certificate"', false);
        $form->assertDontSee('value="rent_agreement"', false)->assertDontSee('value="tin"', false);
        $this->get(route('panel.documents.renew', $paper))->assertOk()->assertDontSee('name="number"', false);
        $this->post(route('panel.documents.renew_store', $paper), ['number' => 'A09999999', 'expires_on' => '2035-01-01', 'files' => [UploadedFile::fake()->createWithContent('n.pdf', "%PDF-1.4\nnew passport")]])->assertSessionHasNoErrors();
        $new = Document::query()->where('renews_id', $paper->getKey())->sole();
        $this->assertSame([true, null, '2035-01-01'], [$new->sealed, $new->number, $this->fatema->fresh()->passport_until->toDateString()]);

        // Data entry adds papers and sees that they are there, not what is on them.
        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.documents.show', $paper))->assertOk()->assertSee('পাসপোর্ট')->assertDontSee(route('panel.documents.file', $paper));
        $this->get(route('panel.documents.file', $paper))->assertForbidden();
        $this->get(route('panel.travellers.show', $this->fatema))->assertOk()->assertDontSee(route('panel.documents.file', $paper));

        $this->asAgencyStaff('viewer');
        $this->get(route('panel.documents.show', $paper))->assertNotFound();
        $this->get(route('panel.documents.file', $paper))->assertNotFound();
        $this->get(route('panel.documents.index'))->assertOk()->assertDontSee('ফাতেমা');
        $this->get(route('panel.documents.expiry'))->assertOk()->assertDontSee('ফাতেমা');
    }

    public function test_a_number_in_title_or_note_is_refused(): void
    {
        $send = fn (array $more) => $this->post(route('panel.documents.store'), $more + ['owner' => 'traveller:'.$this->fatema->getKey(), 'kind' => 'visa', 'expires_on' => '2027-05-01', 'files' => [UploadedFile::fake()->createWithContent('v.pdf', "%PDF-1.4\nvisa".random_int(1, 999999))]]);
        $send(['title' => 'পাসপোর্ট A০১২৩৪৫৬৭'])->assertSessionHasErrors('title');
        $send(['notes' => 'A 0123 4567'])->assertSessionHasErrors('notes');
        $send(['notes' => 'দেখা হয়েছে 10-03-2027'])->assertSessionHasNoErrors();
        $this->assertSame('2027-05-01', $this->fatema->fresh()->visa_until->toDateString());
        // A paper of anybody else keeps its number.
        $this->post(route('panel.documents.store'), ['owner' => 'business:'.$this->agency->getKey(), 'kind' => 'travel_agency_licence', 'number' => '১২৩৪৫৬', 'title' => 'সনদ 123456', 'files' => [UploadedFile::fake()->createWithContent('l.pdf', "%PDF-1.4\nlicence")]])->assertSessionHasNoErrors();
        $licence = Document::query()->where('kind', 'travel_agency_licence')->sole();
        $this->assertSame(['123456', false], [$licence->number, $licence->sealed]);
    }

    public function test_reminders_come_in_the_app_without_a_number_and_never_by_sms(): void
    {
        $this->paper('2027-01-22');
        $this->agency->forceFill(['settings' => array_replace_recursive((array) $this->agency->settings, ['document_expiry' => ['enabled' => true, 'sms' => true]])])->save();
        $this->assertTrue(\App\Modules\Documents\Support\DocumentSettings::forBusiness($this->agency)['sms']);
        $sum = ExpiryReminders::run();
        $this->assertSame(1, $sum['papers']);
        $this->assertSame(0, $sum['sms']);
        $this->assertDatabaseCount('sms_messages', 0);
        $told = json_encode(\Illuminate\Support\Facades\DB::table('notifications')->get(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('ফাতেমা', json_encode(json_decode($told), JSON_UNESCAPED_UNICODE).stripslashes($told));
        $this->assertStringNotContainsString('4567', $told);
    }

    public function test_deleting_papers_and_numbers(): void
    {
        $paper = $this->paper();
        $path = $paper->file_path;
        $this->post(route('panel.travellers.clear', $this->fatema), ['why' => 'asked'])->assertRedirect(route('panel.travellers.show', $this->fatema));
        $row = $this->fatema->fresh();
        $this->assertSame([null, null, null, null, 'FATEMA BEGUM'], [$row->passport, $row->passport_last4, $row->birth_on, $row->passport_until, $row->name]);
        $this->assertNotNull($row->cleared_at);
        $this->assertNotNull($paper->fresh()->purged_at);
        DocumentStore::disk()->assertMissing($path);
        $this->get(route('panel.travellers.show', $row))->assertOk();
        $this->get(route('panel.documents.file', $paper))->assertNotFound();

        // Nobody travels, so this one can go for good.
        $this->delete(route('panel.travellers.destroy', $this->karim))->assertRedirect(route('panel.travellers.index'));
        $this->assertDatabaseMissing('travellers', ['id' => $this->karim->getKey()]);
    }

    public function test_the_list_of_old_papers_waits_for_the_months(): void
    {
        $this->assertCount(0, TravellerPapers::due($this->agency));
        $this->travelClock('2028-01-02 10:00');
        $this->assertCount(2, TravellerPapers::due($this->agency));
        $this->get(route('panel.travellers.old'))->assertOk()->assertSee('ফাতেমা বেগম');
        $this->post(route('panel.travellers.clear', $this->fatema), ['why' => 'old'])->assertRedirect(route('panel.travellers.old'));
        $this->assertCount(1, TravellerPapers::due($this->agency));
    }

    public function test_the_copy_of_the_business_and_the_phone_carry_no_secret(): void
    {
        Travellers::save($this->agency, $this->fatema, ['health_note' => 'হুইলচেয়ার', 'health_agreed' => true], (string) $this->agencyOwner->getKey());
        $sets = collect(\App\Modules\DataExports\Support\ExportSets::business($this->agency)['sets'])->keyBy('key');
        $this->assertSame(['travel_packages', 'travel_groups', 'travel_prices', 'travellers'], $sets->keys()->filter(fn ($k) => in_array($k, ['travel_packages', 'travel_groups', 'travel_prices', 'travellers'], true))->values()->all());
        $rows = $sets['travellers']['query']->get()->map(fn ($r) => \App\Modules\DataExports\Support\ExportSets::clean($sets['travellers'], (array) $r, 'business'))->all();
        $text = json_encode($rows, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('FATEMA BEGUM', $text);

        foreach (['A01234567', '1980-05-04', 'health', 'হুইলচেয়ার', '_enc', '_hash', 'conjugate'] as $never) {
            $this->assertStringNotContainsString($never, $text);
        }

        // On the phone: the row of a paper only for who may see travellers; the owner sees it, the viewer does not.
        $this->paper();
        $rule = \App\Modules\Sync\Support\SyncEntities::get('document');
        $seen = fn ($user, array $keys) => ($rule['filter'])(Document::query()->withoutGlobalScope('business')->where('business_id', $this->agency->getKey()), $this->agency, $user, $keys)->count();
        $viewer = $this->asAgencyStaff('viewer');
        $this->assertSame([1, 0, 1], [$seen($this->agencyOwner, []), $seen($viewer, ['core.document.document.view']), $seen($viewer, ['service.travel.traveller.view'])]);
    }

    public function test_a_closed_agency_keeps_no_papers(): void
    {
        $path = $this->paper()->file_path;
        TravellerPapers::forget((string) $this->agencyOwner->getKey());
        $this->assertNotNull($this->fatema->fresh()->passport);
        $this->agency->forceFill(['status' => 'closed'])->save();
        TravellerPapers::forget((string) $this->agencyOwner->getKey());
        $this->assertNull($this->fatema->fresh()->passport);
        DocumentStore::disk()->assertMissing($path);
    }

    private function paper(string $until = '2030-05-31'): Document
    {
        $this->post(route('panel.documents.store'), ['owner' => 'traveller:'.$this->fatema->getKey(), 'kind' => 'passport', 'number' => 'A01234567', 'expires_on' => $until, 'files' => [UploadedFile::fake()->createWithContent('passport-A01234567.pdf', "%PDF-1.4\npassport A01234567")]])->assertSessionHasNoErrors()->assertRedirect();

        return Document::query()->withoutGlobalScope('business')->where('kind', 'passport')->firstOrFail();
    }
}
