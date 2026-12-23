<?php

namespace App\Modules\TravelPackages\Tests;

use App\Models\AuditLog;
use App\Models\BusinessModule;
use App\Modules\TravelPackages\Models\TravelGroup;
use App\Modules\TravelPackages\Models\TravelPackage;
use App\Modules\TravelPackages\Support\Groups;
use App\Modules\TravelPackages\Support\TravelSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** M44.01 Pages of packages, groups, settings, the paper to give out and the list of who travels. Added by hand (batch 27). */
class TravelPagesTest extends TestCase
{
    use RefreshDatabase;
    use TravelSetup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTravel();
    }

    public function test_every_page_opens_in_both_languages(): void
    {
        $this->book([['FATEMA', $this->fatema], [null, null]]);
        $g = ['travelGroup' => $this->group];
        $urls = [route('panel.travel_packages.index'), route('panel.travel_packages.index', ['show' => 'old', 'kind' => 'hajj', 'q' => 'x']), route('panel.travel_packages.create'), route('panel.travel_packages.show', $this->umrah), route('panel.travel_packages.edit', $this->umrah), route('panel.travel_packages.settings'),
            route('panel.travel_packages.groups.create', $this->umrah), route('panel.travel_packages.groups.show', $g), route('panel.travel_packages.groups.edit', $g), route('panel.travel_packages.groups.paper', $g), route('panel.travel_packages.groups.paper', $g + ['print' => 1]),
            route('panel.travel_packages.groups.people', $g), route('panel.travel_packages.groups.people', $g + ['print' => 1])];

        foreach (['bn', 'en'] as $locale) {
            foreach ($urls as $url) {
                $page = preg_replace('/(href|action|src)="[^"]*"/', '', $this->withSession(['locale' => $locale])->get($url)->assertOk()->getContent());

                foreach (['travel_packages.', 'travellers.', 'A01234567'] as $never) {
                    $this->assertStringNotContainsString($never, $page, $url.' '.$locale);
                }
            }
        }
    }

    public function test_a_group_is_written_with_bangla_digits_and_only_once(): void
    {
        $data = ['form_key' => (string) Str::uuid(), 'name' => 'ওমরাহ এপ্রিল', 'departs_on' => '2027-04-10', 'returns_on' => '2027-04-24', 'seats' => '২৫', 'booking_open' => '1', 'prices' => [
            ['name' => '২ জনের রুম', 'for_whom' => 'adult', 'price' => '১,৬৫,০০০'], ['name' => '', 'for_whom' => 'infant', 'no_seat' => '1', 'price' => '৩০০০০.৫০'], ['name' => '', 'for_whom' => 'adult', 'price' => ''],
        ]];
        $this->post(route('panel.travel_packages.groups.store', $this->umrah), $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('panel.travel_packages.groups.store', $this->umrah), $data)->assertRedirect();
        $group = TravelGroup::query()->where('name', 'ওমরাহ এপ্রিল')->sole();
        $this->assertSame(25, $group->seats);
        $this->assertSame([[16500000, true], [3000050, false]], $group->prices->map(fn ($p) => [$p->price_paisa, $p->takes_seat])->all());
        $this->post(route('panel.travel_packages.groups.store', $this->umrah), ['returns_on' => '2027-04-01', 'prices' => [['name' => 'x', 'for_whom' => 'adult', 'price' => '']]] + $data)->assertSessionHasErrors(['returns_on', 'prices.0.price']);
    }

    public function test_seats_are_counted_from_bookings_and_never_fewer_than_taken(): void
    {
        $this->book([['ক', null], ['খ', null], ['কোলে', null, false]]);
        $this->book([['গ', null]], 'waiting');
        $this->assertSame(2, Groups::seatsTaken($this->group));
        $this->assertSame(['seats' => 10, 'taken' => 2, 'left' => 8, 'waiting' => 1], Groups::counts([$this->group])[(string) $this->group->getKey()]);
        $data = ['name' => 'ওমরাহ মার্চ', 'departs_on' => '2027-03-10', 'returns_on' => '2027-03-24', 'seats' => '১', 'prices' => [['for_whom' => 'adult', 'price' => '100']]];
        $this->put(route('panel.travel_packages.groups.update', $this->group), $data)->assertSessionHasErrors('seats');
        $this->put(route('panel.travel_packages.groups.update', $this->group), ['seats' => '২'] + $data)->assertSessionHasNoErrors();
        $this->assertSame(0, Groups::seatsLeft($this->group->fresh()));
        $this->post(route('panel.travel_packages.groups.move', $this->group), ['to' => 'cancelled', 'reason' => 'হবে না'])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('active', $this->group->fresh()->state);
        $this->assertSame(14500000, (int) DB::table('travel_booking_lines')->min('price_paisa'));
    }

    public function test_steps_copy_and_delete(): void
    {
        $this->post(route('panel.travel_packages.groups.copy', $this->group), ['copy_day' => '2027-05-01', 'copy_name' => 'ওমরাহ মে', 'form_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $copy = TravelGroup::query()->where('name', 'ওমরাহ মে')->sole();
        $this->assertSame('2027-05-15', $copy->returns_on->toDateString());
        $this->post(route('panel.travel_packages.groups.move', $copy), ['to' => 'active'])->assertSessionHas('success');
        $this->post(route('panel.travel_packages.groups.move', $copy), ['to' => 'cancelled'])->assertSessionHasErrors('reason');
        $this->post(route('panel.travel_packages.groups.move', $copy), ['to' => 'cancelled', 'reason' => 'যাত্রী কম'])->assertSessionHas('success');
        $this->get(route('panel.travel_packages.groups.edit', $copy))->assertRedirect(route('panel.travel_packages.groups.show', $copy));
        $this->delete(route('panel.travel_packages.destroy', $this->umrah))->assertSessionHas('error');
        $this->assertModelExists($this->umrah);
    }

    public function test_the_paper_carries_the_licences_and_warns_only_the_agency(): void
    {
        $g = ['travelGroup' => $this->group];
        $this->get(route('panel.travel_packages.groups.paper', $g))->assertOk()->assertSee('ট্রাভেল এজেন্সি নিবন্ধন')->assertSee('১,৪৫,০০০');
        $this->get(route('panel.travel_packages.groups.paper', $g + ['print' => 1]))->assertOk()->assertDontSee('লেখা হয়নি')->assertDontSee('খালি');
        $this->put(route('panel.travel_packages.settings.save'), ['agency_no' => 'TA-77', 'agency_until' => '2028-01-31', 'umrah_no' => 'U-5', 'umrah_until' => '2026-01-31', 'passport_months' => '৭', 'vaccine_days' => '১০', 'vaccine_years' => '5', 'vaccine_years_other' => '3', 'keep_months' => '12'])->assertSessionHasNoErrors();
        $this->assertSame(7, TravelSettings::of($this->agency->fresh())['passport_months']);
        $this->get(route('panel.travel_packages.groups.paper', $g + ['print' => 1]))->assertOk()->assertSee('TA-77')->assertSee('U-5');
        $this->get(route('panel.travel_packages.groups.show', $g))->assertOk()->assertSee('৩১', false)->assertSee(__('travel_packages.settings.title'));
        $this->put(route('panel.travel_packages.settings.save'), ['passport_months' => '99'])->assertSessionHasErrors(['passport_months', 'vaccine_days']);
    }

    public function test_the_list_of_people_and_whole_numbers(): void
    {
        $this->book([['FATEMA', $this->fatema], ['KARIM', $this->karim], [null, null]]);
        $g = ['travelGroup' => $this->group];
        $this->get(route('panel.travel_packages.groups.people', $g))->assertOk()->assertSee('FATEMA BEGUM')->assertSee('4567')->assertSee('নাম পরে')->assertDontSee('A01234567');
        $this->assertSame(0, AuditLog::query()->withoutGlobalScopes()->where('event', 'service.travel.group.list_seen')->count());
        $this->get(route('panel.travel_packages.groups.people', $g + ['whole' => 1]))->assertOk()->assertSee('A01234567');
        $log = AuditLog::query()->withoutGlobalScopes()->where('event', 'service.travel.group.list_seen')->sole();
        $this->assertStringNotContainsString('A01234567', json_encode($log->toArray()));

        $file = $this->get(route('panel.travel_packages.groups.people', $g + ['export' => 'xlsx']))->assertOk();
        $this->assertStringNotContainsString('A01234567', $this->sheet($file->getContent()));
        $this->assertStringContainsString('A01234567', $this->sheet($this->get(route('panel.travel_packages.groups.people', $g + ['export' => 'xlsx', 'whole' => 1]))->assertOk()->getContent()));
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('event', 'service.travel.group.list_exported')->count());

        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.travel_packages.groups.people', $g))->assertOk()->assertDontSee('whole=1');
        $this->get(route('panel.travel_packages.groups.people', $g + ['whole' => 1]))->assertForbidden();
        $this->asAgencyStaff('viewer');
        $this->get(route('panel.travel_packages.groups.people', $g))->assertForbidden();
    }

    public function test_rights_other_businesses_and_the_module(): void
    {
        $this->asAgencyStaff('data_entry');
        $this->get(route('panel.travel_packages.index'))->assertOk()->assertDontSee(route('panel.travel_packages.create'));
        $this->get(route('panel.travel_packages.groups.show', $this->group))->assertOk()->assertDontSee(route('panel.travel_packages.groups.move', $this->group));
        $this->get(route('panel.travel_packages.create'))->assertForbidden();
        $this->post(route('panel.travel_packages.groups.move', $this->group), ['to' => 'planned'])->assertForbidden();
        $this->get(route('panel.travel_packages.settings'))->assertForbidden();

        ['business' => $other] = $this->signInOwner('travel');
        $this->get(route('panel.travel_packages.show', $this->umrah))->assertNotFound();
        $this->get(route('panel.travel_packages.groups.show', $this->group))->assertNotFound();
        $this->get(route('panel.travel_packages.groups.people', $this->group))->assertNotFound();
        $this->get(route('panel.travel_packages.index'))->assertOk()->assertDontSee('ওমরাহ মার্চ');
        BusinessModule::query()->updateOrCreate(['business_id' => $other->getKey(), 'module' => 'M44'], ['enabled' => false]);
        $this->assertNotSame(200, $this->get(route('panel.travel_packages.index'))->getStatusCode());
        $this->assertSame(1, TravelPackage::query()->withoutGlobalScopes()->count());
    }

    /** Rows of a booking as T2 writes them, without its code. @param list<array{0: ?string, 1: mixed, 2?: bool}> $people */
    private function book(array $people, string $state = 'active'): void
    {
        $op = \App\Modules\Operations\Support\Operations::create($this->agency, \App\Models\Operation::TRAVEL_BOOKING, ['title' => 'x', 'planned_start_on' => '2027-03-10'], (string) $this->agencyOwner->getKey());
        $stamp = ['business_id' => $this->agency->getKey(), 'created_at' => now(), 'updated_at' => now()];
        DB::table('travel_bookings')->insert(['id' => $id = (string) Str::uuid7(), 'operation_id' => $op->getKey(), 'group_id' => $this->group->getKey(), 'party_id' => $this->rahim->getKey(), 'state' => $state] + $stamp);

        foreach ($people as $i => $p) {
            DB::table('travel_booking_lines')->insert(['id' => (string) Str::uuid7(), 'booking_id' => $id, 'traveller_id' => $p[1]?->getKey(), 'name' => $p[1] ? null : $p[0], 'price_name' => '৪ জনের রুম', 'takes_seat' => $p[2] ?? true, 'price_paisa' => 14500000, 'state' => 'in', 'sort' => $i] + $stamp);
        }
    }

    private function sheet(string $bytes): string
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'xl'), $bytes);
        $zip = new \ZipArchive;
        $zip->open($path);
        $out = '';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $out .= $zip->getFromIndex($i);
        }

        $zip->close();
        unlink($path);

        return $out;
    }
}
