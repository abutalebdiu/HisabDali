<?php

namespace App\Modules\Sync\Tests;

use App\Models\Business;
use App\Models\BusinessModule;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Sync\Jobs\BusinessJob;
use App\Modules\Sync\Middleware\RequireModule;
use App\Modules\Sync\Support\JobGuard;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * M31.04 server enforcement: the `module:<key>` middleware (AC-M31.04-01),
 * the decision table order of SyncGate::check (BR-M31.04-01), and the
 * background job start check (FR-M31.04-04, AC-M31.04-03). Written by
 * hand; not run in the batch (no vendor/).
 */
class ModuleGuardTest extends TestCase
{
    use RefreshDatabase;

    public static int $ran = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        SyncGate::flush();
        self::$ran = 0;

        Route::middleware(['web', 'auth', 'business', RequireModule::class.':core.inventory'])
            ->post('/panel/_test/inventory', fn () => response()->json(['ok' => true]))->name('panel._test_inventory');
    }

    private function inventory(Business $business, bool $on): void
    {
        BusinessModule::updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M09'], ['enabled' => $on]);
        SyncGate::flush();
    }

    public function test_a_route_of_a_module_that_is_off_answers_module_disabled_and_runs_nothing(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->inventory($business, false);

        $this->postJson('/panel/_test/inventory')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'MODULE_DISABLED')
            ->assertJsonPath('error.module', 'core.inventory')
            ->assertJsonPath('error.message_key', 'core.registry.module.disabled');

        $this->inventory($business, true);
        $this->postJson('/panel/_test/inventory')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_a_page_request_goes_back_to_the_dashboard_with_the_message(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->inventory($business, false);

        $this->post('/panel/_test/inventory')->assertRedirect(route('panel.home'))->assertSessionHas('error', __('sync.module.disabled'));
    }

    public function test_the_check_follows_the_decision_table(): void
    {
        ['business' => $business, 'user' => $owner] = $this->signInOwner('retail');
        ['user' => $stranger] = $this->signInOwner('retail');
        $viewer = $this->signInStaff($business, 'viewer');

        $this->assertSame(SyncErrors::UNAUTHENTICATED, SyncGate::check($business, null, 'core.party', null));
        $this->assertSame(SyncErrors::NOT_FOUND, SyncGate::check($business, $stranger, 'core.party', null));

        $this->inventory($business, false);
        $this->assertSame(SyncErrors::MODULE_DISABLED, SyncGate::check($business, $owner, 'core.inventory', 'core.inventory.stock.view'));

        $this->inventory($business, true);
        $this->assertSame(SyncErrors::FORBIDDEN, SyncGate::check($business, $viewer, 'core.party', 'core.party.party.create', write: true));
        $this->assertNull(SyncGate::check($business, $owner, 'core.party', 'core.party.party.create', write: true));

        $business->forceFill(['status' => 'suspended'])->save();
        $this->assertSame(SyncErrors::BUSINESS_SUSPENDED, SyncGate::check($business, $owner, 'core.party', 'core.party.party.create', write: true));
        $this->assertNull(SyncGate::check($business, $owner, 'core.party', 'core.party.party.view'));
    }

    public function test_a_job_skips_a_business_whose_module_went_off(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->inventory($business, false);

        $this->assertSame('module_off', JobGuard::skipReason($business, 'core.inventory'));
        $this->assertNull(JobGuard::skipReason($business, 'core.party'));
        $this->assertSame('business_missing', JobGuard::skipReason('00000000-0000-7000-8000-000000000000', 'core.party'));

        $job = new class((string) $business->getKey()) extends BusinessJob
        {
            public function __construct(public string $id) {}

            public function moduleKey(): string
            {
                return 'core.inventory';
            }

            public function businessId(): string
            {
                return $this->id;
            }

            protected function run(Business $business): void
            {
                ModuleGuardTest::$ran++;
            }
        };

        $job->handle();
        $this->assertSame(0, self::$ran);
        $this->assertTrue(DB::table('job_runs')->where('status', JobGuard::SKIPPED)->exists());

        $this->inventory($business, true);
        $job->handle();
        $this->assertSame(1, self::$ran);
    }

    public function test_a_job_skips_a_suspended_business(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $business->forceFill(['status' => 'suspended'])->save();

        $this->assertSame('business_suspended', JobGuard::skipReason($business->refresh(), 'core.party'));
    }
}
