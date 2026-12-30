<?php

namespace App\Modules\Tenants\Tests;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Modules\DataExports\Support\ExportSets;
use App\Modules\Parties\Models\Party;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\Tenants\Database\Seeders\RentDemoSeeder;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Models\TenantPaper;
use App\Modules\Tenants\Support\Tenancies;
use App\Modules\Tenants\Support\TenantPapers;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M55.01 NID, pictures and who to call: encrypted, shown on a press that is written down, for the key only, gone for good after a yes; what a caretaker sees. The NID is invented. Added by hand (batch 33). */
class TenantPapersTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    private const NID = '1987654321098';

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
        $this->url = '/panel/rent_tenants/'.$this->tenancy->getKey().'/papers';
    }

    private function keep(): TenantPaper
    {
        $this->put($this->url, ['nid' => '১৯৮৭-৬৫৪৩-২১০৯৮', 'emergency_name' => 'রাশেদা খাতুন', 'emergency_relation' => 'বোন', 'emergency_mobile' => '০১৭১১০০০৮৯৯',
            'photo' => UploadedFile::fake()->image('me.jpg', 300, 300), 'nid_front' => UploadedFile::fake()->image('1987654321098.png', 400, 250)])->assertRedirect($this->url)->assertSessionHasNoErrors();

        return TenantPaper::query()->firstOrFail();
    }

    public function test_papers_are_optional_encrypted_and_shown_whole_only_on_a_press(): void
    {
        $this->get($this->url)->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')->assertSee(__('rent_papers.help'));
        $paper = $this->keep();
        $this->assertSame([self::NID, '1098', '+8801711000899', ['name' => 'রাশেদা খাতুন', 'relation' => 'বোন']], [$paper->nid, $paper->nid_last4, $paper->emergency_mobile, $paper->contact()]);
        $table = DB::table('rent_tenant_papers')->get()->toJson(JSON_UNESCAPED_UNICODE);

        foreach ([self::NID, '1711000899', 'রাশেদা'] as $secret) {
            $this->assertStringNotContainsString($secret, $table);
        }

        // The file on the disk is no picture any more.
        $this->assertFalse(@imagecreatefromstring((string) TenantPapers::disk()->get($paper->photo_path)));
        $this->assertStringNotContainsString(self::NID, $paper->nid_front_path);

        $whole = Display::digits(self::NID);
        $seen = fn () => AuditLog::query()->where('event', 'home.rent.tenant.papers_seen')->count();
        $this->get($this->url)->assertOk()->assertDontSee(self::NID)->assertDontSee($whole)->assertSee('১০৯৮')->assertDontSee('1711000899')->assertDontSee('১৭১১০০০৮৯৯');
        $this->assertSame(0, $seen());
        $this->post($this->url.'/number')->assertOk()->assertSee($whole)->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertSame(1, $seen());
        $picture = $this->get($this->url.'/nid_front')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', (string) $picture->headers->get('Cache-Control'));
        $this->assertNotFalse(imagecreatefromstring((string) $picture->getContent()));
        $this->assertSame(2, $seen());
        $this->get($this->url.'/nid_back')->assertNotFound();
        $log = AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE);

        foreach ([self::NID, '1711000899', 'রাশেদা', 'মালেকা', '1098'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
    }

    public function test_an_empty_box_keeps_the_number_and_a_tick_removes_it(): void
    {
        $this->keep();
        $this->put($this->url, ['emergency_name' => 'রাশেদা খাতুন', 'drop' => ['photo'], 'remove_emergency_mobile' => '1'])->assertSessionHasNoErrors();
        $paper = TenantPaper::query()->firstOrFail();
        $this->assertSame([self::NID, null, null, null], [$paper->nid, $paper->emergency_mobile, $paper->photo_path, $paper->contact()['relation']]);
        $this->assertCount(1, TenantPapers::disk()->allFiles('businesses/'.$this->rent->getKey().'/rent_tenants'));
        // Everything out: no row is left.
        $this->put($this->url, ['remove_nid' => '1', 'drop' => ['nid_front']])->assertSessionHasNoErrors();
        $this->assertSame(0, TenantPaper::query()->count());
        $this->assertSame([], TenantPapers::disk()->allFiles('businesses/'.$this->rent->getKey().'/rent_tenants'));
    }

    public function test_a_wrong_number_does_not_stay_in_the_session(): void
    {
        $this->put($this->url, ['nid' => '198765', 'emergency_name' => 'রাশেদা', 'emergency_relation' => 'বোন', 'emergency_mobile' => '123'])->assertSessionHasErrors(['nid', 'emergency_mobile']);
        $this->assertSame('বোন', session('_old_input.emergency_relation'));
        $this->assertSame([null, null, null], [session('_old_input.nid'), session('_old_input.emergency_mobile'), session('_old_input.emergency_name')]);
        $this->put($this->url, ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->assertSame(0, TenantPaper::query()->count());
    }

    public function test_papers_of_who_left_are_listed_and_go_only_after_a_yes(): void
    {
        $this->keep();
        $old = '/panel/rent_tenants/old_papers';
        $this->get($old)->assertOk()->assertDontSee('মালেকা');
        Tenancies::leave($this->tenancy, '2026-09-20', null);
        $this->get($old)->assertOk()->assertSee('মালেকা')->assertDontSee('১০৯৮');
        $this->get('/panel/rent_tenants')->assertSee(__('rent_papers.old.told', ['n' => '১']));
        $this->put($old, ['papers_days' => '১২০'])->assertSessionHasNoErrors();
        $this->get($old)->assertOk()->assertDontSee('মালেকা');
        $this->put($old, ['papers_days' => '90']);
        $this->delete($this->url, ['why' => 'old'])->assertRedirect($old)->assertSessionHasErrors('yes');
        $this->assertSame(1, TenantPaper::query()->count());
        $this->delete($this->url, ['why' => 'old', 'yes' => '1'])->assertRedirect($old)->assertSessionHasNoErrors();
        $this->assertSame(0, TenantPaper::query()->count());
        $this->assertSame([], TenantPapers::disk()->allFiles('businesses/'.$this->rent->getKey().'/rent_tenants'));
        // The person and the history stay.
        $this->assertSame('মালেকা বানু', $this->tenancy->fresh()->party->name);

        // Who lives in another unit again is not on the list.
        $this->travelTo('2027-06-01 05:00:00');
        $new = Tenancies::moveIn($this->unit['A2'], ['party_id' => (string) $this->tenancy->party_id], $this->rentUserId);
        TenantPapers::save($this->rent, $new->party, ['nid' => '1234567890'], [], [], $this->rentUserId);
        $this->assertCount(0, TenantPapers::due($this->rent));
    }

    public function test_a_caretaker_sees_units_and_tenants_and_no_papers(): void
    {
        $this->keep();
        $this->asRentStaff(['home.rent.unit.view', 'home.rent.tenant.view']);
        $show = '/panel/rent_tenants/'.$this->tenancy->getKey();
        $this->get('/panel/rent_houses')->assertOk()->assertSee('শাপলা ভবন');
        $this->get('/panel/rent_units/'.$this->unit['A2']->getKey())->assertOk()->assertDontSee('১২,৩৪৫');
        $this->get('/panel/rent_units/print')->assertOk()->assertSee('মালেকা')->assertDontSee('১২,৩৪৫');
        $this->get($show)->assertOk()->assertSee('মালেকা বানু')->assertDontSee(__('rent_papers.title'))->assertDontSee('/papers', false);
        $this->get('/panel/rent_tenants')->assertOk()->assertDontSee('old_papers', false);

        foreach (['/papers', '/papers/photo', '/papers/nid_front'] as $path) {
            $this->get($show.$path)->assertForbidden();
        }

        $this->post($show.'/papers/number')->assertForbidden();
        $this->put($show.'/papers', ['nid' => '1234567890'])->assertForbidden();
        $this->delete($show.'/papers', ['yes' => 1])->assertForbidden();
        $this->get('/panel/rent_tenants/old_papers')->assertForbidden();

        // He looks, he writes nothing.
        foreach (['/panel/rent_houses/create', '/panel/rent_units/create', '/panel/rent_units/many', '/panel/rent_tenants/create', $show.'/edit', $show.'/leave', $show.'/move'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->post($show.'/leave', ['day' => '2026-12-24'])->assertForbidden();
        $this->delete($show)->assertForbidden();
        $this->assertTrue($this->tenancy->fresh()->isNow());
        $this->get('/panel/rent_tenants/print?export=xlsx')->assertForbidden();
    }

    public function test_the_words_of_the_owner_and_the_papers_are_out_of_reach_without_their_keys(): void
    {
        $this->keep();
        Tenancies::change($this->tenancy, ['words' => 'দুই মাস দেরি করেছেন']);
        $show = '/panel/rent_tenants/'.$this->tenancy->getKey();
        $this->get($show)->assertSee('দুই মাস দেরি');
        $this->asRentStaff(['home.rent.unit.view', 'home.rent.tenant.view']);
        $this->get($show)->assertOk()->assertSee('মালেকা বানু')->assertDontSee('দুই মাস দেরি');

        // Who writes tenants but holds no key for papers does not remove NID and pictures by deleting the entry.
        $this->asRentStaff(['home.rent.unit.view', 'home.rent.tenant.view', 'home.rent.tenant.manage']);
        $this->get($show)->assertSee('দুই মাস দেরি');
        $this->delete($show)->assertRedirect($show)->assertSessionHasErrors('form');
        $this->assertSame([1, 1], [RentTenancy::query()->count(), TenantPaper::query()->count()]);
        TenantPapers::clear($this->rent, $this->tenancy->party, 'asked');
        $this->delete($show)->assertRedirect('/panel/rent_tenants');
        $this->assertSame(0, RentTenancy::query()->count());
    }

    public function test_odd_input_does_not_break_a_page(): void
    {
        $this->from('/panel/rent_tenants/old_papers')->put('/panel/rent_tenants/old_papers', ['papers_days' => ['x' => '1']])->assertRedirect('/panel/rent_tenants/old_papers')->assertSessionHasErrors('papers_days');
        $this->from('/panel/rent_tenants/create')->post('/panel/rent_tenants', ['name' => ['x'], 'mobile' => ['x'], 'words' => ['x'], 'people' => ['x'], 'from' => ['x'], 'unit_id' => ['x'], 'form_key' => ['x']])->assertRedirect('/panel/rent_tenants/create');
        $this->get('/panel/rent_tenants/create')->assertOk();
        $this->from('/panel/rent_houses/create')->post('/panel/rent_houses', ['name' => ['x'], 'kind' => ['x'], 'district' => ['x'], 'upazila' => ['x'], 'words' => ['x'], 'floors' => ['x']])->assertRedirect('/panel/rent_houses/create');
        $this->get('/panel/rent_houses/create')->assertOk();
        $this->post('/panel/rent_units/many', ['house_id' => (string) $this->house->getKey(), 'kind' => 'flat', 'rows' => [['x' => 'y']]])->assertRedirect();
    }

    public function test_who_sees_only_units_sees_no_name(): void
    {
        $this->asRentStaff(['home.rent.unit.view']);
        $this->get('/panel/rent_houses')->assertOk()->assertDontSee('মালেকা')->assertDontSee(route('panel.rent_tenants.index'), false);
        $this->get('/panel/rent_units')->assertOk()->assertDontSee('মালেকা');
        $this->get('/panel/rent_units?q=মালেকা')->assertOk()->assertSee(__('ui.no_match'));
        $this->get('/panel/rent_units/'.$this->unit['A1']->getKey())->assertOk()->assertDontSee('মালেকা')->assertDontSee('1711000811', false)->assertSee(__('rent_units.show.hidden'));
        $this->get('/panel/rent_units/print')->assertOk()->assertDontSee('মালেকা');
        $this->get('/panel/rent_tenants')->assertForbidden();
        $this->get('/panel/rent_tenants/'.$this->tenancy->getKey())->assertForbidden();
    }

    public function test_the_list_of_people_does_not_say_who_is_a_tenant_without_the_key(): void
    {
        $this->asRentStaff(['home.rent.unit.view', 'core.party.party.view', 'core.document.document.view']);

        foreach (['/panel/parties', '/panel/parties?q=মালেকা', '/panel/parties?role=tenant', '/panel/parties/'.$this->tenancy->party_id, '/panel/documents'] as $url) {
            $html = (string) $this->get($url)->getContent();
            $this->assertStringNotContainsString('মালেকা বানু', $html, $url);
            $this->assertStringNotContainsString('1711000811', $html, $url);
        }
    }

    public function test_another_landlord_sees_nothing_and_the_manager_no_papers_by_himself(): void
    {
        $this->keep();
        $this->signInStaff($this->rent, 'manager');
        $this->get('/panel/rent_tenants')->assertOk();
        $this->get($this->url)->assertForbidden();
        $this->signInOwner('landlord');
        $this->get($this->url)->assertNotFound();
        $this->get($this->url.'/photo')->assertNotFound();
        $this->post($this->url.'/number')->assertNotFound();
        $this->delete($this->url, ['yes' => 1])->assertNotFound();
        $this->get('/panel/rent_tenants')->assertOk()->assertDontSee('মালেকা');
        $this->assertSame(1, DB::table('rent_tenant_papers')->count());
    }

    public function test_the_mobile_and_nid_of_a_paper_are_in_no_other_page_or_export(): void
    {
        $this->keep();

        foreach (['/panel', '/panel/rent_tenants', '/panel/rent_tenants?q=1098', '/panel/rent_tenants?q=রাশেদা', '/panel/rent_tenants/print', '/panel/rent_tenants/'.$this->tenancy->getKey(), '/panel/parties/'.$this->tenancy->party_id, '/panel/notifications', '/panel/documents'] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();

            foreach ([self::NID, Display::digits(self::NID), '1711000899', '১০৯৮', 'রাশেদা খাতুন'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, $url);
            }
        }

        // The search with nothing found says so.
        $this->get('/panel/rent_tenants?q=1098')->assertSee(__('ui.no_match'));
    }

    public function test_the_own_copy_has_the_notes_and_no_nid_or_contact(): void
    {
        $this->keep();
        Tenancies::change($this->tenancy, ['words' => 'রাতে গেট বন্ধ']);
        $sets = collect(ExportSets::business($this->rent->fresh())['sets'])->keyBy('key');
        $out = [];

        foreach (['rent_houses', 'rent_units', 'rent_tenancies', 'rent_tenant_papers'] as $key) {
            $this->assertTrue($sets->has($key), $key);
            $out[$key] = $sets[$key]['query']->get()->map(fn ($row) => ExportSets::clean($sets[$key], (array) $row, 'business'))->toJson(JSON_UNESCAPED_UNICODE);
        }

        $this->assertStringContainsString('গোপন গলি', $out['rent_houses']);
        $this->assertStringContainsString('1234500', $out['rent_units']);
        $this->assertStringContainsString('রাতে গেট বন্ধ', $out['rent_tenancies']);
        $all = implode('', $out);

        foreach ([self::NID, '1711000899', 'রাশেদা', 'rent_tenants/'] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_a_tenancy_written_by_mistake_takes_the_papers_along(): void
    {
        $this->keep();
        $this->delete('/panel/rent_tenants/'.$this->tenancy->getKey())->assertRedirect();
        $this->assertSame([0, 0, 1], [RentTenancy::query()->count(), TenantPaper::query()->count(), Party::query()->count()]);
        $this->assertSame([], TenantPapers::disk()->allFiles('businesses/'.$this->rent->getKey().'/rent_tenants'));
    }

    public function test_the_deleted_account_takes_tenants_papers_and_addresses(): void
    {
        $this->keep();
        Tenancies::forget($this->rentUserId);
        $this->assertSame(1, DB::table('rent_tenancies')->count());
        $this->rent->forceFill(['status' => 'closed'])->save();
        Tenancies::forget($this->rentUserId);
        $this->assertSame([0, 0, 0, 0], [DB::table('rent_tenancies')->count(), DB::table('rent_tenant_papers')->count(), DB::table('rent_units')->whereNotNull('data_enc')->count(), DB::table('rent_houses')->whereNotNull('data_enc')->count()]);
        $this->assertSame([], TenantPapers::disk()->allFiles('businesses/'.$this->rent->getKey().'/rent_tenants'));
    }

    public function test_the_demo_can_run_twice(): void
    {
        User::factory()->create(['mobile' => '+8801711000001']);
        $this->seed(RentDemoSeeder::class);
        $this->seed(RentDemoSeeder::class);
        $id = RentDemoSeeder::business()->getKey();
        $n = fn (string $table) => DB::table($table)->where('business_id', $id);
        $this->assertSame([2, 7, 5, 1, 1], [$n('rent_houses')->count(), $n('rent_units')->count(), $n('rent_tenancies')->whereNull('until_on')->count(), $n('rent_tenancies')->whereNotNull('until_on')->count(), $n('rent_tenant_papers')->count()]);
        $this->assertCount(1, TenantPapers::due(Business::query()->find($id)));
    }

    /** Batch 51 (M34): the common documents send the picture of an NID to the page of the tenant, where it is encrypted. */
    public function test_the_common_documents_take_no_nid_of_a_tenant(): void
    {
        $this->partsOn($this->rent, 'M34');
        $send = fn (string $title) => $this->post(route('panel.documents.store'), ['owner' => 'party:'.$this->tenancy->party_id, 'kind' => 'other', 'title' => $title, 'files' => [UploadedFile::fake()->createWithContent('a.pdf', '%PDF-1.4 '.$title)]]);
        $send('ভাড়াটিয়ার এনআইডি')->assertSessionHasErrors(['title' => __('documents.identity.refuse.tenant')]);
        $send('ভাড়ার চিঠি')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('documents')->count());
    }
}
