<?php

namespace App\Modules\AppMenu\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AppMenu\Support\AppMenu;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Added by hand: M31.05 GET /panel/api/menu (route panel.api_menu), the menu and
 * screen list for the business open in the panel, for the app to keep offline.
 *
 *   ?platform=app|web   optional, default app
 *   X-App-Build: 120    optional, echoed back as app_build
 *   If-None-Match       the menu_version (or ETag) the app holds: 304 when nothing changed
 *
 * Answers 200 with Support/AppMenu::build() and app_build, an ETag of the
 * menu_version, and Cache-Control "private, no-cache" (the app keeps it and
 * asks again; nothing between may share it). Bad input answers 422
 * VALIDATION_FAILED in the SRS error shape.
 */
class MenuController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        $platform = (string) $request->query('platform', 'app');

        if (! in_array($platform, AppMenu::PLATFORMS, true)) {
            return response()->json(['error' => [
                'code' => 'VALIDATION_FAILED',
                'message' => __('app_menu.invalid'),
                'fields' => ['platform' => __('app_menu.platform_invalid')],
            ]], 422);
        }

        $menu = AppMenu::build(CurrentBusiness::get(), CurrentBusiness::membership(), $platform);
        $etag = '"'.$menu['menu_version'].'"';
        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'private, no-cache',
            'Vary' => 'Cookie, Authorization',
        ];

        if ($this->matches($request, $menu['menu_version'])) {
            return response('', 304, $headers);
        }

        return response()->json(['app_build' => $this->build($request)] + $menu, 200, $headers);
    }

    /** If-None-Match holds this version, with or without quotes or W/. */
    private function matches(Request $request, string $version): bool
    {
        foreach (explode(',', (string) $request->header('If-None-Match', '')) as $tag) {
            $tag = trim(preg_replace('/^W\//', '', trim($tag)), '"');

            if ($tag === $version || $tag === '*') {
                return true;
            }
        }

        return false;
    }

    /** X-App-Build "১২০" or "120" → 120; anything else → null. */
    private function build(Request $request): ?int
    {
        $value = trim((string) BanglaInput::digits((string) $request->header('X-App-Build', '')));

        return preg_match('/^\d{1,9}$/', $value) === 1 ? (int) $value : null;
    }
}
