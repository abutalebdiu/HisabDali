<?php

namespace App\Modules\SystemHealth\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.03 "পাইলট" tab (workflow "Pilot health", BR-M26.03-07): phones
 * active in the last 24 hours and app builds in use, from user_devices
 * (M01.05). Device rows show the user id and device code only
 * (FR-M26.03-15). Added by hand.
 *
 * NOT YET: phones with old unsent entries need user_devices.pending_ops and
 * oldest_pending_at (filled from the X-Outbox header of the sync pull,
 * FR-M26.03-16). Those columns belong to the sync work (M25) and are not on
 * the table yet; while they are missing the list shows "no data". Rejected
 * ops per entity (sync_op_results) and crash-free sessions per build (error
 * tracking) wait for those parts too.
 */
final class PilotHealth
{
    /**
     * @return array{ready: bool, active_24h: ?int, builds: array<string, int>, stale: ?list<array{user_id: string, device_code: string, pending_ops: int, oldest_pending_at: string}>}
     */
    public static function summary(): array
    {
        try {
            if (! Schema::hasTable('user_devices')) {
                return ['ready' => false, 'active_24h' => null, 'builds' => [], 'stale' => null];
            }

            $active = DB::table('user_devices')->whereNull('revoked_at')->where('last_seen_at', '>=', now()->subDay())->count();

            $builds = DB::table('user_devices')->whereNull('revoked_at')->where('platform', 'android')
                ->whereNotNull('app_build')->where('last_seen_at', '>=', now()->subDays(7))
                ->groupBy('app_build')->selectRaw('app_build, count(*) as n')->orderByDesc('app_build')
                ->pluck('n', 'app_build')->map(fn ($n) => (int) $n)->all();

            $stale = null;
            if (Schema::hasColumn('user_devices', 'pending_ops') && Schema::hasColumn('user_devices', 'oldest_pending_at')) {
                $stale = DB::table('user_devices')->whereNull('revoked_at')->where('pending_ops', '>', 0)
                    ->where('oldest_pending_at', '<', now()->subDays((int) MonitorSettings::get('stale_device_days')))
                    ->orderBy('oldest_pending_at')->limit(100)
                    ->get(['user_id', 'device_code', 'pending_ops', 'oldest_pending_at'])
                    ->map(fn ($r) => ['user_id' => (string) $r->user_id, 'device_code' => (string) $r->device_code, 'pending_ops' => (int) $r->pending_ops, 'oldest_pending_at' => (string) $r->oldest_pending_at])
                    ->all();
            }

            return ['ready' => true, 'active_24h' => $active, 'builds' => $builds, 'stale' => $stale];
        } catch (\Throwable) {
            return ['ready' => false, 'active_24h' => null, 'builds' => [], 'stale' => null];
        }
    }
}
