<?php

namespace App\Modules\AppVersions\Support;

use App\Modules\AppVersions\Models\AppRelease;
use App\Modules\AppVersions\Models\AppVersion;

/**
 * M25.07 The app's version check (SRS R1 Part 2b M25.07, BR-M25.07-01).
 * The app calls GET /app/version (and the panel's twin, panel.app_version_check)
 * before it syncs; the answer says what it may do:
 *
 *     VersionCheck::answer('android', 120)
 *     → ['state' => 'update_required', 'action' => 'update_required', 'push_allowed' => true,
 *        'min_supported_build' => 125, 'min_push_build' => 118, 'latest_build' => 130,
 *        'latest_version' => '1.3.0', 'db_schema_version' => 8, 'message' => '…', ...]
 *
 * "state" uses the SRS words (current, update_available, update_required);
 * "action" the plain words the brief asked for (ok, update_suggested,
 * update_required). A platform with no thresholds row answers "current"
 * for every build (SRS M25.07 edge case "Empty data").
 */
class VersionCheck
{
    public const CURRENT = 'current';

    public const AVAILABLE = 'update_available';

    public const REQUIRED = 'update_required';

    /** state → action word for the app. */
    public const ACTIONS = [
        self::CURRENT => 'ok',
        self::AVAILABLE => 'update_suggested',
        self::REQUIRED => 'update_required',
    ];

    /** Answer for the phone's local database schema (FR-M25.07-08). */
    public const SCHEMA_OK = 'ok';

    public const SCHEMA_TOO_NEW = 'too_new';

    public const SCHEMA_UPGRADE = 'upgrade_with_update';

    /** current, update_available or update_required for one build. */
    public static function state(?AppVersion $thresholds, int $build): string
    {
        if ($thresholds === null) {
            return self::CURRENT;
        }

        return match (true) {
            $build < $thresholds->min_supported_build => self::REQUIRED,
            $build < $thresholds->latest_build => self::AVAILABLE,
            default => self::CURRENT,
        };
    }

    /** May this build send its unsent entries (POST /sync/push, FR-M25.07-01)? */
    public static function pushAllowed(?AppVersion $thresholds, int $build): bool
    {
        return $thresholds === null || $build >= $thresholds->min_push_build;
    }

    /**
     * The full answer for the app.
     *
     * @param  int|null  $schema  the phone's local database schema version, when the app sends it
     * @return array<string, mixed>
     */
    public static function answer(string $platform, int $build, ?int $schema = null): array
    {
        $thresholds = AppVersion::query()->where('platform', $platform)->first();
        $latest = AppRelease::latestLive($platform);
        $state = self::state($thresholds, $build);

        $answer = [
            'platform' => $platform,
            'build' => $build,
            'state' => $state,
            'action' => self::ACTIONS[$state],
            'push_allowed' => self::pushAllowed($thresholds, $build),
            'min_push_build' => $thresholds?->min_push_build,
            'min_supported_build' => $thresholds?->min_supported_build,
            'latest_build' => $thresholds?->latest_build,
            'latest_version' => $latest?->version_name,
            'released_on' => $latest?->released_on?->format('Y-m-d'),
            // The local database schema the latest live build uses (M25.01, FR-M25.07-05).
            'db_schema_version' => $latest?->local_schema_version,
            'message_key' => match ($state) {
                self::REQUIRED => 'core.sync.update_required',
                self::AVAILABLE => 'core.sync.update_available',
                default => null,
            },
            'message' => match ($state) {
                self::REQUIRED => $thresholds?->message(),
                self::AVAILABLE => __('app_versions.update_available'),
                default => null,
            },
            'release_notes' => $state === self::CURRENT ? null : $latest?->notes(),
            'store_url' => $thresholds?->store_url,
        ];

        if ($schema !== null) {
            $answer['db_schema_state'] = self::schemaState($schema, $latest?->local_schema_version);
        }

        return $answer;
    }

    /** ok, upgrade_with_update (the next build moves the data) or too_new (MSG-M25.07-07). */
    public static function schemaState(int $schema, ?int $latestSchema): string
    {
        return match (true) {
            $latestSchema === null || $schema === $latestSchema => self::SCHEMA_OK,
            $schema > $latestSchema => self::SCHEMA_TOO_NEW,
            default => self::SCHEMA_UPGRADE,
        };
    }

    /**
     * After a release is saved: a live release raises "latest" to its build,
     * and a live force-update release raises "minimum supported" to its build
     * too (the minimum to send entries is never raised here, so phones on
     * older builds can still send before they update). Nothing is lowered.
     * Creates the platform's row when it has none.
     *
     * @return array{0: AppVersion, 1: array<string, array{0: mixed, 1: mixed}>} the row and what changed
     */
    public static function afterRelease(AppRelease $release): array
    {
        $row = AppVersion::query()->where('platform', $release->platform)->lockForUpdate()->first()
            ?? AppVersion::forPlatform($release->platform);

        if (! $release->isLive()) {
            return [$row, []];
        }

        $before = $row->exists ? $row->only(AppVersion::TRACKED) : [];

        $row->latest_build = max((int) $row->latest_build, $release->build);

        if ($release->force_update) {
            $row->min_supported_build = max((int) $row->min_supported_build, $release->build);
        }

        if (! $row->exists || $row->isDirty()) {
            $row->save();

            return [$row, \App\Support\Audit\Audit::compare($before, $row->only(AppVersion::TRACKED))];
        }

        return [$row, []];
    }
}
