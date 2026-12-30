<?php

namespace App\Modules\GateBook\Support;

use App\Support\Security\SensitiveData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Throwable;

/**
 * M50.06 A refused form of the gate book comes back filled in, and yet no name
 * or mobile stands readable in the sessions table: it goes there encrypted and
 * is opened for one page only. On the pattern of HotelGuests\Support\TypedForm.
 * Added by hand (batch 51).
 */
final class TypedVisit
{
    private const KEY = 'gate_book.typed';

    public static function keep(RedirectResponse $to, Request $request): RedirectResponse
    {
        $request->session()->flash(self::KEY, SensitiveData::encrypt((string) json_encode(Arr::except($request->request->all(), ['_token', '_method', 'form_key']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)));

        return $to;
    }

    /** Called by the page with the form, before it is drawn. */
    public static function bring(): void
    {
        $kept = session()->pull(self::KEY);

        if (is_string($kept)) {
            try {
                session()->now('_old_input', (array) json_decode(SensitiveData::decrypt($kept), true));
            } catch (Throwable) {
                // A key that was changed meanwhile: the form is empty, nothing else.
            }
        }
    }
}
