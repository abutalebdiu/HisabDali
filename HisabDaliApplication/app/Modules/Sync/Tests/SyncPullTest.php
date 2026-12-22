<?php

namespace App\Modules\Sync\Tests;

use App\Models\BusinessModule;
use App\Models\Role;
use App\Modules\ModuleRegistry\Database\Seeders\PlatformModuleSeeder;
use App\Modules\ModuleRegistry\Support\ModuleCatalog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sync\Support\SyncCursor;
use App\Modules\Sync\Support\SyncGate;
use App\Modules\Sync\Support\SyncEntities;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M25.05 / M31.04 GET /panel/api/sync/pull: first download, the cursor
 * moving on, the view key filter (AC-M25.05-02), purge after a role change
 * (AC-M25.05-03), hide and resync after a module switch (BR-M31.04-02),
 * an old cursor (AC-M25.05-05), a cursor that cannot be read, and a
 * business the person is not a member of. Written by hand; not run in the
 * batch (no vendor/).
 */
class SyncPullTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlatformModuleSeeder::class);
        ModuleCatalog::flush();
        SyncEntities::flush();
        SyncGate::flush();
        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Dhaka'));
    }

    private function pull(array $query = []): \Illuminate\Testing\TestResponse
    {
        SyncGate::flush();

        return $this->getJson(route('panel.api_sync_pull', $query));
    }

    private function party(string $name): Party
    {
        $party = new Party(['name' => $name]);
        $party->save();
        $party->roles()->create(['role_key' => 'customer']);

        return $party;
    }

    public function test_the_first_download_of_a_new_business_ends_with_no_more_pages(): void
    {
        $this->signInOwner('retail');

        $this->pull()
            ->assertOk()
            ->assertJsonStructure(['changes', 'deletes', 'server_time', 'next_since', 'next_cursor', 'has_more',
                'config' => ['enabled_modules', 'resync_entities', 'purge_entities', 'hidden_entities', 'history_from', 'settings', 'messages']])
            ->assertJsonPath('has_more', false)
            ->assertJsonPath('config.resync_entities', [])
            ->assertJsonPath('config.purge_entities', [])
            ->assertJsonPath('config.history_from', '2025-11-11');
    }

    public function test_a_new_party_comes_once_and_the_cursor_moves_past_it(): void
    {
        $this->signInOwner('retail');
        $cursor = $this->pull()->json('next_since');

        $party = $this->party('রহিম মিয়া');
        $this->travel(5)->seconds(); // past sync.pull_lag_seconds

        $first = $this->pull(['since' => $cursor])->assertOk();
        $this->assertContains((string) $party->getKey(), array_column($first->json('changes.party') ?? [], 'id'));

        $again = $this->pull(['since' => $first->json('next_since')])->assertOk();
        $this->assertNull($again->json('changes.party'));
    }

    public function test_the_flat_srs_feed_lists_upserts(): void
    {
        $this->signInOwner('retail');
        $party = $this->party('করিম');
        $this->travel(5)->seconds();

        $feed = $this->pull(['format' => 'srs'])->assertOk()->json('changes');
        $row = collect($feed)->first(fn ($c) => $c['entity'] === 'party' && $c['record']['id'] === (string) $party->getKey());

        $this->assertSame('upsert', $row['action']);
    }

    public function test_a_role_without_the_ledger_view_gets_no_ledger_entries(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->signInStaff($business, 'data_entry');
        $this->withoutLedgerView($business);

        $json = $this->pull()->assertOk()->json();

        $this->assertNotContains('ledger_entry', $json['config']['entities']);
        $this->assertArrayNotHasKey('ledger_entry', $json['changes']);
    }

    public function test_losing_a_view_key_purges_that_entity_on_the_phone(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->signInStaff($business, 'data_entry');
        $cursor = $this->pull()->assertOk()->json('next_since');
        $this->assertContains('ledger_entry', SyncCursor::decode($cursor)['s']);

        $this->withoutLedgerView($business);

        $this->pull(['since' => $cursor])
            ->assertOk()
            // Cash counts are read with the same key as the ledger, so they go too.
            ->assertJsonPath('config.purge_entities', ['ledger_entry', 'cash_count'])
            ->assertJsonPath('config.messages', fn ($m) => isset($m['core.sync.purged_no_access']));
    }

    public function test_a_module_switched_off_hides_its_entities_and_switched_on_downloads_them_again(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        BusinessModule::updateOrCreate(['business_id' => $business->getKey(), 'module' => 'M09'], ['enabled' => true]);
        $cursor = $this->pull()->assertOk()->json('next_since');
        $this->assertContains('stock_location', SyncCursor::decode($cursor)['s']);

        BusinessModule::where('business_id', $business->getKey())->where('module', 'M09')->update(['enabled' => false]);
        $off = $this->pull(['since' => $cursor])->assertOk();
        $this->assertContains('stock_location', $off->json('config.hidden_entities'));
        $this->assertNotContains('stock_location', $off->json('config.purge_entities'));
        $this->assertNull($off->json('changes.stock_location'));

        BusinessModule::where('business_id', $business->getKey())->where('module', 'M09')->update(['enabled' => true]);
        $on = $this->pull(['since' => $off->json('next_since')])->assertOk();
        $this->assertContains('stock_location', $on->json('config.resync_entities'));
        // Parties belong to core.party and were never hidden (BR-M31.04-02).
        $this->assertNotContains('party', $on->json('config.resync_entities'));
    }

    public function test_a_cursor_older_than_ninety_days_asks_for_a_full_download(): void
    {
        $this->signInOwner('retail');
        $cursor = $this->pull()->json('next_since');

        $this->travel(91)->days();

        $this->pull(['since' => $cursor])
            ->assertOk()
            ->assertJsonPath('config.resync_entities', ['*'])
            ->assertJsonPath('config.messages', fn ($m) => isset($m['core.sync.full_resync']));
    }

    public function test_a_cursor_that_cannot_be_read_is_refused(): void
    {
        $this->signInOwner('retail');

        $this->pull(['since' => 'not-a-cursor'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_a_business_of_someone_else_is_not_found(): void
    {
        ['business' => $other] = $this->signInOwner('retail');
        $this->signInOwner('retail');

        $this->pull(['business' => (string) $other->getKey()])
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_status_lists_what_the_member_may_pull_and_push(): void
    {
        ['business' => $business] = $this->signInOwner('retail');
        $this->signInStaff($business, 'viewer');

        $json = $this->getJson(route('panel.api_sync_status'))->assertOk()->json();

        $this->assertArrayHasKey('party', $json['entities']);
        $this->assertNotContains('create', $json['entities']['party']['push']);
        $this->assertTrue($json['business']['push_allowed']);
    }

    private function withoutLedgerView($business): void
    {
        $role = Role::withoutGlobalScope('business')->where('business_id', $business->getKey())->where('key', 'data_entry')->firstOrFail();
        $role->syncPermissions(array_values(array_diff($role->permissionKeys(), ['core.ledger.ledger.view'])));
        SyncGate::flush();
    }
}
