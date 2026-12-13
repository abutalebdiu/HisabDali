<?php

namespace App\Modules\SystemHealth\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\SystemHealth\Support\HealthCheck;
use App\Modules\SystemHealth\Support\HealthSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M26.03 GET /health/live and GET /health/ready (FR-M26.03-07). Added by
 * hand; the two routes go in routes/web.php (SHARED CHANGES), outside the
 * admin and panel groups, with no sign-in.
 *
 * /health/ready answers only {"status":"ok"} (200) or {"status":"unavailable"}
 * (503) to the public. With the internal token in the X-Health-Token header
 * (config hisabdali.system_health.health_token, from HISAB_HEALTH_TOKEN; with
 * none set, details are never shown) it adds checked_at and the checks.
 */
class HealthController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok'])->header('Cache-Control', 'no-store');
    }

    public function ready(Request $request): JsonResponse
    {
        $result = HealthCheck::ready();
        $code = $result['status'] === 'ok' ? 200 : 503;
        $body = self::tokenOk($request) ? $result : ['status' => $result['status']];

        return response()->json($body, $code)->header('Cache-Control', 'no-store');
    }

    private static function tokenOk(Request $request): bool
    {
        $expected = (string) (config('hisabdali.system_health.health_token') ?? '');
        $given = (string) $request->headers->get((string) HealthSettings::get('health_token_header'), '');

        return $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }
}
