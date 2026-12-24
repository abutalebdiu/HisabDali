<?php

namespace App\Modules\Flats\Tests;

use App\Models\BusinessModule;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Flats\Support\FlatNumbers;
use App\Modules\Flats\Support\Flats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M50.01 The pages of flats: add, many at once, people in and out, lists, who may do what, another building, English. Added by hand (batch 31). */
class FlatPagesTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    public function test_add_and_change_a_flat_in_bangla_digits(): void
    {
        $data = ['number' => 'C-১', 'floor' => '৩', 'sq_ft' => '১,২৫০', 'state' => 'owner', 'payer' => 'owner'];
        $this->post(route('panel.flats.store'), $data)->assertSessionHasNoErrors()->assertRedirect(route('panel.flats.show', $flat = Flat::query()->where('number_key', 'c1')->sole()));
        $this->assertSame(['C-1', 3, 1250], [$flat->number, $flat->floor, $flat->sq_ft]);
        $this->followingRedirects()->from(route('panel.flats.create'))->post(route('panel.flats.store'), $data)->assertOk()->assertSee('C-১ নম্বরের ফ্ল্যাট আগে থেকেই আছে।');
        $this->followingRedirects()->post(route('panel.flats.store'), ['number' => 'C-২', 'next' => '1'] + $data)->assertOk()->assertSee('value="1250"', false);
        $this->put(route('panel.flats.update', $flat), ['number' => 'C-1', 'sq_ft' => '', 'block' => 'ভবন ২', 'parking' => 'P-৪'] + $data)->assertSessionHasNoErrors();
        $this->get(route('panel.flats.show', $flat))->assertOk()->assertSee('ভবন ২, C-১')->assertSee('৩ তলা')->assertSee('মালিকের নাম এখনো লেখা হয়নি।')->assertSee('চার্জ ধরা হয়নি');
        $this->post(route('panel.flats.store'), ['number' => '', 'floor' => 'x', 'state' => 'z'])->assertSessionHasErrors(['number', 'floor', 'state', 'payer']);
        $this->get(route('panel.flats.index', ['q' => '১']))->assertOk();
        $this->get(route('panel.flats.index', ['q' => 'রফিকুল']))->assertOk()->assertSee('B১')->assertDontSee('কামাল হোসেন');
        $this->get(route('panel.flats.index', ['state' => 'let']))->assertOk()->assertSee('তানভীর আহমেদ')->assertDontSee('কামাল হোসেন');
        $this->get(route('panel.flats.index', ['block' => 'ভবন 2']))->assertOk()->assertDontSee('কামাল হোসেন');
    }

    public function test_many_at_once(): void
    {
        $this->assertSame(['A1', 'A2', 'B1', 'B2'], array_column(FlatNumbers::make(1, 2, 2, 'letter'), 'number'));
        $this->assertSame(['G01', '101'], array_column(FlatNumbers::make(0, 1, 1, 'floor'), 'number'));
        $this->assertSame(['3A', '3B'], array_column(FlatNumbers::make(3, 3, 2, 'side'), 'number'));
        $this->get(route('panel.flats.many', ['floor_from' => '১', 'floor_to' => '৩', 'per_floor' => '২', 'pattern' => 'letter', 'sq_ft' => '১১০০']))->assertOk()->assertSee('value="C2"', false)->assertSee('আগে থেকেই আছে')->assertSee('value="১১০০"', false);
        $this->get(route('panel.flats.many', ['floor_from' => '3', 'floor_to' => '1', 'per_floor' => '2']))->assertOk()->assertSee('শেষ তলা শুরুর তলার আগে হতে পারে না।');
        $this->get(route('panel.flats.many', ['floor_from' => '1', 'floor_to' => '50', 'per_floor' => '50']))->assertOk()->assertSee('একবারে ২০০ টির বেশি');
        $rows = [['number' => 'A1', 'floor' => '1'], ['number' => 'C১', 'floor' => '3', 'sq_ft' => '১১০০'], ['number' => 'C2', 'floor' => '3', 'sq_ft' => ''], ['number' => '', 'floor' => '4']];
        $this->post(route('panel.flats.many.store'), ['rows' => $rows])->assertSessionHasNoErrors()->assertRedirect(route('panel.flats.index'));
        $this->assertSame([6, 1100], [Flats::active($this->building)->count(), Flat::query()->where('number', 'C1')->sole()->sq_ft]);
        $this->post(route('panel.flats.many.store'), ['rows' => [['number' => '']]])->assertSessionHasErrors('rows');
    }

    public function test_a_new_owner_a_tenant_and_leaving(): void
    {
        $flat = $this->flats['A1'];
        $this->get(route('panel.flats.in', [$flat, 'owner']))->assertOk()->assertSee('আগের মালিকের (কামাল হোসেন)', false)->assertSee('NID নম্বর লাগে না')->assertDontSee('1711000702');
        $form = ['form_key' => (string) Str::uuid(), 'name' => 'মোঃ সাইফুল', 'mobile' => '০১৭১১০০০৭১১', 'from' => '2026-12-10', 'replace' => '1', 'sms_ok' => '1'];
        $this->post(route('panel.flats.in.store', [$flat, 'owner']), $form)->assertSessionHasNoErrors();
        $this->post(route('panel.flats.in.store', [$flat, 'owner']), $form)->assertSessionHasNoErrors();
        $this->assertSame(2, FlatPerson::query()->where('asset_id', $flat->getKey())->count());
        $this->get(route('panel.flats.show', $flat))->assertOk()->assertSee('মোঃ সাইফুল')->assertSee('০১৭১১০০০৭১১')->assertSee('আগে যাঁরা ছিলেন')->assertSee('০১-০১-২০২৬ থেকে ০৯-১২-২০২৬');
        // The number of somebody else, asked for; with a yes it is that person.
        $this->followingRedirects()->from(route('panel.flats.in', [$flat, 'tenant']))->post(route('panel.flats.in.store', [$flat, 'tenant']), ['form_key' => (string) Str::uuid(), 'name' => 'নাসরিন', 'mobile' => '01711000702', 'from' => '2026-12-11', 'payer' => 'tenant'])->assertOk()->assertSee('name="same"', false)->assertSee('নাসরিন সুলতানা');
        $this->post(route('panel.flats.in.store', [$flat, 'tenant']), ['form_key' => (string) Str::uuid(), 'name' => 'নাসরিন', 'mobile' => '01711000702', 'same' => '1', 'from' => '2026-12-11', 'payer' => 'tenant'])->assertSessionHasNoErrors();
        $flat = Flats::find($this->building, (string) $flat->getKey());
        $this->assertSame(['let', 'নাসরিন সুলতানা'], [$flat->state, Flats::payer($flat)->name]);
        $tenant = $flat->peopleNow->firstWhere('kind', 'tenant');
        $this->put(route('panel.flats.person.update', $tenant), ['from' => '2026-12-12', 'sms_ok' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-12', true], [$tenant->refresh()->from_on->toDateString(), $tenant->sms_ok]);
        $this->get(route('panel.flats.out', $tenant))->assertOk()->assertSee('এই ফ্ল্যাটের কোনো বাকি নেই।');
        $this->post(route('panel.flats.out.store', $tenant), ['day' => '2026-12-01'])->assertSessionHasErrors('day');
        $this->post(route('panel.flats.out.store', $tenant), ['day' => '2026-12-22', 'state' => 'owner', 'words' => 'বদলি'])->assertSessionHasNoErrors();
        $this->assertSame(['owner', 'owner'], [$flat->refresh()->state, $flat->payer]);
        $this->get(route('panel.flats.out', $tenant))->assertNotFound();
        $this->delete(route('panel.flats.person.destroy', $tenant))->assertSessionHasNoErrors();
        $this->assertNull(FlatPerson::query()->find($tenant->getKey()));
        $this->post(route('panel.flats.put_away', $flat), ['reason' => 'ভুল করে লেখা'])->assertRedirect(route('panel.flats.index'));
        $this->get(route('panel.flats.away'))->assertOk()->assertSee('শেষ মালিক: মোঃ সাইফুল');
        $this->get(route('panel.flats.show', $flat))->assertOk()->assertSee('এই ফ্ল্যাট তুলে রাখা হয়েছে।');
        $this->post(route('panel.flats.back', $flat))->assertSessionHasNoErrors();
        $this->assertTrue($flat->refresh()->isActive());
    }

    public function test_the_list_of_people_its_paper_and_its_file(): void
    {
        $this->get(route('panel.flats.people'))->assertOk()->assertSee('তানভীর আহমেদ')->assertSee('০১৭১১০০০৭০৫')->assertSee('৫ জনের নাম');
        $this->get(route('panel.flats.people', ['q' => '০৭০৪']))->assertOk()->assertSee('শাহানা পারভীন')->assertDontSee('কামাল হোসেন');
        $this->get(route('panel.flats.people', ['kind' => 'tenant']))->assertOk()->assertSee('তানভীর আহমেদ')->assertDontSee('কামাল হোসেন');
        $this->get(route('panel.flats.people.print'))->assertOk()->assertSee('কামাল হোসেন')->assertDontSee('১৭১১০০০৭০১');
        $this->get(route('panel.flats.people.print', ['mobiles' => 1]))->assertOk()->assertSee('০১৭১১০০০৭০১');
        $this->get(route('panel.flats.people.print', ['export' => 'xlsx', 'mobiles' => 1]))->assertOk()->assertDownload();
        $this->assertSame(2, DB::table('audit_logs')->where('event', 'like', 'community.building.flat.people_%')->count());
    }

    public function test_who_may_do_what_and_another_building(): void
    {
        $flat = $this->flats['A1'];
        $this->asBuildingStaff('viewer');
        $this->get(route('panel.flats.index'))->assertForbidden();
        $this->asBuildingStaff('data_entry', ['community.building.flat.manage', 'core.party.party.view', 'community.building.charge.view']);
        $this->get(route('panel.flats.index'))->assertOk()->assertDontSee(route('panel.flats.create'), false);
        $this->get(route('panel.flats.show', $flat))->assertOk()->assertDontSee('1711000701')->assertDontSee('১৭১১০০০৭০১')->assertDontSee(route('panel.flat_charges.flat', $flat), false);
        $this->get(route('panel.flats.people'))->assertOk()->assertDontSee('১৭১১০০০৭০১')->assertDontSee('1711000701');
        $this->get(route('panel.flats.people.print', ['mobiles' => 1]))->assertForbidden();
        $this->get(route('panel.flats.create'))->assertForbidden();
        $this->post(route('panel.flats.put_away', $flat), ['reason' => 'কারণ'])->assertForbidden();
        $this->get(route('panel.flats.in', [$flat, 'owner']))->assertForbidden();
        $this->signInOwner('apartment');
        $this->get(route('panel.flats.show', $flat))->assertNotFound();
        $this->put(route('panel.flats.person.update', $flat->peopleNow->first()), [])->assertNotFound();
        $this->get(route('panel.flats.index'))->assertOk()->assertSee('এখনো কোনো ফ্ল্যাট লেখা হয়নি');
        $this->signInOwner('retail');
        $this->get(route('panel.flats.index'))->assertRedirect(route('panel.home'));
    }

    public function test_every_page_in_english_and_words_in_both(): void
    {
        $this->assertSame(array_keys(\Illuminate\Support\Arr::dot(require app_path('Modules/Flats/lang/bn/flats.php'))), array_keys(\Illuminate\Support\Arr::dot(require app_path('Modules/Flats/lang/en/flats.php'))));
        $this->withSession(['locale' => 'en'])->withCookie('locale', 'en');
        $flat = $this->flats['B2'];
        $pages = [route('panel.flats.index'), route('panel.flats.create'), route('panel.flats.many', ['floor_from' => 1, 'floor_to' => 2, 'per_floor' => 2]), route('panel.flats.away'), route('panel.flats.people'), route('panel.flats.people.print'), route('panel.flats.show', $flat), route('panel.flats.edit', $flat), route('panel.flats.in', [$flat, 'owner']), route('panel.flats.in', [$flat, 'tenant']), route('panel.flats.out', $flat->peopleNow->last())];

        foreach ($pages as $page) {
            $html = $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/(?<![\w.\/-])(flats|flat_charges|ui)\.[a-z_]+(\.[a-z_]+)*(?![\w(\/])/', strip_tags((string) $html), $page);
        }
    }

    public function test_the_menu_leads_to_the_flats(): void
    {
        $this->get(route('panel.home'))->assertOk()->assertSee(route('panel.flats.index'), false)->assertSee(route('panel.flat_charges.index'), false);
        $this->assertTrue(BusinessModule::query()->withoutGlobalScopes()->where('business_id', $this->building->getKey())->exists());
    }
}
