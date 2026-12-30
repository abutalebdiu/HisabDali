<?php

namespace App\Modules\ServiceBookings\Support;

use Illuminate\Http\Request;

/**
 * M81.04 What somebody filled in before logging in or proving the number: it
 * waits in the session, so they come back to the same form (and once more
 * see it and press Book). Pictures cannot wait there. Added by hand (batch 22).
 */
final class KeptBooking
{
    private const KEY = 'services.kept_booking';

    /** What is kept, and nothing else of a request. */
    public const FIELDS = ['option', 'quantity', 'district', 'upazila', 'address', 'day', 'slot', 'provider', 'problem', 'name', 'mobile', 'payment'];

    /** @param array<string, mixed> $input */
    public static function put(Request $request, string $slug, array $input): void
    {
        $request->session()->put(self::KEY, ['slug' => $slug, 'at' => now()->timestamp, 'input' => array_filter(array_intersect_key($input, array_flip(self::FIELDS)), is_scalar(...))]);
    }

    /** @return array<string, mixed> [] when nothing waits for this service */
    public static function of(Request $request, string $slug): array
    {
        $kept = self::read($request);

        return $kept !== null && $kept['slug'] === $slug ? $kept['input'] : [];
    }

    /** Where the form is, for a page that has to send somebody back to it. */
    public static function url(Request $request): ?string
    {
        $kept = self::read($request);

        return $kept === null ? null : self::address($kept['slug'], $kept['input']);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }

    /** The form with the choices in its address; never a name, a number or the address of the home. @param array<string, mixed> $input */
    public static function address(string $slug, array $input): string
    {
        $query = array_intersect_key($input, array_flip(['option', 'quantity', 'district', 'upazila', 'day', 'slot', 'provider', 'sort', 'for']));

        return route('services.book', ['slug' => $slug] + array_filter($query, fn ($v) => is_scalar($v) && (string) $v !== ''));
    }

    /** @return array{slug: string, at: int, input: array<string, mixed>}|null */
    private static function read(Request $request): ?array
    {
        $kept = $request->hasSession() ? $request->session()->get(self::KEY) : null;

        return is_array($kept) && is_string($kept['slug'] ?? null) && is_array($kept['input'] ?? null) && ($kept['at'] ?? 0) > now()->subHours((int) BookingRules::get('kept_hours'))->timestamp ? $kept : null;
    }
}
