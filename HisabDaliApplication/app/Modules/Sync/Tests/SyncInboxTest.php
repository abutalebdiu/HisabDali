<?php

namespace App\Modules\Sync\Tests;

use App\Models\AuditLog;
use App\Modules\Parties\Models\Party;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Models\SyncReceipt;
use App\Modules\Sync\Support\SyncInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * M25.02 / M25.03 / M25.04 one incoming change (THE SYNC CONTRACT), through
 * Agent C's party entry and PartyWriter. Written by hand (not run yet).
 * Covers FR-M25.03-01 (same change twice = duplicate, one party),
 * FR-M25.03-11 (only final answers kept), BR-M25.04-02 (clean merge,
 * conflict with both values), AC-M25.04 (conflict row and audit), the
 * permission check and the bad-UUID answer.
 */
class SyncInboxTest extends TestCase
{
    use RefreshDatabase;

    private function createParty($business, $user, string $uuid, array $data = []): array
    {
        return SyncInbox::apply($business, $user, [
            'entity' => 'party',
            'op' => 'create',
            'client_uuid' => $uuid,
            'data' => array_replace(['name' => 'জলিল মিয়া', 'mobile' => '01712345678', 'notes' => 'ক', 'roles' => ['customer']], $data),
            'device_uuid' => (string) Str::uuid7(),
            'client_time' => now()->toIso8601String(),
        ]);
    }

    public function test_the_same_change_sent_twice_makes_one_party(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $uuid = (string) Str::uuid7();

        $first = $this->createParty($business, $user, $uuid);
        $second = $this->createParty($business, $user, $uuid);

        $this->assertSame('applied', $first['status']);
        $this->assertSame('duplicate', $second['status']);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['server_id'], $second['server_id']);
        $this->assertSame(1, Party::withoutGlobalScopes()->where('business_id', $business->getKey())->where('name', 'জলিল মিয়া')->count());
        $this->assertSame(1, SyncReceipt::query()->where('client_uuid', $uuid)->count());
    }

    public function test_a_bad_uuid_is_refused_and_not_stored(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();

        $answer = SyncInbox::apply($business, $user, ['entity' => 'party', 'op' => 'create', 'client_uuid' => '12', 'data' => ['name' => 'ক']]);

        $this->assertSame('rejected', $answer['status']);
        $this->assertSame('VALIDATION_FAILED', $answer['error_code']);
        $this->assertSame(0, SyncReceipt::query()->count());
    }

    public function test_a_viewer_cannot_push_a_new_party(): void
    {
        ['business' => $business] = $this->signInOwner();
        $viewer = $this->signInStaff($business, 'viewer');

        $answer = $this->createParty($business, $viewer, (string) Str::uuid7());

        $this->assertSame('rejected', $answer['status']);
        $this->assertSame('FORBIDDEN', $answer['error_code']);
    }

    public function test_a_field_only_the_phone_changed_goes_through(): void
    {
        if (! Schema::hasColumn('parties', 'version')) {
            $this->markTestSkipped('parties.version comes from 2026_12_13_283300.');
        }

        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $id = $this->createParty($business, $user, (string) Str::uuid7())['server_id'];

        // Someone else changed the notes on the web meanwhile.
        Party::withoutGlobalScopes()->whereKey($id)->update(['notes' => 'খ', 'version' => 2]);

        $answer = SyncInbox::apply($business, $user, [
            'entity' => 'party', 'op' => 'update', 'client_uuid' => (string) Str::uuid7(), 'record_id' => $id,
            'base_version' => 1, 'base_values' => ['mobile' => '01712345678'], 'data' => ['mobile' => '01811111111'],
        ]);

        $this->assertSame('applied', $answer['status']);
        $party = Party::withoutGlobalScopes()->find($id);
        $this->assertStringEndsWith('1811111111', (string) $party->mobile);
        $this->assertSame('খ', $party->notes);
        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.conflict.merged')->exists());
    }

    public function test_one_field_changed_on_both_sides_is_a_conflict_to_match(): void
    {
        if (! Schema::hasColumn('parties', 'version')) {
            $this->markTestSkipped('parties.version comes from 2026_12_13_283300.');
        }

        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $id = $this->createParty($business, $user, (string) Str::uuid7())['server_id'];
        Party::withoutGlobalScopes()->whereKey($id)->update(['notes' => 'খ', 'version' => 2]);
        $uuid = (string) Str::uuid7();

        $answer = SyncInbox::apply($business, $user, [
            'entity' => 'party', 'op' => 'update', 'client_uuid' => $uuid, 'record_id' => $id,
            'base_version' => 1, 'base_values' => ['notes' => 'ক'], 'data' => ['notes' => 'গ'],
        ]);

        $this->assertSame('conflict', $answer['status']);
        $this->assertSame('VERSION_CONFLICT', $answer['error_code']);
        $this->assertSame('notes', $answer['conflict']['conflicts'][0]['field']);
        $this->assertSame('খ', Party::withoutGlobalScopes()->find($id)->notes);

        $row = SyncConflict::withoutGlobalScopes()->where('client_uuid', $uuid)->firstOrFail();
        $this->assertSame(SyncConflict::OPEN, $row->status);
        $this->assertSame('গ', $row->incoming['data']['notes']);
        $this->assertTrue(AuditLog::query()->where('event', 'core.sync.conflict.detected')->exists());

        // The same change again: the stored conflict answer, nothing new.
        $again = SyncInbox::apply($business, $user, [
            'entity' => 'party', 'op' => 'update', 'client_uuid' => $uuid, 'record_id' => $id,
            'base_version' => 1, 'base_values' => ['notes' => 'ক'], 'data' => ['notes' => 'গ'],
        ]);
        $this->assertSame('conflict', $again['status']);
        $this->assertTrue($again['replayed']);
        $this->assertSame(1, SyncConflict::withoutGlobalScopes()->where('client_uuid', $uuid)->count());
    }

    public function test_an_update_of_a_removed_record_asks_to_recreate(): void
    {
        ['user' => $user, 'business' => $business] = $this->signInOwner();
        $uuid = (string) Str::uuid7();

        $answer = SyncInbox::apply($business, $user, [
            'entity' => 'party', 'op' => 'update', 'client_uuid' => $uuid,
            'record_id' => (string) Str::uuid7(), 'data' => ['notes' => 'গ'],
        ]);

        $this->assertSame('rejected', $answer['status']);
        $this->assertSame('NOT_FOUND', $answer['error_code']);
        $this->assertSame('deleted', SyncConflict::withoutGlobalScopes()->where('client_uuid', $uuid)->value('kind'));
    }
}
