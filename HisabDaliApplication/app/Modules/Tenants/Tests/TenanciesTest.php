<?php

namespace App\Modules\Tenants\Tests;

use App\Models\AuditLog;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartyRoleException;
use App\Modules\Parties\Support\PartyRoles;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\Units;
use App\Modules\Properties\Tests\RentSetup;
use App\Modules\Tenants\Models\RentTenancy;
use App\Modules\Tenants\Support\Tenancies;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M55.01 Tenants: moving in, to another unit and out, one person for a mobile, refusals, and nothing in the books. Added by hand (batch 33). */
class TenanciesTest extends TestCase
{
    use RefreshDatabase;
    use RentSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRent();
    }

    /** @param callable(): mixed $do */
    private function refused(string $reason, callable $do): void
    {
        try {
            $do();
            $this->fail('Not refused: '.$reason);
        } catch (RentException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    /** @param array<string, mixed> $more @return array<string, mixed> */
    private function form(string $unit = 'A2', array $more = []): array
    {
        return $more + ['unit_id' => (string) $this->unit[$unit]->getKey(), 'name' => 'হারুন অর রশিদ', 'mobile' => '০১৭১১-০০০৮২২', 'from' => '2026-12-20', 'people' => '৩', 'words' => 'দুই মাস থাকবেন বলেছেন', 'form_key' => (string) Str::uuid()];
    }

    public function test_moving_in_from_the_form_makes_one_party_with_the_role_tenant(): void
    {
        $form = $this->form();
        $this->get('/panel/rent_tenants/create?unit='.$form['unit_id'])->assertOk()->assertSee(__('rent_tenants.advance'))->assertDontSee('শাপলা ভবন, A1');
        $this->post('/panel/rent_tenants', $form)->assertRedirect()->assertSessionHasNoErrors();
        $row = RentTenancy::query()->where('unit_id', $form['unit_id'])->firstOrFail();
        $this->assertSame(['+8801711000822', ['tenant'], 3, 'দুই মাস থাকবেন বলেছেন'], [$row->party->mobile, $row->party->roleKeys(), $row->people, $row->content()['words']]);
        // Sent twice: once.
        $this->post('/panel/rent_tenants', $form)->assertRedirect('/panel/rent_tenants/'.$row->getKey());
        $this->assertSame([2, 2], [RentTenancy::query()->count(), Party::query()->count()]);
        $this->get('/panel/rent_tenants/'.$row->getKey())->assertOk()->assertSee('হারুন অর রশিদ')->assertSee('দুই মাস থাকবেন')->assertSee(__('rent_agreements.write'))->assertSee(__('rent_advances.take.short'))->assertSee(__('rent_papers.write'));
        $this->get('/panel/rent_tenants')->assertOk()->assertSee('হারুন')->assertSee('মালেকা')->assertDontSee('দুই মাস থাকবেন');
        $this->get('/panel/rent_tenants?q=০৮২২')->assertOk()->assertSee('হারুন')->assertDontSee('মালেকা');
        $this->get('/panel/rent_tenants?q=a1')->assertOk()->assertSee('মালেকা')->assertDontSee('হারুন');
        $this->get('/panel/rent_tenants/print')->assertOk()->assertSee('মালেকা')->assertDontSee('দুই মাস');
        $this->assertStringContainsString('spreadsheet', (string) $this->get('/panel/rent_tenants/print?export=xlsx')->assertOk()->headers->get('content-type'));
    }

    public function test_one_person_is_one_party_by_mobile(): void
    {
        $this->post('/panel/rent_tenants', $this->form('A2', ['mobile' => '01711000811']))->assertSessionHasErrors('mobile')->assertSessionHas('ask', 'same');
        $this->post('/panel/rent_tenants', $this->form('A2', ['mobile' => '01711000811', 'same' => '1']))->assertSessionHasNoErrors();
        $this->assertSame(1, Party::query()->count());
        $this->refused('same_name', fn () => Tenancies::moveIn($this->unit['B1'], ['name' => 'মালেকা  বানু', 'mobile' => null], $this->rentUserId));
        Tenancies::moveIn($this->unit['B1'], ['name' => 'মালেকা বানু', 'again' => true], $this->rentUserId);
        $this->assertSame(2, Party::query()->count());
        // Somebody of the party list who never rented here is not picked by id.
        $other = Party::query()->create(['name' => 'দোকানদার']);
        $this->refused('party', fn () => Tenancies::moveIn($this->unit['B1'], ['party_id' => (string) $other->getKey()], $this->rentUserId));
    }

    public function test_one_tenancy_at_a_time_unless_the_unit_is_shared(): void
    {
        $this->refused('taken', fn () => Tenancies::moveIn($this->unit['A1'], ['name' => 'রতন দাস'], $this->rentUserId));
        Units::update($this->unit['A1'], ['shared' => true]);
        Tenancies::moveIn($this->unit['A1'], ['name' => 'রতন দাস'], $this->rentUserId);
        $this->assertSame(2, $this->unitNow('A1')->tenanciesNow->count());
        $this->refused('person_there', fn () => Tenancies::moveIn($this->unit['A1'], ['party_id' => (string) $this->tenancy->party_id], $this->rentUserId));
        $this->refused('not_shared', fn () => Units::update($this->unit['A1'], ['shared' => false]));

        // The database says so too.
        $this->expectException(UniqueConstraintViolationException::class);
        (new RentTenancy)->forceFill(['business_id' => $this->rent->getKey(), 'unit_id' => $this->unit['A1']->getKey(), 'party_id' => $this->tenancy->party_id, 'from_on' => '2026-12-25', 'shared' => true])->save();
    }

    public function test_days_that_cannot_be(): void
    {
        $this->refused('from_later', fn () => Tenancies::moveIn($this->unit['A2'], ['name' => 'রতন দাস', 'from' => '2027-06-01'], $this->rentUserId));
        $this->refused('before_from', fn () => Tenancies::leave($this->tenancy, '2026-05-31', null));
        $this->refused('day_later', fn () => Tenancies::leave($this->tenancy, '2026-12-26', null));
        Tenancies::leave($this->tenancy, '2026-12-20', 'নিজের বাড়িতে গেছেন');
        $this->refused('not_now', fn () => Tenancies::leave($this->tenancy, '2026-12-21', null));
        $this->refused('from_before', fn () => Tenancies::moveIn($this->unit['A1'], ['name' => 'রতন দাস', 'from' => '2026-12-19'], $this->rentUserId));
        $next = Tenancies::moveIn($this->unit['A1'], ['name' => 'রতন দাস', 'from' => '2026-12-20'], $this->rentUserId);
        $this->refused('taken', fn () => Tenancies::reopen($this->tenancy));
        $this->refused('from_before', fn () => Tenancies::change($next, ['from' => '2026-12-01']));
        Tenancies::remove($next);
        Tenancies::reopen($this->tenancy);
        $this->assertTrue($this->tenancy->fresh()->isNow());
        $this->assertNull($this->tenancy->fresh()->content()['end_words']);
        // Written today for the first of next month.
        $coming = Tenancies::moveIn($this->unit['A2'], ['name' => 'জুঁই আক্তার', 'from' => '2027-01-01'], $this->rentUserId);
        $this->assertTrue($coming->isComing());
        $this->get('/panel/rent_tenants')->assertOk()->assertSee('আসবেন');
    }

    public function test_leaving_and_moving_from_the_pages(): void
    {
        $url = '/panel/rent_tenants/'.$this->tenancy->getKey();
        $this->get($url.'/move')->assertOk()->assertSee('A2')->assertSee('মালেকা বানু');
        $this->post($url.'/move', ['unit_id' => (string) $this->unit['A1']->getKey(), 'from' => '2026-12-20'])->assertSessionHasErrors('unit_id');
        $this->post($url.'/move', ['unit_id' => (string) $this->unit['A2']->getKey(), 'from' => '2026-06-01'])->assertSessionHasErrors('from');
        $this->post($url.'/move', ['unit_id' => (string) $this->unit['A2']->getKey(), 'from' => '2026-12-20'])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-19', $this->tenancy->fresh()->until_on->toDateString());
        $new = RentTenancy::query()->now()->firstOrFail();
        $this->assertSame([(string) $this->unit['A2']->getKey(), 4, (string) $this->tenancy->party_id], [(string) $new->unit_id, $new->people, (string) $new->party_id]);
        $this->assertSame(['let', 'empty'], [$this->unitNow('A2')->state(), $this->unitNow('A1')->state()]);

        $this->get('/panel/rent_tenants/'.$new->getKey())->assertOk()->assertSee('শাপলা ভবন, A1')->assertSee(__('documents.no_photos'))->assertDontSee('আইলের');
        $this->get('/panel/rent_tenants/'.$new->getKey().'/leave')->assertOk()->assertSee(__('rent_tenants.leave.advance'));
        $this->post('/panel/rent_tenants/'.$new->getKey().'/leave', ['day' => '2026-12-24', 'words' => 'চাবি দিয়ে গেছেন'])->assertSessionHasNoErrors();
        $this->get('/panel/rent_tenants/'.$new->getKey())->assertOk()->assertSee('চাবি দিয়ে গেছেন');
        $this->get('/panel/rent_tenants/'.$new->getKey().'/leave')->assertNotFound();
        $this->get('/panel/rent_tenants?show=left')->assertOk()->assertSee('মালেকা বানু');
        $this->get('/panel/rent_units/'.$this->unit['A2']->getKey())->assertOk()->assertSee('মালেকা বানু')->assertSee(__('rent_units.show.history'));
        $this->post('/panel/rent_tenants/'.$new->getKey().'/reopen')->assertSessionHasNoErrors();
        $this->assertTrue($new->fresh()->isNow());
        $this->delete('/panel/rent_tenants/'.$new->getKey())->assertRedirect('/panel/rent_tenants');
        $this->assertNull($new->fresh());
    }

    public function test_putting_right_a_name_mobile_and_day(): void
    {
        $url = '/panel/rent_tenants/'.$this->tenancy->getKey();
        $this->get($url.'/edit')->assertOk();
        $this->put($url, ['name' => 'মালেকা বেগম', 'mobile' => '০১৭১১০০০৮১২', 'from' => '2026-05-01', 'people' => '৫', 'words' => 'রাতে গেট বন্ধ'])->assertSessionHasNoErrors();
        $row = $this->tenancy->fresh();
        $this->assertSame(['মালেকা বেগম', '+8801711000812', '2026-05-01', 5, 'রাতে গেট বন্ধ'], [$row->party->name, $row->party->mobile, $row->from_on->toDateString(), $row->people, $row->content()['words']]);
        Party::query()->create(['name' => 'আরেকজন', 'mobile' => '+8801711000899']);
        $this->put($url, ['name' => 'মালেকা বেগম', 'mobile' => '01711000899', 'from' => '2026-05-01'])->assertSessionHasErrors('mobile');
        $this->put($url, ['name' => 'মালেকা ১২', 'mobile' => '123', 'from' => 'x'])->assertSessionHasErrors(['name', 'mobile', 'from']);
    }

    public function test_nothing_is_written_into_the_books_and_nobody_is_told(): void
    {
        $count = fn () => array_map(fn (string $t) => DB::table($t)->count(), ['vouchers', 'ledger_entries', 'ledger_lines', 'sms_messages', 'notifications']);
        $before = $count();
        $this->post('/panel/rent_tenants', $this->form('A2', ['advance' => '50000', 'rent' => '9000', 'amount' => '9000']))->assertSessionHasNoErrors();
        $row = RentTenancy::query()->where('unit_id', $this->unit['A2']->getKey())->firstOrFail();
        $this->put('/panel/rent_tenants/'.$row->getKey(), ['name' => 'হারুন', 'from' => '2026-12-19', 'people' => '2'])->assertSessionHasNoErrors();
        $this->put('/panel/rent_tenants/'.$row->getKey().'/papers', ['nid' => '1234567890'])->assertSessionHasNoErrors();
        $this->post('/panel/rent_tenants/'.$row->getKey().'/leave', ['day' => '2026-12-24'])->assertSessionHasNoErrors();
        $this->post('/panel/rent_houses', ['name' => 'নতুন', 'kind' => 'house']);
        $this->put('/panel/rent_units/'.$this->unit['A2']->getKey(), ['number' => 'A2', 'kind' => 'flat', 'rent' => '9000', 'use' => 'free'])->assertSessionHasNoErrors();
        $this->assertSame($before, $count());

        foreach (['/panel/rent_tenants/create', '/panel/rent_tenants/'.$this->tenancy->getKey(), '/panel/rent_tenants/'.$this->tenancy->getKey().'/edit'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('name="advance"', false)->assertDontSee('name="rent"', false);
        }
    }

    public function test_the_log_and_the_table_hold_no_name_mobile_or_word(): void
    {
        Tenancies::change($this->tenancy, ['words' => 'গোপন কথা']);
        Tenancies::leave($this->tenancy, '2026-12-20', 'ঝগড়া করে গেছেন');
        $this->assertStringNotContainsString('গোপন', DB::table('rent_tenancies')->get()->toJson(JSON_UNESCAPED_UNICODE));
        $log = AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE);

        foreach (['মালেকা', '1711000811', 'গোপন', 'ঝগড়া'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }

        $this->assertTrue(AuditLog::query()->where('event', 'home.rent.tenant.left')->exists());
    }

    public function test_the_role_cannot_be_closed_while_the_tenant_lives_there(): void
    {
        $party = $this->tenancy->party;
        PartyRoles::open($party, 'customer');
        $e = PartyRoles::closeRefusal($party->fresh(), 'tenant');
        $this->assertInstanceOf(PartyRoleException::class, $e);
        $this->assertStringContainsString('A1', $e->getMessage());
        $this->delete('/panel/parties/'.$party->getKey())->assertSessionHas('error');
        $this->assertNotNull($party->fresh());
        Tenancies::leave($this->tenancy, '2026-12-20', null);
        $this->assertNull(PartyRoles::closeRefusal($party->fresh(), 'tenant'));
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->withSession(['locale' => 'en']);
        $url = '/panel/rent_tenants/'.$this->tenancy->getKey();

        foreach (['/panel/rent_tenants', '/panel/rent_tenants?show=left', '/panel/rent_tenants/create', '/panel/rent_tenants/print', '/panel/rent_tenants/old_papers', $url, $url.'/edit', $url.'/leave', $url.'/move', $url.'/papers'] as $page) {
            $html = (string) $this->get($page)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(rent_houses|rent_units|rent_tenants|rent_papers|flats)\.[a-z_]+/', strip_tags($html), $page);
        }
    }
}
