<?php

namespace App\Modules\QrMessages\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * M35.04 Who writes, as far as limits and blocks need it: the account when
 * signed in, and a hash of the network address with a salt that is drawn new
 * each day and then thrown away, so that no address can be read back and two
 * days cannot be put together. The address itself is written nowhere here.
 * Added by hand (batch 23).
 */
final class QrSender
{
    private const SALT = 'qr_messages.salt.';

    public function __construct(public readonly ?User $user, public readonly ?string $network) {}

    public static function of(Request $request): self
    {
        $user = $request->user('web');

        return new self($user instanceof User ? $user : null, self::hash($request->ip()));
    }

    public function userId(): ?string
    {
        return $this->user === null ? null : (string) $this->user->getKey();
    }

    /** Yesterday's salt goes, whatever the cache keeps of old keys. */
    public static function forgetSalts(): void
    {
        $day = CarbonImmutable::now('Asia/Dhaka');

        foreach (range(1, 7) as $back) {
            Cache::forget(self::SALT.$day->subDays($back)->toDateString());
        }
    }

    private static function hash(?string $ip): ?string
    {
        $raw = $ip === null ? false : @inet_pton($ip);

        if ($raw === false) {
            return null;
        }

        $now = CarbonImmutable::now('Asia/Dhaka');
        $salt = Cache::remember(self::SALT.$now->toDateString(), $now->endOfDay(), fn () => bin2hex(random_bytes(32)));

        // One home or phone has a whole /64 of IPv6 addresses.
        return hash_hmac('sha256', strlen($raw) === 16 ? substr($raw, 0, 8) : $raw, (string) $salt);
    }
}
