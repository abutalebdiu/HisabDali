<?php

namespace App\Modules\HotelGuests\Support;

use App\Support\Security\SensitiveData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Throwable;

/**
 * M69.03 A form with names of guests that was refused comes back filled in,
 * and yet no name stands readable in the sessions table: what was typed goes
 * there encrypted (keep) and is opened for one page only (bring). Numbers and
 * pictures of papers are not kept at all. Added by hand (batch 41).
 */
final class TypedForm
{
    /** A field with one of these names is never taken by the desk, and never kept in the session. */
    public const SECRET = ['number', 'paper_number', 'nid', 'nid_number', 'passport', 'passport_number', 'birth_number', 'licence_number', 'visa', 'valid_until', 'front', 'back', 'photo', 'picture', 'pictures', 'mobile'];

    private const KEY = 'hotel_guests.typed';

    public static function keep(RedirectResponse $to, Request $request): RedirectResponse
    {
        $typed = Arr::except($request->request->all(), ['_token', '_method', ...self::SECRET]);

        if (is_array($typed['guests'] ?? null)) {
            $typed['guests'] = array_map(fn ($row) => is_array($row) ? Arr::except($row, self::SECRET) : null, $typed['guests']);
        }

        $request->session()->flash(self::KEY, SensitiveData::encrypt((string) json_encode($typed, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)));

        return $to;
    }

    /** Called by the page with the form, before it is drawn. */
    public static function bring(): void
    {
        $kept = session()->pull(self::KEY);

        if (! is_string($kept)) {
            return;
        }

        try {
            session()->now('_old_input', (array) json_decode(SensitiveData::decrypt($kept), true));
        } catch (Throwable) {
            // A key that was changed meanwhile: the form is empty, nothing else.
        }
    }
}
