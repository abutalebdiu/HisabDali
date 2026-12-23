<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Tick boxes of a form that comes back with an error. A browser sends nothing for an unticked box, so
 * old('x', $saved) cannot tell "the person took the tick off" from "this form was not sent" and put the tick back.
 * The form therefore sends a hidden list of the boxes it had (mark); for a box on that list only what was sent counts,
 * and a second form on the same page keeps its own saved ticks.
 * Added by hand (batch 26).
 *
 *     {{ TickBox::mark('remind') }}<input type="checkbox" name="remind" value="1" @checked(TickBox::on('remind', $saved))>
 */
final class TickBox
{
    /** Field that carries the names of the boxes a form had. */
    public const FIELD = '_ticks';

    /** Hidden field that goes into the form beside the box (once for a group of boxes with one name). */
    public static function mark(string $field): HtmlString
    {
        return new HtmlString('<input type="hidden" name="'.self::FIELD.'[]" value="'.e(self::key($field)).'">');
    }

    /** Was a form with this box just sent back? */
    public static function sent(string $field): bool
    {
        return in_array(self::key($field), (array) old(self::FIELD, []), true);
    }

    /** One yes/no box: ticked or not. */
    public static function on(string $field, mixed $default = false): bool
    {
        $field = self::key($field);

        return (bool) (self::sent($field) ? old($field) : old($field, $default));
    }

    /**
     * A group of boxes, or a list with several choices: the ticked values.
     *
     * @param  iterable<mixed>|null  $default
     * @return list<string>
     */
    public static function picked(string $field, ?iterable $default = []): array
    {
        $field = self::key($field);
        $default = collect($default ?? [])->all();
        $list = self::sent($field) ? old($field, []) : old($field, $default);

        return array_values(array_map('strval', array_filter((array) $list, 'is_scalar')));
    }

    /** offers[a][on] and offers.a.on are the same field; names[] is names. */
    private static function key(string $field): string
    {
        return rtrim(str_replace(['[]', '][', '[', ']'], ['', '.', '.', ''], $field), '.');
    }
}
