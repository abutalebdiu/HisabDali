<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;

/**
 * What was typed comes back into a form that was refused. A list sent for a
 * single box, or a word sent for a list, comes from a request made by hand;
 * no form can show it, and trying to would end in an error page. Such values
 * are left out before the rest goes into the session (bootstrap/app.php).
 *
 * Added by hand (batch 33).
 */
final class OldInput
{
    /** Rules that ask for one value. */
    private const ONE = ['string', 'numeric', 'integer', 'boolean', 'uuid', 'date', 'in'];

    /** For Exceptions::render(): changes only what is kept, so it answers null and the usual answer follows. */
    public static function tidy(ValidationException $e, Request $request): null
    {
        if (! method_exists($e->validator, 'getRules') || $request->expectsJson()) {
            return null;
        }

        $input = (in_array($request->getRealMethod(), ['GET', 'HEAD'], true) ? $request->query : $request->request)->all();

        foreach ($e->validator->getRules() as $field => $rules) {
            $value = Arr::get($input, $field);
            // Batch 34: a choice (Rule::in) is one value too.
            $rules = array_map(fn ($r) => $r instanceof In ? 'in' : $r, (array) $rules);
            $rules = array_filter($rules, is_string(...));
            $list = array_filter($rules, fn (string $r) => $r === 'array' || str_starts_with($r, 'array:')) !== [];

            if (is_array($value) ? ! $list && array_filter($rules, fn (string $r) => in_array($r, self::ONE, true) || Str::startsWith($r, ['decimal:', 'date_format:', 'in:'])) !== [] : $list && $value !== null) {
                Arr::forget($input, $field);
            }
        }

        $request->replace($input);

        return null;
    }
}
