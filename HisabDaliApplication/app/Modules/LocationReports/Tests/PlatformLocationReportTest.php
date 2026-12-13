<?php

namespace App\Modules\LocationReports\Tests;

use App\Models\Division;
use App\Models\Union;
use App\Models\Upazila;
use App\Modules\LocationReports\Models\LocationStat;
use App\Modules\LocationReports\Support\LocationStatsJob;
use App\Modules\LocationReports\Support\PlatformLocationReport;
use App\Modules\LocationReports\Support\StatsPeriods;
use App\Modules\Locations\Database\Seeders\LocationSeeder;
use App\Modules\Operations\Models\JobRun;
use App\Modules\Reports\Support\ReportRegistry;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M23.04 RPT-15 location-wise platform report: the nightly rebuild, small
 * cell suppression (BR-M23.04-04), no names (MSG-M23.04-03), the admin key
 * and the export. Hand-written; not run in the build sandbox (no vendor/).
 */
class PlatformLocationReportTest extends TestCase
{
    use RefreshDatabase;

    private Upazila $savar;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([UnitSeeder::class, LocationSeeder::class]);
        $this->savar = Upazila::findByDistrictKey('dhaka', 'সাভার');
        ReportRegistry::flush();
    }

    private function period(): array
    {
        return StatsPeriods::make('crop_year', StatsPeriods::current('crop_year'));
    }

    private function stat(string $level, string $id, int $count, string $metric = 'businesses_total', string $dimension = ''): void
    {
        $p = $this->period();
        LocationStat::query()->insert([
            'period_kind' => $p['kind'], 'period_key' => $p['key'], 'location_id' => $id, 'location_type' => $level,
            'business_type_key' => 'farm', 'metric' => $metric, 'dimension' => $dimension,
            'value' => $count, 'business_count' => $count, 'computed_at' => now(),
        ]);
    }

    public function test_the_declaration_passes_the_registry_checks_but_the_new_keys(): void
    {
        $mine = array_filter(ReportRegistry::errors(), fn (string $e) => (str_contains($e, 'core.report.sales_by_area') || str_contains($e, 'core.report.platform_by_location'))
            && ! str_contains($e, 'permission_unknown'));

        $this->assertSame([], array_values($mine));
    }

    public function test_one_small_cell_hides_the_next_smallest_too(): void
    {
        // BR-M23.04-04: unions A 7, B 6, C 3, D 9 of one upazila (25 in all).
        $unions = Union::query()->where('upazila_id', $this->savar->id)->orderBy('geo_code')->orderBy('name_bn')->take(4)->get();
        foreach ([7, 6, 3, 9] as $i => $count) {
            $this->stat('union', $unions[$i]->id, $count);
        }
        $this->stat('upazila', $this->savar->id, 25);

        $f = PlatformLocationReport::filters(['parent' => 'upazila:'.$this->savar->id, 'metrics' => ['businesses_total']]);
        $data = PlatformLocationReport::build($f);
        $hidden = collect($data['rows'])->mapWithKeys(fn ($r) => [$r['id'] => $r['cells']['businesses_total']['hidden']]);

        $this->assertFalse($hidden[$unions[0]->id]);   // A 7 shown
        $this->assertTrue($hidden[$unions[1]->id]);    // B 6 hidden: next smallest (secondary)
        $this->assertTrue($hidden[$unions[2]->id]);    // C 3 hidden: under 5 (primary)
        $this->assertFalse($hidden[$unions[3]->id]);   // D 9 shown
        $this->assertFalse($data['total']['businesses_total']['hidden']);
        $this->assertSame('<৫', PlatformLocationReport::text($data['rows'][2]['cells']['businesses_total'], 'businesses_total', 5));
    }

    public function test_the_nightly_job_counts_a_business_in_its_upazila_and_above_only(): void
    {
        $this->signInOwner('farm');   // district dhaka, upazila সাভার

        $counts = LocationStatsJob::run();

        $this->assertGreaterThan(0, $counts['rows']);
        $p = $this->period();
        $row = LocationStat::query()->where('period_kind', 'crop_year')->where('period_key', $p['key'])
            ->where('location_id', $this->savar->id)->where('metric', 'businesses_total')->firstOrFail();
        $this->assertSame(1, $row->business_count);
        $this->assertEquals(1, (float) $row->value);
        $this->assertFalse(LocationStat::query()->where('location_type', 'union')->where('metric', 'businesses_total')->exists());
        $this->assertSame(JobRun::DONE, JobRun::query()->where('job', LocationStatsJob::NAME)->latest('started_at')->value('status'));
    }

    public function test_a_rebuild_replaces_the_period_and_never_doubles(): void
    {
        $this->signInOwner('farm');

        LocationStatsJob::run();
        $first = LocationStat::query()->count();
        LocationStatsJob::run();

        $this->assertSame($first, LocationStat::query()->count());
    }

    public function test_the_admin_page_shows_no_business_name_and_hides_small_cells(): void
    {
        $this->signInOwner('farm');   // "পরীক্ষার দোকান"
        LocationStatsJob::run();
        $this->signInAdmin(['operations']);

        $this->get(route('admin.location_report.index', ['parent' => 'upazila:'.$this->savar->id]))
            ->assertOk()
            ->assertDontSee('পরীক্ষার দোকান')
            ->assertSee('<৫')
            ->assertSee(__('location_reports.msg.no_names', ['min' => '৫']));
    }

    public function test_an_admin_without_the_key_is_refused(): void
    {
        $this->signInAdmin(['support']);

        $this->get(route('admin.location_report.index'))->assertForbidden();
    }

    public function test_the_csv_export_has_the_rows_and_writes_an_audit_event(): void
    {
        $this->stat('division', (string) Division::query()->value('id'), 12);
        $this->signInAdmin(['super']);

        $response = $this->get(route('admin.location_report.index', ['export' => 'csv']));

        $response->assertOk();
        $this->assertStringContainsString('csv', (string) $response->headers->get('content-type'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.location_report.exported']);
    }

    public function test_an_unknown_export_format_is_refused(): void
    {
        $this->signInAdmin(['super']);

        $this->get(route('admin.location_report.index', ['export' => 'pdf']))->assertStatus(422);
    }
}
