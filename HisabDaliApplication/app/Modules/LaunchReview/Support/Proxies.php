<?php

namespace App\Modules\LaunchReview\Support;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * M26.05 A proxy in front of the server (Cloudflare, a load balancer) passes
 * the address of the visitor on in a header. Anybody can write such a
 * header, so it is believed only from the addresses in HISAB_TRUSTED_PROXIES;
 * empty = from nobody. The launch review tells when an admin came through a
 * proxy that is not named there: seen on his own request, so no stranger can
 * raise the alarm; the job of the night uses what was seen last. Added by
 * hand (batch 51).
 */
final class Proxies
{
    private const HEADERS = ['X-Forwarded-For', 'X-Forwarded-Proto', 'Forwarded', 'CF-Connecting-IP'];

    private const SEEN = 'hisab:unknown_proxy';

    /** The addresses of the setting that are addresses. @return list<string>|string */
    public static function trusted(): array|string
    {
        $list = array_values(array_filter(array_map(trim(...), explode(',', (string) config('hisabdali.launch_review.trusted_proxies')))));

        return in_array('*', $list, true) ? '*' : array_values(array_filter($list, function (string $one) {
            [$ip, $bits] = explode('/', $one, 2) + [1 => null];

            return filter_var($ip, FILTER_VALIDATE_IP) !== false && ($bits === null || (ctype_digit($bits) && (int) $bits <= (str_contains($ip, ':') ? 128 : 32) && (int) $bits > 0));
        }));
    }

    public static function register(): void
    {
        TrustProxies::at(self::trusted());
    }

    /** The address of a proxy that is not named, or null. */
    public static function unknown(): ?string
    {
        $request = request();
        $from = $request->server->get('REMOTE_ADDR');

        if ($request->route() === null || ! is_string($from)) {
            return Cache::get(self::SEEN);
        }

        $trusted = self::trusted();
        $through = array_filter(self::HEADERS, fn (string $h) => $request->headers->has($h)) !== [];
        $unknown = $through && $trusted !== '*' && ! IpUtils::checkIp($from, $trusted) ? $from : null;
        $unknown === null ? Cache::forget(self::SEEN) : Cache::put(self::SEEN, $unknown, now()->addDays(30));

        return $unknown;
    }
}
