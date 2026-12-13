<?php

namespace App\Modules\AppVersions\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Added by hand: M25.07 thresholds of one platform (SRS table app_versions,
 * PG-D17). Three build numbers decide what the app may do (BR-M25.07-01):
 *
 *   build ≥ latest_build                      current
 *   min_supported_build ≤ build < latest      update available (banner)
 *   build < min_supported_build               update required (426), and
 *                                             entries may still be sent while
 *                                             build ≥ min_push_build
 *
 * The order min_push_build ≤ min_supported_build ≤ latest_build is checked
 * by the form (MSG-M25.07-10) and by a CHECK in the database.
 */
class AppVersion extends Model
{
    use HasUuids;

    protected $table = 'app_versions';

    protected $fillable = ['min_push_build', 'min_supported_build', 'latest_build', 'message_bn', 'message_en', 'store_url'];

    /** Fields kept in the audit entry. */
    public const TRACKED = ['min_push_build', 'min_supported_build', 'latest_build', 'message_bn', 'message_en', 'store_url'];

    protected function casts(): array
    {
        return [
            'min_push_build' => 'integer',
            'min_supported_build' => 'integer',
            'latest_build' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'platform';
    }

    /** The platform's row, or a new unsaved one with the standard message and the given build as every threshold. */
    public static function forPlatform(string $platform, int $build = 1): self
    {
        $row = self::query()->where('platform', $platform)->first();

        if ($row) {
            return $row;
        }

        $row = new self([
            'min_push_build' => $build,
            'min_supported_build' => $build,
            'latest_build' => $build,
            'message_bn' => __('app_versions.update_required', [], 'bn'),
            'message_en' => __('app_versions.update_required', [], 'en'),
        ]);
        $row->platform = $platform;

        return $row;
    }

    /** Force-update message in the chosen language. */
    public function message(): string
    {
        return app()->getLocale() === 'en' ? (string) $this->message_en : (string) $this->message_bn;
    }

    public function label(): string
    {
        return (string) __('app_versions.options.platform.'.$this->platform);
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
