<?php

namespace App\Modules\Sync\Support;

/**
 * M25.02 / M25.03 / M25.04 settings of the sync queue, duplicate checks and
 * conflict rule, from config('hisabdali.sync.*'), with the defaults below
 * used until that block is added to config/hisabdali.php (batch 8 report,
 * CONFIG). The SRS keys (Part 3a §3.14 and Part 4b §3.31 "Settings used by
 * …", all [PROPOSED]) keep their names. Code reads them only through here.
 * Agent C's endpoint settings live in the same 'sync' block.
 */
final class SyncQueueSettings
{
    public const DEFAULTS = [
        // --- Sent to the phone (pull `config`, GET panel/api/sync/status) — QUEUE.md says what the phone does. ---
        // Wait before each retry after a network failure, in seconds; the last value repeats (BR-M25.02-01).
        'retry_seconds' => [30, 60, 120, 300, 900],
        'background_minutes' => 15,
        'after_save_seconds' => 10,
        'request_timeout_seconds' => 30,
        'upload_timeout_seconds' => 120,
        // An op with this many SERVER_ERROR results becomes "stuck"; retried every stuck_retry_hours (BR-M25.02-03).
        'stuck_after' => 5,
        'stuck_retry_hours' => 6,
        'not_sent_warning_hours' => 72,
        'pull_pages_per_run' => 10,
        'batch_max_ops' => 100,
        'batch_max_bytes' => 1048576,
        'op_max_bytes' => 262144,
        'upload_fail_days' => 7,
        'conflict_remind_hours' => 72,

        // --- Server only. ---
        // Look-alike window for one user's two entries (BR-M25.03-04).
        'duplicate_window_minutes' => 10,
        // false: every version difference is a conflict, as in MS2 (OI-101).
        'auto_merge' => true,
        // Keep op results this many days (FR-M25.03-02); web Idempotency-Key answers this many hours (FR-ID-04).
        'receipt_days' => 30,
        'web_key_hours' => 24,
        // A web form without a key is refused only when the route asks for it (IdempotentRequest:required).
        'web_key_wait_seconds' => 3,
        // Closed conflicts and seen failures are deleted after this many days.
        'closed_keep_days' => 180,
        // A record in one of these statuses can no longer be updated: INVALID_TRANSITION, kind "closed" (FR-M25.04-06).
        'final_statuses' => ['reversed', 'cancelled', 'closed', 'completed', 'abandoned'],
        // Rows on the "to be matched" page.
        'per_page' => 25,

        // Conflict class per entity when SyncEntities gives none (BR-M25.04-01).
        'conflict_classes' => [
            'voucher' => 'posted', 'stock_movement' => 'posted', 'ledger_entry' => 'posted',
            'party' => 'merge_fields', 'item' => 'merge_fields', 'unit_conversion' => 'merge_fields',
            'stock_location' => 'merge_fields', 'lot' => 'merge_fields', 'asset' => 'merge_fields',
            'operation' => 'merge_fields', 'activity' => 'merge_fields', 'schedule' => 'merge_fields',
            'document' => 'merge_fields', 'attachment' => 'merge_fields', 'crop_task_template' => 'merge_fields',
            'location_proposal' => 'merge_fields',
            'business' => 'no_merge', 'business_settings' => 'no_merge', 'module_settings' => 'no_merge',
        ],
        // Fields that only merge together (BR-M25.04-03). '*' applies to every entity.
        'merge_groups' => [
            '*' => ['location' => ['location_id', 'address_line', 'address', 'village', 'village_id', 'gps', 'lat', 'lng']],
            'asset' => ['area' => ['area_value', 'area_unit_id', 'area_dec', 'area_factor'], 'lease_terms' => ['lease_terms']],
            'activity' => [
                'wage' => ['party_id', 'qty', 'headcount', 'day_portion', 'pay_basis', 'rate', 'rate_paisa'],
                'charge' => ['charge'],
            ],
            'operation' => ['plan_dates' => ['planned_start_on', 'planned_end_on']],
            'item' => ['lots' => ['track_lots', 'track_expiry']],
        ],
        // Lists merged element by element (FR-M25.04-18): entity => [field => element key].
        'merge_sets' => [
            'party' => ['roles' => 'role_key'],
        ],
        // Fields compared by their digits only (mobile numbers; shown by the last 4 digits).
        'mobile_fields' => ['mobile', 'phone', 'mobile_number'],

        // Look-alike entries (BR-M25.03-04): voucher types without a party compare their payment accounts.
        'no_party_types' => ['account_transfer', 'owner_money', 'cash_count', 'inter_business'],
        // Rows compared at most (same business, type and date; FR edge case "10,000 vouchers on one date").
        'lookalike_scan_max' => 500,

        // Permission per entity and op when SyncEntities gives none: who may settle a conflict with "keep mine".
        'entity_permissions' => [
            'party' => ['create' => 'core.party.party.create', 'update' => 'core.party.party.update', 'delete' => 'core.party.party.delete'],
            'item' => ['create' => 'core.inventory.item.create', 'update' => 'core.inventory.item.update'],
            'asset' => ['create' => 'core.asset.asset.create', 'update' => 'core.asset.asset.update', 'delete' => 'core.asset.asset.delete'],
            'activity' => ['create' => 'agri.crop_cycle.activity.create', 'update' => 'agri.crop_cycle.activity.update'],
        ],
        // Clearing a look-alike flag needs the create key of the record's type (FR-M25.03-09).
        'clear_keys' => [
            'activity' => 'agri.crop_cycle.activity.create',
            'party' => 'core.party.party.create',
        ],

        // Notification type for the conflict reminder (NTF-16, MSG-M25.04-16); sent only when it is registered.
        'notify_type' => 'sync.conflict_waiting',
    ];

    public static function get(string $key): mixed
    {
        return config('hisabdali.sync.'.$key, data_get(self::DEFAULTS, $key));
    }

    /** Seconds to wait before retry number $attempt (1 = the first retry), BR-M25.02-01. */
    public static function retryDelay(int $attempt): int
    {
        $list = array_values(array_map('intval', (array) self::get('retry_seconds')));

        if ($list === []) {
            return 900;
        }

        return $list[min(max($attempt, 1), count($list)) - 1];
    }

    /** The block the phone needs to run its queue (for the pull `config` and the status endpoint, Agent C). @return array<string, mixed> */
    public static function phoneConfig(): array
    {
        $keys = ['retry_seconds', 'background_minutes', 'after_save_seconds', 'request_timeout_seconds', 'upload_timeout_seconds',
            'stuck_after', 'stuck_retry_hours', 'not_sent_warning_hours', 'pull_pages_per_run', 'batch_max_ops', 'batch_max_bytes',
            'op_max_bytes', 'upload_fail_days', 'conflict_remind_hours', 'duplicate_window_minutes'];

        $out = [];
        foreach ($keys as $key) {
            $out[$key] = self::get($key);
        }

        return $out;
    }
}
