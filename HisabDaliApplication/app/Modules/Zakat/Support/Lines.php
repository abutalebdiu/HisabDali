<?php

namespace App\Modules\Zakat\Support;

use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Support\Carbon;

/**
 * M13.19 One line of a sheet, and how a line somebody worked on meets the
 * figure the software finds later. A line is a plain array, because it is
 * kept inside the encrypted content of its sheet:
 *
 *   id        what it is, the same each time ("acc:1010", "stock", "own:…")
 *   side      asset or debt; group where it stands on the page
 *   key       its name in lang zakat.lines, or null when name says it
 *   name      {bn, en} of an account, or the person's own words as text
 *   software  the figure out of the books or the weights, null when only a person can know it
 *   proposed  counted or not, as the choices of the sheet say
 *   note      lang zakat.notes.<note> with note_values: why it is so
 *   paisa, used, why   what the person made of it
 *
 * Added by hand (batch 26).
 */
final class Lines
{
    /** @param array<string, mixed> $more key, name, note, note_values, own */
    public static function make(string $id, string $side, string $group, ?int $software, bool $proposed, array $more = []): array
    {
        return [
            'id' => $id, 'side' => $side, 'group' => $group, 'key' => $more['key'] ?? null, 'name' => $more['name'] ?? null,
            'software' => $software, 'proposed' => $proposed, 'note' => $more['note'] ?? null, 'note_values' => $more['note_values'] ?? [],
            'paisa' => $software ?? 0, 'used' => $proposed, 'why' => null, 'own' => $more['own'] ?? false,
        ];
    }

    public static function label(array $line): string
    {
        if ($line['key'] !== null) {
            return (string) __('zakat.lines.'.$line['key']);
        }

        return is_array($line['name']) ? (string) ($line['name'][app()->getLocale()] ?? $line['name']['bn'] ?? '') : (string) $line['name'];
    }

    /** Why the software put it so, in words. */
    public static function note(array $line): string
    {
        if ($line['note'] === null) {
            return '';
        }

        $values = [];

        foreach ((array) $line['note_values'] as $key => $value) {
            $values[$key] = match (true) {
                str_ends_with((string) $key, 'paisa') => Money::show((int) $value),
                str_ends_with((string) $key, 'day') => Display::date(Carbon::parse((string) $value)),
                default => is_int($value) ? Display::number($value) : (string) $value,
            };
        }

        return (string) __('zakat.notes.'.$line['note'], $values);
    }

    /** Did the person write another sum than the software found? */
    public static function changed(array $line): bool
    {
        return $line['software'] !== null && (int) $line['paisa'] !== (int) $line['software'];
    }

    /**
     * New figures under the work of the person: a sum or a tick that was
     * left as proposed follows the software, one that was changed stays.
     * The person's own lines stay; one the software knows no more goes,
     * unless somebody changed it.
     *
     * @param  list<array<string, mixed>>  $old
     * @param  list<array<string, mixed>>  $new
     * @return list<array<string, mixed>>
     */
    public static function meet(array $old, array $new): array
    {
        $before = array_column($old, null, 'id');
        $out = [];

        foreach ($new as $line) {
            if (($was = $before[$line['id']] ?? null) !== null) {
                if ($line['software'] === null || self::changed($was)) {
                    $line['paisa'] = (int) $was['paisa'];
                    $line['why'] = $was['why'];
                }

                if ($was['used'] !== $was['proposed']) {
                    $line['used'] = $was['used'];
                }

                unset($before[$line['id']]);
            }

            $out[] = $line;
        }

        foreach ($before as $was) {
            if ($was['own']) {
                $out[] = $was;
            } elseif (self::changed($was) && (int) $was['paisa'] > 0) {
                $out[] = ['software' => 0, 'note' => 'gone', 'note_values' => []] + $was;
            }
        }

        return $out;
    }
}
