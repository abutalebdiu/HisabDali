<?php

namespace App\Modules\TailorMeasures\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * M62.02 What was typed comes back into a form that was refused, by way of
 * the session, which is a plain table. Measurements are about a person's
 * body, so they lie there sealed: seal() puts figures and how it should sit
 * into one encrypted value before the rest is kept, open() gives them back to
 * the page that shows the form, for this one request only. Added by hand
 * (batch 37).
 */
final class TypedFigures
{
    private const KEY = 'figures_sealed';

    /** Before the input of this request goes into the session. */
    public static function seal(Request $request): void
    {
        $input = $request->request->all();
        // Never what somebody sent under this name.
        unset($input[self::KEY]);
        $typed = self::take($input);

        foreach (is_array($input['lines'] ?? null) ? $input['lines'] : [] as $at => $line) {
            if (is_array($line) && ($of = self::take($line)) !== []) {
                $typed['lines'][$at] = $of;
                $input['lines'][$at] = $line;
            }
        }

        $request->request->replace($input + ($typed === [] ? [] : [self::KEY => Crypt::encryptString((string) json_encode($typed))]));
    }

    /** On the page with the form, before the view asks for old(). What is put back is gone when the request ends, as all old input. */
    public static function open(): void
    {
        $old = (array) session()->getOldInput();
        $sealed = $old[self::KEY] ?? null;

        if (! is_string($sealed)) {
            return;
        }

        unset($old[self::KEY]);

        try {
            $old = array_replace_recursive($old, (array) json_decode(Crypt::decryptString($sealed), true));
        } catch (DecryptException) {
            // Sealed with another key: the boxes start empty.
        }

        session()->put('_old_input', $old);
    }

    /** Takes them out of a row; only what a box can show is kept, a box that was emptied too. @param array<string, mixed> $row @return array<string, mixed> */
    private static function take(array &$row): array
    {
        $fits = fn (mixed $v): bool => $v === null || is_string($v);
        $out = is_array($row['figures'] ?? null) ? ['figures' => array_filter($row['figures'], $fits)] : [];

        if (array_key_exists('sit', $row) && $fits($row['sit'])) {
            $out['sit'] = $row['sit'];
        }

        unset($row['figures'], $row['sit']);

        return $out;
    }
}
