<?php

namespace App\Modules\Sync\Tests;

use App\Models\AuditLog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Models\SyncFailure;
use App\Modules\Sync\Support\LookAlike;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * "মেলাতে হবে" (/panel/sync-conflicts): FR-M25.04-04/-07 (compare and the
 * answers), FR-M25.02 stuck changes with their support code, FR-M25.03-08/-09
 * look-alikes and "দুটোই ঠিক আছে". Written by hand (not run yet: needs the
 * panel route file loaded and the PanelMenu item from the batch report).
 */
class SyncConflictPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    private function conflict($business, $user, array $values = []): SyncConflict
    {
        $row = new SyncConflict;
        $row->forceFill(array_replace([
            'business_id' => $business->getKey(),
            'client_uuid' => (string) Str::uuid7(),
            'user_id' => $user->getKey(),
            'entity' => 'party',
            'op' => 'update',
            'record_id' => (string) Str::uuid7(),
            'kind' => 'fields',
            'status' => SyncConflict::OPEN,
            'reason' => 'conflict',
            'incoming' => ['data' => ['notes' => 'গ'], 'base_values' => ['notes' => 'ক'], 'base_version' => 1],
            'conflicts' => [['field' => 'notes', 'base' => 'ক', 'mine' => 'গ', 'theirs' => 'খ',
                'changed_by' => ['id' => $user->getKey(), 'name' => 'রহিম'], 'changed_at' => now()->toIso8601String()]],
            'clean_fields' => [],
        ], $values))->save();

        return $row;
    }

    public function test_the_list_and_the_compare_page_show_both_values(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $row = $this->conflict($business, $user);

        $this->get(route('panel.sync_conflicts.index'))->assertOk()->assertSee(__('sync_conflicts.title'));
        $this->get(route('panel.sync_conflicts.show', $row))->assertOk()
            ->assertSee('গ')->assertSee('খ')->assertSee('রহিম')
            ->assertSee(__('sync_conflicts.actions.keep_mine'));
    }

    public function test_keep_theirs_closes_the_row_with_an_audit_entry(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $row = $this->conflict($business, $user);

        $this->post(route('panel.sync_conflicts.resolve', $row), ['action' => 'keep_theirs'])->assertRedirect();

        $this->assertSame(SyncConflict::RESOLVED, $row->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.conflict.resolved')->exists());
    }

    public function test_only_the_maker_or_the_owner_settles_a_change(): void
    {
        ['user' => $owner, 'business' => $business] = $this->signInOwner();
        $row = $this->conflict($business, $owner);
        $this->signInStaff($business, 'manager');

        $this->post(route('panel.sync_conflicts.resolve', $row), ['action' => 'discard'])->assertForbidden();
        $this->assertSame(SyncConflict::OPEN, $row->fresh()->status);
    }

    public function test_a_stuck_change_shows_its_support_code_and_can_be_marked_seen(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $failure = new SyncFailure;
        $failure->forceFill([
            'business_id' => $business->getKey(), 'client_uuid' => (string) Str::uuid7(), 'user_id' => $user->getKey(),
            'entity' => 'voucher', 'op' => 'create', 'trace_id' => 'AB12CD34EF', 'attempts' => 5, 'stuck' => true,
            'status' => SyncFailure::OPEN, 'first_failed_at' => now()->subDay(), 'last_failed_at' => now(),
        ])->save();

        $this->get(route('panel.sync_conflicts.index', ['tab' => 'failed']))->assertOk()->assertSee($failure->supportCode());
        $this->post(route('panel.sync_conflicts.seen', $failure))->assertRedirect();

        $this->assertSame(SyncFailure::SEEN, $failure->fresh()->status);
    }

    public function test_both_ok_clears_a_look_alike_flag(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();

        $make = function (string $name) use ($business, $user) {
            $party = new Party(['name' => $name, 'mobile' => '+8801712345678']);
            $party->forceFill(['business_id' => $business->getKey()])->save();

            return $party;
        };
        $make('জলিল মিয়া');
        $second = $make('জলিল');

        $this->assertNotNull(LookAlike::check($second, (string) $user->getKey()));
        $this->assertContains(LookAlike::FLAG, LookAlike::flags($second->fresh()));

        $this->get(route('panel.sync_conflicts.index', ['tab' => 'lookalikes']))->assertOk()->assertSee('জলিল');
        $this->post(route('panel.sync_conflicts.clear_lookalike', ['kind' => 'party', 'id' => $second->getKey()]))->assertRedirect();

        $this->assertNotContains(LookAlike::FLAG, LookAlike::flags($second->fresh()));
        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.duplicate.cleared')->exists());
    }
}
