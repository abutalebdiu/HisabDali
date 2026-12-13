<?php

namespace App\Modules\AppVersions\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AppVersions\Models\AppRelease;
use App\Modules\AppVersions\Support\VersionCheck;
use App\Support\BanglaInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Added by hand: M25.07 the version check the app calls before it syncs
 * (SRS API "GET /app/version?platform=android&build=120").
 *
 *   ?platform=android|ios|web   required
 *   ?build=120                  required, or the X-App-Build header; 1–1,000,000
 *   ?schema=7                   optional: the phone's local database schema version
 *
 * Answers 200 with Support/VersionCheck::answer(): state (current,
 * update_available, update_required), action (ok, update_suggested,
 * update_required), push_allowed, the three thresholds, the latest version
 * and its local database schema version, the message and the store link.
 * Bad input answers 422 VALIDATION_FAILED in the SRS error shape.
 *
 * Wired twice: panel.app_version_check (GET /panel/app-version, signed in,
 * for the web panel and the signed-in app) now, and the public
 * GET /app/version (FR-M25.07-02: public, cacheable 5 minutes) once the lead
 * adds it to routes/web.php (SHARED CHANGES), because an app that must update
 * may not be signed in.
 */
class AppVersionCheckController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $platform = (string) $request->query('platform', '');
        $build = $this->int($request->query('build', $request->header('X-App-Build')));
        $schema = $request->query('schema') !== null ? $this->int($request->query('schema')) : null;
        $max = (int) config('hisabdali.app_versions.max_build', 1000000);

        $errors = [];

        if (! in_array($platform, AppRelease::PLATFORMS, true)) {
            $errors['platform'] = __('app_versions.check_platform');
        }

        if ($build === null || $build < 1 || $build > $max) {
            $errors['build'] = __('app_versions.check_build');
        }

        if ($request->query('schema') !== null && ($schema === null || $schema < 1 || $schema > 10000)) {
            $errors['schema'] = __('app_versions.check_schema');
        }

        if ($errors !== []) {
            return response()->json(['error' => [
                'code' => 'VALIDATION_FAILED',
                'message' => __('app_versions.check_invalid'),
                'fields' => $errors,
            ]], 422);
        }

        return response()
            ->json(VersionCheck::answer($platform, $build, $schema))
            ->header('Cache-Control', 'public, max-age='.(int) config('hisabdali.app_versions.cache_seconds', 300))
            ->header('Vary', 'Accept-Language');
    }

    /** "১২০" or "120" → 120; anything else → null. */
    private function int(mixed $value): ?int
    {
        if ($value === null || is_array($value)) {
            return null;
        }

        $value = trim((string) BanglaInput::digits((string) $value));

        return preg_match('/^\d{1,9}$/', $value) === 1 ? (int) $value : null;
    }
}
