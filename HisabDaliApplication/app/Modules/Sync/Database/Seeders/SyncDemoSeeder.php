<?php

namespace App\Modules\Sync\Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\Sync\Models\SyncConflict;
use App\Modules\Sync\Models\SyncFailure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * M25.02 / M25.04 sample rows for the "মেলাতে হবে" page (local only): a
 * customer's village changed on a phone and on the web at the same time
 * (one field to match, mobile went through), and one change stuck after
 * five server errors with its support code. Uses the first business that
 * has a party; makes nothing when there is none. Running it again changes
 * nothing that is already there. Added by hand.
 */
class SyncDemoSeeder extends Seeder
{
    private const CONFLICT_UUID = '0193c0de-5a11-7000-8000-00000000d001';

    private const FAILURE_UUID = '0193c0de-5a11-7000-8000-00000000d002';

    public function run(): void
    {
        foreach (['sync_conflicts', 'sync_failures', 'parties'] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        $party = Party::withoutGlobalScopes()->orderBy('created_at')->first();
        $business = $party ? Business::query()->find($party->business_id) : null;
        $owner = $business ? User::query()->find($business->owner_id) : null;

        if (! $party || ! $business || ! $owner) {
            return;
        }

        $base = $party->village ?: 'পুরাতন বাজার';

        if (! SyncConflict::withoutGlobalScopes()->where('business_id', $business->getKey())->where('client_uuid', self::CONFLICT_UUID)->exists()) {
            (new SyncConflict)->forceFill([
                'business_id' => $business->getKey(),
                'client_uuid' => self::CONFLICT_UUID,
                'user_id' => $owner->getKey(),
                'device_uuid' => (string) Str::uuid7(),
                'entity' => 'party',
                'op' => 'update',
                'record_id' => (string) $party->getKey(),
                'kind' => 'fields',
                'status' => SyncConflict::OPEN,
                'reason' => 'conflict',
                'base_version' => 3,
                'server_version' => 4,
                'server_record' => ['id' => (string) $party->getKey(), 'name' => $party->name, 'village' => 'নদীপাড়া', 'version' => 4],
                'incoming' => [
                    'data' => ['village' => 'চরপাড়া', 'notes' => 'হাটবারে টাকা দেবেন'],
                    'base_values' => ['village' => $base, 'notes' => null],
                    'base_version' => 3,
                    'client_time' => now()->subHours(5)->toIso8601String(),
                ],
                'conflicts' => [[
                    'field' => 'village',
                    'base' => $base,
                    'mine' => 'চরপাড়া',
                    'theirs' => 'নদীপাড়া',
                    'changed_by' => ['id' => $owner->getKey(), 'name' => $owner->name],
                    'changed_at' => now()->subHours(3)->toIso8601String(),
                ]],
                'clean_fields' => ['notes'],
                'created_at' => now()->subHours(2),
                'updated_at' => now()->subHours(2),
            ])->save();
        }

        if (! SyncFailure::withoutGlobalScopes()->where('business_id', $business->getKey())->where('client_uuid', self::FAILURE_UUID)->exists()) {
            (new SyncFailure)->forceFill([
                'business_id' => $business->getKey(),
                'client_uuid' => self::FAILURE_UUID,
                'user_id' => $owner->getKey(),
                'device_uuid' => null,
                'entity' => 'voucher',
                'op' => 'create',
                'error_code' => 'SERVER_ERROR',
                'error_class' => 'RuntimeException',
                'trace_id' => 'DEMO7K2Q9X',
                'attempts' => 5,
                'stuck' => true,
                'status' => SyncFailure::OPEN,
                'first_failed_at' => now()->subDay(),
                'last_failed_at' => now()->subHours(6),
            ])->save();
        }
    }
}
