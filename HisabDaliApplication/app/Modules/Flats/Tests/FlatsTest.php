<?php

namespace App\Modules\Flats\Tests;

use App\Models\Asset;
use App\Modules\Assets\Support\AssetRegister;
use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\CommunityPeople\Support\CommunityException;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Models\FlatPerson;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\FlatPeople;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Parties\Models\Party;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M50.01 Flats and who owns or rents them: the services. Added by hand (batch 31). */
class FlatsTest extends TestCase
{
    use BuildingSetup;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBuilding();
    }

    public function test_a_flat_is_an_asset_and_the_list_is_in_order(): void
    {
        Flats::add($this->building, ['number' => 'A10', 'floor' => 1], $this->buildingUserId);
        Flats::add($this->building, ['number' => 'এ-১', 'block' => 'ভবন ২', 'floor' => 1], $this->buildingUserId);
        $this->assertSame(['A১', 'A২', 'A১০', 'B১', 'B২', 'ভবন ২, এ-১'], $this->labels());
        $asset = $this->flats['A1']->asset;
        $this->assertSame(['flat', 'ফ্ল্যাট A1', 'own', 'ফ্ল্যাট'], [$asset->asset_type, $asset->name, $asset->ownership, $asset->typeLabel()]);
        $this->assertStringStartsWith('FL-', $asset->code);
        $options = Flats::options($this->building);
        $this->assertSame('A১ · কামাল হোসেন', $options[(string) $this->flats['A1']->getKey()]);
        $this->assertSame([], AssetRegister::uses($this->flats['A1']->asset->forceFill(['asset_type' => 'building'])));
    }

    public function test_a_number_is_there_once_however_it_is_typed(): void
    {
        $this->refused('there', 'number', fn () => Flats::add($this->building, ['number' => ' a - ১ '], $this->buildingUserId));
        $this->refused('number', 'number', fn () => Flats::add($this->building, ['number' => ' - '], $this->buildingUserId));
        $made = Flats::many($this->building, [['number' => 'A1'], ['number' => 'C1', 'floor' => 3], ['number' => ''], ['number' => 'C2', 'floor' => 3]], $this->buildingUserId);
        $this->assertCount(2, $made);
        $this->assertCount(0, Flats::many($this->building, [['number' => 'C1'], ['number' => 'C2']], $this->buildingUserId));
        $this->refused('twice', 'rows', fn () => Flats::many($this->building, [['number' => 'D1'], ['number' => 'd-1']], $this->buildingUserId));
        $this->refused('nothing', 'rows', fn () => Flats::many($this->building, [['number' => ' ']], $this->buildingUserId));
        $this->refused('there', 'number', fn () => Flats::update($this->flats['A1'], ['number' => 'A2']));
        Flats::update($this->flats['A1'], ['number' => 'A-1', 'sq_ft' => 1050]);
        $this->assertSame(['ফ্ল্যাট A-1', 1050], [Asset::query()->find($this->flats['A1']->getKey())->name, Flats::find($this->building, (string) $this->flats['A1']->getKey())->sq_ft]);
    }

    public function test_owner_tenant_and_who_pays(): void
    {
        [$b1, $b2] = [$this->flats['B1'], $this->flats['B2']];
        $this->assertSame('শাহানা পারভীন', Flats::owner($b2)->name);
        $this->assertSame('তানভীর আহমেদ', Flats::tenant($b2)->name);
        $this->assertTrue(Flats::payer($b2)->is($this->flatTenant));
        $this->assertTrue(Flats::payer($b1)->is($this->flatOwners['B1']));
        $this->assertNull(Flats::tenant($b1));
        $people = Flats::people($this->building);
        $this->assertSame([['A1', 'owner', true], ['A2', 'owner', false], ['B1', 'owner', false], ['B2', 'owner', false], ['B2', 'tenant', true]], $people->map(fn ($r) => [$r->flat->number, $r->kind, $r->sms_ok])->all());
        // The tenant leaves: the owner pays again, and who has no flat any more is no member any more.
        $row = $b2->peopleNow->firstWhere('kind', FlatPerson::TENANT);
        $this->refused('until_first', 'day', fn () => FlatPeople::moveOut($row, '2026-05-31', null, $this->buildingUserId));
        $this->refused('day_later', 'day', fn () => FlatPeople::moveOut($row, '2026-12-24', null, $this->buildingUserId));
        FlatPeople::moveOut($row, '2026-12-20', 'বদলি', $this->buildingUserId);
        $b2 = Flats::find($this->building, (string) $b2->getKey());
        $this->assertSame([Flat::EMPTY, FlatPerson::OWNER, 'শাহানা পারভীন'], [$b2->state, $b2->payer, Flats::payer($b2)->name]);
        $this->assertFalse(People::isNow($this->flatTenant, People::row($this->flatTenant), People::MEMBER));
        $this->assertCount(2, $b2->people);
        $this->refused('not_now', 'day', fn () => FlatPeople::moveOut($row, '2026-12-21', null, $this->buildingUserId));
    }

    public function test_one_person_with_many_flats_and_a_sale(): void
    {
        [$a2, $b1] = [$this->flats['A2'], $this->flats['B1']];
        $key = (string) Str::uuid();
        $data = ['name' => 'কামাল  হোসেন', 'mobile' => '০১৭১১০০০৭০১', 'from' => '2026-12-01', 'replace' => true, 'form_key' => $key];
        $row = FlatPeople::moveIn($a2, 'owner', $data, $this->buildingUserId);
        $this->assertTrue(FlatPeople::moveIn($a2, 'owner', $data, $this->buildingUserId)->is($row));
        $this->assertTrue($row->party->is($this->flatOwners['A1']));
        $this->assertTrue($row->sms_ok, 'the word about SMS is one for all flats');
        $old = FlatPerson::query()->where('party_id', $this->flatOwners['A2']->getKey())->sole();
        $this->assertSame('2026-11-30', $old->until_on->toDateString());
        $this->assertFalse(People::isNow($this->flatOwners['A2'], People::row($this->flatOwners['A2']), People::MEMBER));
        FlatPeople::change($row, ['sms_ok' => false], $this->buildingUserId);
        $this->assertSame(0, FlatPerson::query()->where('party_id', $this->flatOwners['A1']->getKey())->where('sms_ok', true)->count());
        // The mobile of somebody else, and a second owner beside the first.
        $this->expectRefusal(CommunityException::class, 'mobile_other', fn () => FlatPeople::moveIn($b1, 'owner', ['name' => 'অন্য মানুষ', 'mobile' => '01711000701'], $this->buildingUserId));
        FlatPeople::moveIn($b1, 'owner', ['party_id' => (string) $this->flatOwners['A1']->getKey()], $this->buildingUserId);
        $this->refused('full', 'replace', fn () => FlatPeople::moveIn($b1, 'owner', ['name' => 'তৃতীয় জন'], $this->buildingUserId));
        $this->refused('person_there', 'party_id', fn () => FlatPeople::moveIn($b1, 'owner', ['party_id' => (string) $this->flatOwners['A1']->getKey(), 'replace' => true], $this->buildingUserId));
        // Written by mistake: taken away again, and still a member for the other flats.
        FlatPeople::remove(FlatPerson::query()->where('asset_id', $b1->getKey())->where('party_id', $this->flatOwners['A1']->getKey())->sole());
        $this->assertCount(1, Flats::find($this->building, (string) $b1->getKey())->people);
        $this->assertTrue(People::isNow($this->flatOwners['A1'], People::row($this->flatOwners['A1']), People::MEMBER));
        $this->assertCount(2, FlatPeople::of($this->building, $this->flatOwners['A1']));
    }

    public function test_somebody_of_another_business_cannot_be_an_owner(): void
    {
        $other = $this->flatOwners['A1'];
        $stranger = $other->replicate(['mobile']);
        $mine = $this->building;
        ['business' => $theirs] = $this->signInOwner('apartment');
        $stranger->forceFill(['business_id' => $theirs->getKey()])->save();
        $this->asBuildingOwner();
        $this->expectRefusal(CommunityException::class, 'party', fn () => FlatPeople::moveIn($this->flats['A1'], 'owner', ['party_id' => (string) $stranger->getKey()], $this->buildingUserId));
        $this->assertNull(Flats::find($theirs, (string) $this->flats['A1']->getKey()));
        $this->assertCount(0, Flats::active($theirs));
        $this->assertCount(4, Flats::active($mine));
    }

    public function test_put_away_and_back(): void
    {
        $flat = $this->flats['A1'];

        try {
            AssetRegister::changeStatus($flat->asset, Asset::ARCHIVED, 'ভুল');
            $this->fail('put away on the page of assets');
        } catch (AssetRuleException $e) {
            $this->assertStringContainsString('ফ্ল্যাটের পাতায়', $e->getMessage());
        }

        Flats::putAway($flat, 'ভুল করে লেখা', $this->buildingUserId);
        $this->assertSame(['A২', 'B১', 'B২'], $this->labels());
        $this->assertSame([Asset::ARCHIVED, 0], [Asset::query()->find($flat->getKey())->status, $flat->peopleNow()->count()]);
        $this->assertCount(1, Flats::away($this->building));
        $this->refused('away', 'name', fn () => FlatPeople::moveIn($flat, 'owner', ['name' => 'কেউ'], $this->buildingUserId));
        // Its number is free, so it cannot come back while another one has it.
        $new = Flats::add($this->building, ['number' => 'A1'], $this->buildingUserId);
        $this->refused('there', 'number', fn () => Flats::back($flat));
        Flats::putAway($new, 'ভুল', $this->buildingUserId);
        Flats::back($flat);
        $this->assertSame(['A১', 'A২', 'B১', 'B২'], $this->labels());
        $this->assertTrue(Asset::query()->find($flat->getKey())->isActive());
    }

    public function test_settings_keep_only_their_keys_and_nothing_costs_at_the_start(): void
    {
        $this->assertSame([null, null], [FlatSettings::of($this->building)['fine_paisa'], FlatSettings::of($this->building)['charge_paisa']]);
        FlatSettings::save($this->building, ['last_day' => 10, 'nonsense' => 1]);
        $this->assertSame(['last_day' => 10], $this->building->fresh()->settings['building']);
    }

    public function test_the_change_log_has_no_mobile_and_a_closed_building_is_forgotten(): void
    {
        $this->assertSame(0, DB::table('audit_logs')->where('business_id', $this->building->getKey())->where('event', 'like', 'community.building.%')->where(fn ($q) => $q->whereRaw("coalesce(summary, '') like '%01711000%'")->orWhereRaw("coalesce(meta::text, '') like '%1711000%'"))->count());
        FlatPeople::forget($this->buildingUserId);
        $this->assertSame(5, FlatPerson::query()->count());
        $this->building->forceFill(['status' => 'closed'])->save();
        FlatPeople::forget($this->buildingUserId);
        $this->assertSame([0, 4], [DB::table('flat_people')->count(), DB::table('flats')->count()]);
    }

    /** @return list<string> */
    private function labels(): array
    {
        app()->setLocale('bn');

        return Flats::active($this->building)->map(fn (Flat $f) => $f->label())->all();
    }

    private function refused(string $reason, string $field, Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (FlatException $e) {
            $this->assertSame([$reason, $field], [$e->reason, $e->field]);
            $this->assertStringNotContainsString('errors.', $e->userMessage());
        }
    }

    private function expectRefusal(string $class, string $reason, Closure $do): void
    {
        try {
            $do();
            $this->fail('not refused: '.$reason);
        } catch (CommunityException $e) {
            $this->assertSame([$class, $reason], [$e::class, $e->reason]);
        }
    }
}
