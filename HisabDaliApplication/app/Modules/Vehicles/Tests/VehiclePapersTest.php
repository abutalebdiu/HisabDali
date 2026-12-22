<?php

namespace App\Modules\Vehicles\Tests;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Modules\Documents\Models\DocumentReminder;
use App\Modules\Documents\Support\ExpiryReminders;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Modules\Vehicles\Support\VehicleSettings;
use App\Support\Access\CurrentBusiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** M37.04 Papers of vehicles: states, what a kind needs, links to the Documents pages, reminders. Added by hand (batch 21). */
class VehiclePapersTest extends TestCase
{
    use RefreshDatabase, VehicleTestSetup;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->clockAt('2026-12-22 12:00');
    }

    private function paper(Asset $vehicle, string $kind, ?string $ends, array $more = []): Document
    {
        $paper = new Document(['kind' => $kind, 'expires_on' => $ends]);
        $paper->forceFill(['business_id' => $vehicle->business_id, 'documentable_type' => 'asset', 'documentable_id' => $vehicle->id, 'file_path' => 'x/y.pdf', 'mime' => 'application/pdf'] + $more)->save();

        return $paper;
    }

    /** @return array<string, string> */
    private function states(Business $business, Asset $vehicle): array
    {
        return array_map(fn (array $p) => $p['state'], VehiclePapers::states($business, [$vehicle])[(string) $vehicle->id]);
    }

    public function test_states_follow_the_kind_and_the_last_day(): void
    {
        [, $business] = $this->owner();
        $cng = $this->vehicle($business);
        $this->assertSame(['vehicle_registration' => 'missing', 'fitness' => 'missing', 'tax_token' => 'missing', 'route_permit' => 'missing', 'insurance' => 'none'], $this->states($business, $cng));
        $this->paper($cng, 'vehicle_registration', null);
        $this->paper($cng, 'fitness', '2026-12-21');
        $this->paper($cng, 'tax_token', '2026-12-22');
        $this->paper($cng, 'route_permit', null);
        $this->paper($cng, 'insurance', '2028-01-01');
        $this->assertSame(['vehicle_registration' => 'ok', 'fitness' => 'over', 'tax_token' => 'soon', 'route_permit' => 'no_date', 'insurance' => 'ok'], $this->states($business, $cng));
        // A newer paper wins over an old one that nobody renewed; an archived or renewed one does not count.
        $this->paper($cng, 'fitness', '2027-12-20');
        $this->paper($cng, 'tax_token', '2028-12-20', ['status' => 'archived']);
        $this->assertSame(['ok', 'soon'], [$this->states($business, $cng)['fitness'], $this->states($business, $cng)['tax_token']]);

        $this->assertSame(['none'], array_values(array_unique($this->states($business, $this->vehicle($business, null, 'easybike', ['name' => 'লাল ইজিবাইক'])))));
        $this->assertSame(['missing', 'none', 'missing', 'none', 'none'], array_values($this->states($business, $this->vehicle($business, 'ঢাকা মেট্রো-হ ১১-০০০১', 'motorcycle'))));
        $this->assertSame(['missing', 'missing', 'missing', 'none', 'none'], array_values($this->states($business, $this->vehicle($business, 'ঢাকা মেট্রো-গ ১১-০০০২', 'car'))));
    }

    public function test_the_page_its_sums_links_and_print(): void
    {
        [, $business] = $this->owner();
        $cng = $this->vehicle($business);
        $fitness = $this->paper($cng, 'fitness', '2026-12-01');
        $good = $this->vehicle($business, 'ঢাকা মেট্রো-হ ১১-০০০১', 'motorcycle', ['name' => 'ভালো বাইক']);
        $this->paper($good, 'vehicle_registration', null);
        $this->paper($good, 'tax_token', '2028-01-01');

        $add = e(route('panel.documents.create', ['owner' => 'asset:'.$cng->id, 'kind' => 'tax_token', 'back' => '/panel/vehicle_papers']));
        $page = $this->get(route('panel.vehicle_papers.index'))->assertOk()->assertSee($add, false)->assertSee(route('panel.documents.renew', $fitness))->assertSee('০১-১২-২০২৬');
        // Trouble first.
        $page->assertSeeInOrder([route('panel.vehicles.show', $cng), route('panel.vehicles.show', $good)]);
        $this->assertSame(['over' => 1, 'missing' => 3, 'no_date' => 0, 'soon' => 0, 'ok' => 2, 'none' => 4], $page->viewData('counts'));
        $this->get(route('panel.vehicle_papers.index', ['state' => 'over']))->assertOk()->assertSee(route('panel.vehicles.show', $cng))->assertDontSee(route('panel.vehicles.show', $good));
        $this->get(route('panel.vehicle_papers.print'))->assertOk()->assertSee(__('vehicles.papers.states.over'))->assertSee('window.print()', false);
        // The links open prefilled, and what is added is seen here at once.
        $this->get(route('panel.documents.create', ['owner' => 'asset:'.$cng->id, 'kind' => 'tax_token', 'back' => '/panel/vehicle_papers']))->assertOk()->assertSee('value="tax_token" selected', false);
        $this->get(route('panel.documents.renew', $fitness))->assertOk();
        $this->post(route('panel.documents.store'), ['owner' => 'asset:'.$cng->id, 'kind' => 'tax_token', 'expires_on' => '2027-06-30', 'files' => [$this->picture()], 'back' => '/panel/vehicle_papers'])->assertSessionHasNoErrors()->assertRedirect('/panel/vehicle_papers');
        $this->assertSame('ok', $this->states($business, $cng)['tax_token']);
        $this->get(route('panel.vehicles.show', $cng))->assertOk()->assertSee(__('vehicles.papers.states.over'));

        // Somebody without the right to add papers sees how it stands, no links.
        $this->signInStaff($business, 'viewer');
        $this->get(route('panel.vehicle_papers.index'))->assertOk()->assertDontSee(route('panel.documents.renew', $fitness));
    }

    public function test_the_owner_says_which_papers_a_kind_needs(): void
    {
        [$user, $business] = $this->owner();
        $cng = $this->vehicle($business);
        $business->forceFill(['settings' => ['hr' => ['self_check' => 1]] + (array) $business->settings])->save();
        $this->get(route('panel.vehicle_papers.settings'))->assertOk()->assertSee(__('vehicles.settings.law'));
        $hours = ['day_from' => '০৭:০০', 'day_to' => '১৯:০০', 'night_from' => '19:00', 'night_to' => '07:00'];
        $this->put(route('panel.vehicle_papers.settings.save'), ['papers' => ['cng' => ['gold']]] + $hours)->assertSessionHasErrors('papers.cng.0');
        $this->put(route('panel.vehicle_papers.settings.save'), ['papers' => ['cng' => ['fitness']], 'day_to' => '06:00'] + $hours)->assertSessionHasErrors('day_to');
        $this->put(route('panel.vehicle_papers.settings.save'), ['papers' => ['cng' => ['insurance', 'fitness', 'driving_license']], 'refuse_over' => '1'] + $hours)->assertSessionHasNoErrors()->assertRedirect(route('panel.vehicle_papers.settings'));
        $saved = VehicleSettings::of($business->fresh());
        $this->assertSame([['fitness', 'insurance', 'driving_license'], [], 1, '07:00'], [$saved['papers']['cng'], $saved['papers']['truck'], $saved['refuse_over'], $saved['day_from']]);
        CurrentBusiness::clear();
        $this->asMember($user, $business->fresh());
        $this->assertSame(['none', 'missing', 'none', 'none', 'missing'], array_values($this->states($business->fresh(), $cng)));
        $this->assertSame(1, \App\Models\AuditLog::query()->where('event', 'transport.vehicle.settings.updated')->count());
        // The other settings of the business are untouched.
        $this->assertSame(['self_check' => 1], $business->fresh()->settings['hr']);
    }

    public function test_reminders_of_the_documents_module_reach_vehicles(): void
    {
        [$user, $business] = $this->owner();
        $cng = $this->vehicle($business);
        $this->paper($cng, 'fitness', '2026-12-29');
        $sold = $this->vehicle($business, 'ঢাকা থ ১১-৭৭৭৭');
        $this->paper($sold, 'fitness', '2026-12-29');
        \App\Modules\Assets\Support\AssetRegister::changeStatus($sold, Asset::SOLD, 'বিক্রি');
        CurrentBusiness::clear();
        $this->assertSame(1, ExpiryReminders::run('2026-12-22')['papers']);
        $row = DocumentReminder::query()->withoutGlobalScope('business')->sole();
        $this->assertSame([7, 1], [$row->step, $row->told]);
        $this->assertStringContainsString('ঢাকা থ', json_encode(DB::table('notifications')->get(), JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, ExpiryReminders::run('2026-12-22')['papers']);
    }

    public function test_many_vehicles_do_not_make_many_queries(): void
    {
        [, $business] = $this->owner();
        $count = function (string $route) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route($route))->assertOk();

            return count(DB::getQueryLog());
        };
        $make = function (int $from, int $to) use ($business) {
            foreach (range($from, $to) as $i) {
                $vehicle = $this->vehicle($business, 'ঢাকা থ ১১-'.(1000 + $i));
                $this->paper($vehicle, 'fitness', '2026-12-01');
                $this->duty($vehicle, $this->licensed($business, 'চালক '.$i));
            }
        };
        $make(1, 2);
        $routes = ['panel.vehicles.index', 'panel.vehicle_papers.index', 'panel.drivers.index', 'panel.vehicle_duties.index', 'panel.vehicle_duties.list'];
        $few = array_map($count, $routes);
        $make(3, 9);
        $many = array_map($count, $routes);
        foreach ($routes as $i => $route) {
            $this->assertLessThanOrEqual($few[$i] + 1, $many[$i], $route);
        }
    }
}
