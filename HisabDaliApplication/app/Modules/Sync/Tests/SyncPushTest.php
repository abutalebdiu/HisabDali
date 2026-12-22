<?php

namespace App\Modules\Sync\Tests;

use App\Models\BusinessModule;
use App\Modules\AccountSecurity\Models\UserDevice;
use App\Modules\AppVersions\Models\AppVersion;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Stock\Models\StockLocation;
use App\Modules\Sync\Support\SyncEntities;
use App\Modules\Sync\Support\SyncGate;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M25.05 / M31.04 POST /panel/api/sync/push: a party made from the phone
 * through the party form and kept with the phone's id, the same change
 * again (duplicate), a role without the key (FORBIDDEN), a module that is
 * off (MODULE_DISABLED, held, nothing written, FR-M31.04-05), an unknown
 * entity, depends_on, the SRS op shape, batch size, JSON only, a revoked
 * device, an old app build and the rate limit. Written by hand; not run in
 * the batch (no vendor/). Applying a change is Agent D's SyncInbox.
 */
class SyncPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        SyncEntities::flush();
        SyncGate::flush();
    }

    private function push(array $changes, array $extra = [], array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('panel.api_sync_push'), ['device_uuid' => 'test-device', 'changes' => $changes] + $extra, $headers);
    }

    private function partyChange(?string $id = null, string $name = 'রহিম মিয়া'): array
    {
        return [
            'entity' => 'party', 'op' => 'create', 'client_uuid' => $id ?? (string) Str::uuid7(),
            'data' => ['name' => $name, 'roles' => ['customer']], 'client_time' => now()->toIso8601String(),
        ];
    }

    public function test_a_party_made_on_the_phone_keeps_its_id_and_a_repeat_is_a_duplicate(): void
    {
        $this->signInOwner('retail');
        $id = (string) Str::uuid7();

        $this->push([$this->partyChange($id)])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'applied')
            ->assertJsonPath('results.0.op_id', $id)
            ->assertJsonStructure(['batch_id', 'results', 'server_time']);

        $this->assertSame('রহিম মিয়া', Party::query()->findOrFail($id)->name);

        $this->push([$this->partyChange($id)])->assertOk()->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame(1, Party::query()->whereKey($id)->count());
    }

    public function test_the_party_form_rules_apply_to_a_push(): void
    {
        $this->signInOwner('retail');
        $change = $this->partyChange();
        $change['data']['roles'] = [];

        $this->push([$change])->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.error_code', 'VALIDATION_FAILED');
        $this->assertSame(0, Party::query()->count());
    }

    public function test_a_role_without_the_create_key_is_forbidden(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->signInStaff($business, 'viewer');

        $this->push([$this->partyChange()])->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.error_code', 'FORBIDDEN');
        $this->assertSame(0, Party::query()->count());
    }

    public function test_an_op_of_a_module_that_is_off_is_held_and_writes_nothing(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        BusinessModule::updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M09'], ['enabled' => false]);
        $before = StockLocation::query()->count();

        $this->push([[
            'entity' => 'stock_location', 'op' => 'create', 'client_uuid' => (string) Str::uuid7(),
            'data' => ['name' => 'পেছনের গুদাম'],
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.error_code', 'MODULE_DISABLED')
            ->assertJsonPath('results.0.held', true);

        $this->assertSame($before, StockLocation::query()->count());
    }

    public function test_an_unknown_entity_and_what_depends_on_it_are_rejected(): void
    {
        $this->signInOwner('retail');
        $first = (string) Str::uuid7();
        $second = $this->partyChange();
        $second['depends_on'] = [$first];

        $this->push([
            ['entity' => 'spaceship', 'op' => 'create', 'client_uuid' => $first, 'data' => []],
            $second,
        ])->assertOk()
            ->assertJsonPath('results.0.error_code', 'UNKNOWN_ENTITY')
            ->assertJsonPath('results.1.error_code', 'DEPENDENCY_REJECTED');

        $this->assertSame(0, Party::query()->count());
    }

    public function test_the_srs_op_shape_is_accepted(): void
    {
        $this->signInOwner('retail');
        $id = (string) Str::uuid7();

        $this->postJson(route('panel.api_sync_push'), [
            'batch_id' => (string) Str::uuid7(), 'device_id' => 'test-device', 'app_build' => 132,
            'ops' => [[
                'op_id' => (string) Str::uuid7(), 'entity' => 'party', 'action' => 'create', 'id' => $id,
                'base_version' => null, 'device_time' => now()->toIso8601String(), 'depends_on' => [],
                'payload' => ['name' => 'করিম', 'roles' => ['customer']],
            ]],
        ])->assertOk()->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.0.action', 'create');

        $this->assertTrue(Party::query()->whereKey($id)->exists());
    }

    public function test_a_party_is_archived_by_a_status_change(): void
    {
        $this->signInOwner('retail');
        $id = (string) Str::uuid7();
        $version = $this->push([$this->partyChange($id)])->assertJsonPath('results.0.status', 'applied')->json('results.0.version');

        // The version the phone holds: without it every changed field reads as a conflict (ConflictRule, M25.04).
        $this->push([[
            'entity' => 'party', 'op' => 'update', 'client_uuid' => (string) Str::uuid7(), 'record_id' => $id,
            'base_version' => $version, 'data' => ['status' => 'archived'],
        ]])->assertOk()->assertJsonPath('results.0.action', 'archive')->assertJsonPath('results.0.status', 'applied');

        $this->assertSame(Party::ARCHIVED, Party::query()->findOrFail($id)->status);
    }

    public function test_a_batch_over_the_limit_is_refused_whole(): void
    {
        $this->signInOwner('retail');
        config(['hisabdali.sync.batch_max_ops' => 1]);

        $this->push([$this->partyChange(), $this->partyChange()])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->assertSame(0, Party::query()->count());
    }

    public function test_a_push_must_be_json(): void
    {
        $this->signInOwner('retail');

        $this->post(route('panel.api_sync_push'), ['changes' => []], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_a_signed_out_phone_cannot_push(): void
    {
        ['user' => $user] = $this->signInOwner('retail');
        $device = (string) Str::uuid();
        (new UserDevice)->forceFill([
            'user_id' => $user->getKey(), 'device_uuid' => $device, 'device_code' => 'A1B2', 'platform' => 'android',
            'signed_in_at' => now()->subDay(), 'revoked_at' => now(), 'revoke_reason' => 'user',
        ])->save();

        $this->push([$this->partyChange()], [], ['X-Device-Id' => $device])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'DEVICE_REVOKED');
    }

    public function test_an_app_build_below_the_push_minimum_must_update(): void
    {
        $this->signInOwner('retail');
        AppVersion::query()->forceCreate([
            'platform' => 'android', 'min_push_build' => 100, 'min_supported_build' => 110, 'latest_build' => 120,
            'message_bn' => 'অ্যাপ আপডেট করুন', 'message_en' => 'Please update the app',
        ]);

        $this->push([$this->partyChange()], [], ['X-App-Build' => '95', 'X-App-Platform' => 'android'])
            ->assertStatus(426)
            ->assertJsonPath('error.code', 'APP_VERSION_UNSUPPORTED');
        $this->assertSame(0, Party::query()->count());
    }

    public function test_too_many_pushes_a_minute_are_slowed_down(): void
    {
        $this->signInOwner('retail');
        config(['hisabdali.sync.push_rate_per_minute' => 1]);

        $this->push([])->assertOk();
        $this->push([])->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED')->assertHeader('Retry-After');
    }
}
