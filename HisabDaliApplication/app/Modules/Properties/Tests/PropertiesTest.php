<?php

namespace App\Modules\Properties\Tests;

use App\Models\Asset;
use App\Models\AuditLog;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Properties\Models\RentHouse;
use App\Modules\Properties\Models\RentUnit;
use App\Modules\Properties\Support\Houses;
use App\Modules\Properties\Support\RentException;
use App\Modules\Properties\Support\Units;
use App\Modules\Tenants\Support\Tenancies;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** M55.01 Houses and units: assets of M33, states, many at once, away and back, pages and refusals. Added by hand (batch 33). */
class PropertiesTest extends TestCase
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

    public function test_houses_and_units_are_assets_and_the_name_follows(): void
    {
        $this->assertSame(['rent_house', 'শাপলা ভবন'], [$this->house->asset->asset_type, $this->house->asset->name]);
        $this->assertSame(['rent_unit', 'শাপলা ভবন, A1'], [$this->unit['A1']->asset->asset_type, $this->unit['A1']->asset->name]);
        Houses::update($this->house, ['name' => 'পদ্ম ভবন']);
        $this->assertSame('পদ্ম ভবন, A1', Asset::query()->find($this->unit['A1']->getKey())->name);
        $this->refused('there', fn () => Houses::add($this->rent, ['name' => 'পদ্ম-ভবন', 'kind' => 'house'], $this->rentUserId));
        $this->refused('there', fn () => Units::add($this->house, ['number' => 'a-১', 'kind' => 'flat'], $this->rentUserId));

        // A house in use is not closed on the page of assets.
        foreach ([$this->house, $this->unit['A1']] as $row) {
            try {
                AssetRegister::changeStatus($row->asset()->first(), Asset::ARCHIVED, null);
                $this->fail('closed');
            } catch (AssetRuleException $e) {
                $this->assertStringContainsString('বাড়িভাড়ার পাতা', $e->getMessage());
            }
        }
    }

    public function test_the_state_is_read_from_the_tenants(): void
    {
        $this->assertSame(['let', 'empty', 'own'], array_map(fn ($n) => $this->unitNow($n)->state(), ['A1', 'A2', 'B1']));
        $this->assertSame('2026-12-01', $this->unitNow('A2')->stateSince()->toDateString());
        $this->assertNull($this->unitNow('A1')->stateSince());
        Tenancies::leave($this->tenancy, '2026-12-20', null);
        $this->assertSame(['empty', '2026-12-21'], [$this->unitNow('A1')->state(), $this->unitNow('A1')->stateSince()->toDateString()]);
        Units::update($this->unit['A1'], ['use' => 'repair']);
        $this->assertSame(['repair', '2026-12-25'], [$this->unitNow('A1')->state(), $this->unitNow('A1')->stateSince()->toDateString()]);
        // Whoever moves in ends the repair.
        Tenancies::moveIn($this->unit['A1'], ['name' => 'রতন দাস', 'from' => '2026-12-25'], $this->rentUserId);
        $this->assertSame(['let', 'free'], [$this->unitNow('A1')->state(), $this->unitNow('A1')->use]);
        $this->refused('use_let', fn () => Units::update($this->unit['A1'], ['use' => 'own']));
        // Empty ones first.
        $this->assertSame(['A2', 'A1', 'B1'], Units::active($this->rent)->pluck('number')->all());
    }

    public function test_address_rent_meters_and_words_are_nowhere_in_plain_text(): void
    {
        Units::update($this->unit['A2'], ['power_meter' => 'PM-99887', 'gas_meter' => 'GM-55443', 'words' => 'চাবি পাশের বাসায়', 'rent' => 77777_00]);
        $this->assertSame(['rent' => 77777_00, 'power_meter' => 'PM-99887', 'gas_meter' => 'GM-55443', 'words' => 'চাবি পাশের বাসায়'], array_replace(array_fill_keys(RentUnit::HIDDEN, null), $this->unitNow('A2')->content()));
        $plain = DB::table('rent_units')->get()->toJson(JSON_UNESCAPED_UNICODE).DB::table('rent_houses')->get()->toJson(JSON_UNESCAPED_UNICODE).DB::table('assets')->get()->toJson(JSON_UNESCAPED_UNICODE).AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE);

        foreach (['PM-99887', 'GM-55443', 'চাবি পাশের', '7777700', 'গোপন গলি'] as $secret) {
            $this->assertStringNotContainsString($secret, $plain);
        }

        // Saved again without a change: nothing is written.
        $n = AuditLog::query()->count();
        Units::update($this->unit['A2'], $this->unitNow('A2')->content());
        $this->assertSame($n, AuditLog::query()->count());
    }

    public function test_the_common_page_of_assets_opens_for_a_house_and_a_unit(): void
    {
        foreach ([$this->house->getKey(), $this->unit['A1']->getKey()] as $id) {
            $this->get('/panel/assets/'.$id)->assertOk();
            $this->get('/panel/assets/'.$id.'/edit')->assertOk();
        }
    }

    public function test_put_away_and_back(): void
    {
        $this->refused('has_units', fn () => Houses::putAway($this->house));
        $this->refused('lives', fn () => Units::putAway($this->unit['A1']));
        Tenancies::leave($this->tenancy, '2026-12-24', null);

        foreach ($this->unit as $unit) {
            Units::putAway($unit);
        }

        $this->assertSame('archived', $this->unit['A1']->asset()->first()->status);
        $this->refused('away', fn () => Units::putAway($this->unit['A1']));
        Houses::putAway($this->house);
        $this->refused('house_away', fn () => Units::back($this->unit['A1']));
        $this->refused('house_away', fn () => Units::add($this->house, ['number' => 'C1'], $this->rentUserId));
        Houses::back($this->house);
        $this->assertTrue(Units::back($this->unit['A1'])->isActive());
        $this->get('/panel/rent_houses/away')->assertOk()->assertSee('A2')->assertDontSee('শাপলা ভবন, A1');
    }

    public function test_many_units_in_one_go_with_bangla_digits(): void
    {
        $id = (string) $this->house->getKey();
        $page = $this->get('/panel/rent_units/many?house='.$id.'&floor_from=১&floor_to=২&per_floor=৩&pattern=letter&kind=flat')->assertOk();
        $page->assertSee('value="A3"', false)->assertSee('value="B2"', false)->assertSee(__('rent_units.many.there'));
        $rows = [['number' => 'A1', 'floor' => '1'], ['number' => 'A৩', 'floor' => '১', 'sq_ft' => '৮৫০'], ['number' => 'B2', 'floor' => '২'], ['number' => '', 'floor' => '2']];
        $this->post('/panel/rent_units/many', ['house_id' => $id, 'kind' => 'flat', 'rows' => $rows])->assertRedirect('/panel/rent_houses/'.$id)->assertSessionHasNoErrors();
        $this->assertSame(['A1', 'A2', 'A3', 'B1', 'B2'], RentUnit::query()->orderBy('number')->pluck('number')->all());
        $this->assertSame(850, RentUnit::query()->where('number', 'A3')->value('sq_ft'));
        // The same form again makes nothing.
        $this->post('/panel/rent_units/many', ['house_id' => $id, 'kind' => 'flat', 'rows' => $rows]);
        $this->assertSame(5, RentUnit::query()->count());
        $this->post('/panel/rent_units/many', ['house_id' => $id, 'kind' => 'flat', 'rows' => [['number' => 'C1'], ['number' => 'c-1']]])->assertSessionHasErrors('rows');
        $this->get('/panel/rent_units/many?floor_from=1&floor_to=50&per_floor=50')->assertOk()->assertSee(__('rent_units.errors.many_max', ['n' => Display::number(FlatSettings::get('many_max'))]));
    }

    public function test_the_forms_of_a_house_and_a_unit(): void
    {
        // The place of the business is proposed, not asked for again.
        $this->rent->forceFill(['district' => 'gazipur', 'address' => 'কলেজ রোড'])->save();
        $this->asRentOwner();
        $this->get('/panel/rent_houses/create')->assertOk()->assertSee('কলেজ রোড');
        $this->post('/panel/rent_houses', ['name' => 'নদীর বাড়ি', 'kind' => 'tinshed', 'floors' => '১'])->assertSessionHasNoErrors()->assertRedirect();
        $house = RentHouse::query()->where('name', 'নদীর বাড়ি')->firstOrFail();
        $this->assertSame(1, $house->floors);
        $this->post('/panel/rent_houses', ['name' => '', 'kind' => 'palace'])->assertSessionHasErrors(['name', 'kind']);
        $this->post('/panel/rent_units', ['house_id' => $house->getKey(), 'number' => 'রুম ৩', 'kind' => 'room', 'rent' => '৩,৫০০', 'use' => 'free', 'use_on' => '2026-12-10', 'shared' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $unit = RentUnit::query()->where('house_id', $house->getKey())->firstOrFail();
        $this->assertSame([3500_00, true, 'রুম 3'], [$unit->content()['rent'], $unit->shared, $unit->number]);
        $this->get('/panel/rent_units/'.$unit->getKey())->assertOk()->assertSee('৩,৫০০')->assertSee(__('rent_units.form.rent'));
        $this->put('/panel/rent_units/'.$unit->getKey(), ['number' => 'রুম ৩', 'kind' => 'room', 'rent' => '', 'use' => 'repair'])->assertSessionHasNoErrors();
        $this->assertSame([null, 'repair', false], [$unit->fresh()->content()['rent'], $unit->fresh()->use, $unit->fresh()->shared]);
        $this->post('/panel/rent_units', ['house_id' => $house->getKey(), 'number' => 'x', 'kind' => 'room', 'use' => 'free', 'use_on' => '2026-12-26'])->assertSessionHasErrors('use_on');
        // Somebody else's house.
        ['business' => $other] = $this->signInOwner('landlord');
        $this->get('/panel/rent_houses/'.$house->getKey())->assertNotFound();
        $this->get('/panel/rent_units/'.$unit->getKey().'/edit')->assertNotFound();
        $this->post('/panel/rent_units', ['house_id' => $house->getKey(), 'number' => 'z', 'kind' => 'room', 'use' => 'free'])->assertSessionHasErrors('house_id');
        $this->assertSame(0, RentUnit::query()->withoutGlobalScope('business')->where('business_id', $other->getKey())->count());
    }

    public function test_lists_paper_and_file(): void
    {
        $this->get('/panel/rent_houses')->assertOk()->assertSee('শাপলা ভবন')->assertSee(__('rent_houses.tenants', ['n' => '১']))->assertDontSee('গোপন গলি');
        $this->get('/panel/rent_houses/'.$this->house->getKey())->assertOk()->assertSee('গোপন গলি')->assertSee('মালেকা বানু');
        $this->get('/panel/rent_units?state=empty')->assertOk()->assertSee('A2')->assertDontSee('মালেকা বানু');
        $this->get('/panel/rent_units?q=মালেকা')->assertOk()->assertSee('A1')->assertDontSee('>A2<', false);
        $this->get('/panel/rent_units?q=a1')->assertOk()->assertSee('মালেকা বানু');
        $this->get('/panel/rent_units?q=zzz')->assertOk()->assertSee(__('ui.no_match'));
        $this->get('/panel/rent_units/print')->assertOk()->assertSee('মালেকা বানু')->assertSee('১২,৩৪৫');
        $this->assertStringContainsString('spreadsheet', (string) $this->get('/panel/rent_units/print?export=xlsx')->assertOk()->headers->get('content-type'));
        $this->get('/panel')->assertOk()->assertSee(__('rent_tenants.form.new'))->assertSee(__('rent_units.form.new'))->assertDontSee(__('panel.dashboard.q_sale').'</', false);
    }

    /** @return list<string> */
    private function pages(): array
    {
        $u = '/panel/rent_units/'.$this->unit['A2']->getKey();
        $h = '/panel/rent_houses/'.$this->house->getKey();

        return ['/panel/rent_houses', '/panel/rent_houses/create', '/panel/rent_houses/away', $h, $h.'/edit', '/panel/rent_units', '/panel/rent_units/create', '/panel/rent_units/many', '/panel/rent_units/print', $u, $u.'/edit', '/panel/rent_units/'.$this->unit['A1']->getKey().'/edit'];
    }

    public function test_every_page_in_english_has_its_words(): void
    {
        $this->withSession(['locale' => 'en']);

        foreach ($this->pages() as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/\b(rent_houses|rent_units|rent_tenants|rent_papers|flats)\.[a-z_]+/', strip_tags($html), $url);
        }

        $flat = function (string $module, string $file, string $locale): array {
            $rows = Arr::dot(require app_path("Modules/$module/lang/$locale/$file.php"));

            return array_keys($rows);
        };

        foreach ([['Properties', 'rent_houses'], ['Properties', 'rent_units'], ['Tenants', 'rent_tenants'], ['Tenants', 'rent_papers']] as [$module, $file]) {
            $this->assertSame($flat($module, $file, 'bn'), $flat($module, $file, 'en'), $file);
        }
    }

    public function test_index_pages_open_for_a_landlord_without_anything(): void
    {
        $this->signInOwner('landlord');

        foreach (['/panel', '/panel/rent_houses', '/panel/rent_houses/away', '/panel/rent_units', '/panel/rent_units/print', '/panel/rent_tenants', '/panel/rent_tenants?show=left', '/panel/rent_tenants/print', '/panel/rent_tenants/old_papers', '/panel/home_privacy', '/panel/parties', '/panel/loans', '/panel/documents'] as $url) {
            $this->get($url)->assertOk();
        }

        // First the house, then the unit, then the tenant.
        $this->get('/panel/rent_units/create')->assertRedirect('/panel/rent_houses/create');
        $this->get('/panel/rent_tenants/create')->assertRedirect('/panel/rent_units/create');
    }

    public function test_only_while_the_module_is_on(): void
    {
        $this->signInOwner('farm');
        $this->assertContains($this->get('/panel/rent_houses')->getStatusCode(), [302, 403, 404]);
    }

    /** A letter keeps English digits beside it, however it was typed; a number without one has the digits of the page. */
    public function test_how_the_number_of_a_unit_is_written(): void
    {
        foreach (['A2' => 'A2', 'B-১২' => 'B-12', 'রুম 3' => 'রুম ৩', '12' => '১২'] as $typed => $shown) {
            $unit = (new RentUnit)->forceFill(['number' => (string) $typed])->setRelation('house', $this->house);
            $this->assertSame($shown, $unit->label());
            $this->assertSame($this->house->name.', '.$shown, $unit->fullLabel());
        }

        // The mark "empty" is as wide as its word, also with a date below it.
        $this->get('/panel/rent_units?state=empty')->assertOk()->assertSee('inline-block rounded-full', false)->assertDontSee('"block rounded-full', false);
    }
}
