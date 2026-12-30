<?php

namespace App\Modules\Sync\Middleware;

use App\Models\Business;
use App\Modules\Sync\Support\SyncErrors;
use App\Modules\Sync\Support\SyncGate;
use App\Support\Access\CurrentBusiness;
use App\Support\Audit\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * M31.04 `module:<key>` route middleware (FR-M31.04-01, -02, BR-M31.04-01
 * steps 2–3). Runs after `business` (OpenBusiness), before `permission:`:
 *
 *     Route::post('attendance', …)->middleware(['module:agri.labor', 'permission:agri.labor.attendance.create']);
 *
 *  - module off for the open business, or not reaching it (pilot stage) →
 *    JSON 403 MODULE_DISABLED with the module key; a page: back to the
 *    dashboard with core.registry.module.disabled. Nothing runs.
 *  - business suspended or closed and the request writes →
 *    BUSINESS_SUSPENDED.
 * Always-on modules pass without a database read (ModuleSwitch).
 * Audit core.registry.module.blocked, at most once per person, module and
 * hour. Added by hand; alias "module" (SHARED CHANGES: bootstrap/app.php).
 */
class RequireModule
{
    public function handle(Request $request, Closure $next, string ...$moduleKeys): Response
    {
        // Batch 31: pages used by more than one module (module:M48,M49) open when any of them is on.
        $moduleKey = $moduleKeys[0];
        $business = CurrentBusiness::get();

        if ($business === null) {
            return $next($request);
        }

        $code = null;

        if (array_filter($moduleKeys, fn (string $key) => SyncGate::moduleOn($business, $key)) === []) {
            return self::refuse($business, $request, $moduleKey);
        } elseif (! $request->isMethodSafe() && in_array($business->status, ['suspended', 'closed'], true)) {
            $code = SyncErrors::BUSINESS_SUSPENDED;
        }

        if ($code === null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return SyncErrors::response($code);
        }

        return redirect()->route('panel.home')->with('error', SyncErrors::message($code));
    }

    /** The answer when the module of a page is off (also for CheckPermission and ModuleNotClosed, batch 49). */
    public static function refuse(Business $business, Request $request, string $moduleKey): Response
    {
        self::auditBlocked($business, $request, $moduleKey);

        return $request->expectsJson()
            ? SyncErrors::response(SyncErrors::MODULE_DISABLED, ['module' => $moduleKey])
            : redirect()->route('panel.home')->with('error', __($moduleKey === 'M36' ? 'ai_drafts.messages.module_off' : 'sync.module.disabled'));
    }

    /** One audit row per person, module and hour (M31.04 §11). */
    private static function auditBlocked($business, Request $request, string $moduleKey): void
    {
        $user = $request->user();
        $key = 'sync.module_blocked:'.$business->getKey().':'.($user?->getKey() ?? 'guest').':'.$moduleKey.':'.now()->format('YmdH');

        try {
            if (Cache::add($key, 1, 3600)) {
                Audit::record('core.registry.module.blocked', null,
                    summary: __('sync.audit.module_blocked', ['module' => $moduleKey], 'bn'),
                    meta: ['module' => $moduleKey, 'route' => $request->route()?->getName(), 'method' => $request->method()],
                    business: $business, actor: $user);
            }
        } catch (\Throwable) {
            // The audit never stops the answer.
        }
    }
}
