<?php

namespace App\Modules\SystemHealth\Middleware;

use App\Modules\SystemHealth\Support\HealthLog;
use App\Modules\SystemHealth\Support\HealthSettings;
use App\Modules\SystemHealth\Support\RequestMetrics;
use App\Modules\SystemHealth\Support\TraceId;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * M26.03 one structured log line per web request (FR-M26.03-01, -03,
 * BR-M26.03-01) and the request counts for the error-rate and latency
 * rules (RequestMetrics). Added by hand; registered for the web group in
 * bootstrap/app.php (SHARED CHANGES).
 *
 * The line holds: kind "request", trace_id, route name (never the URL with
 * its query), method, status, duration_ms, user_id, business_id, the IP
 * address (personal data, kept 90 days, BR-M26.03-04), and for a successful
 * change (POST, PUT, PATCH, DELETE) the subject type and id of the first
 * record in the route (so a restore's lost window can be listed,
 * FR-M26.02-16). A refused form adds the names of the fields that failed
 * (never their values). No request or response body is logged. A request
 * slower than slow_request_ms also writes a "request.slow" warning.
 * The X-Trace-Id response header carries the trace id.
 */
class RequestLog
{
    public function handle(Request $request, Closure $next): Response
    {
        $started = hrtime(true);
        $trace = TraceId::start($request);

        $response = $next($request);

        $ms = (hrtime(true) - $started) / 1_000_000;
        $route = $request->route()?->getName();
        $status = $response->getStatusCode();

        RequestMetrics::record($status, $ms, $route);
        $response->headers->set(TraceId::HEADER, $trace);

        try {
            $line = self::line($request, $status, $ms, $route);

            if (HealthSettings::get('request_log')) {
                HealthLog::channel((string) HealthSettings::get('log_channel'))->log($status >= 500 ? 'error' : 'info', 'request', $line);
            }

            if ($ms >= (int) HealthSettings::get('slow_request_ms')) {
                HealthLog::channel((string) HealthSettings::get('log_channel'))->warning('request.slow', ['kind' => 'request', 'trace_id' => $trace, 'route' => $route, 'method' => $request->method(), 'duration_ms' => (int) round($ms)]);
            }
        } catch (\Throwable) {
            // Logging never breaks a request.
        }

        return $response;
    }

    /** @return array<string, mixed> */
    public static function line(Request $request, int $status, float $ms, ?string $route): array
    {
        $user = Auth::guard('admin')->check() && $request->is('admin', 'admin/*') ? Auth::guard('admin')->id() : Auth::id();

        $line = [
            'kind' => 'request',
            'trace_id' => TraceId::current(),
            'route' => $route,
            'method' => $request->method(),
            'status' => $status,
            'duration_ms' => (int) round($ms),
            'user_id' => $user,
            'business_id' => CurrentBusiness::id(),
            'ip' => $request->ip(),
        ];

        if (! $request->isMethodSafe() && $status < 400) {
            foreach ((array) $request->route()?->parameters() as $value) {
                if ($value instanceof Model) {
                    $line['subject_type'] = Str::snake(class_basename($value));
                    $line['subject_id'] = (string) $value->getKey();
                    break;
                }
            }
            $line['action'] = match ($request->method()) {
                'POST' => 'create',
                'DELETE' => 'delete',
                default => 'update',
            };
        }

        $invalid = $request->isMethodSafe() ? [] : self::invalidFields($request);
        if ($invalid !== []) {
            $line['error_code'] = 'VALIDATION_FAILED';
            $line['invalid_fields'] = $invalid;
        }

        return $line;
    }

    /** Names (not values) of the fields that failed validation in this request. @return list<string> */
    private static function invalidFields(Request $request): array
    {
        try {
            $errors = $request->hasSession() ? $request->session()->get('errors') : null;

            return $errors ? array_slice(array_values(array_unique($errors->getBag('default')->keys())), 0, 30) : [];
        } catch (\Throwable) {
            return [];
        }
    }
}
