<?php

namespace App\Modules\FreeProjects\Support;

use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use InvalidArgumentException;

/**
 * M47 Money of any currency in whole hundredths ("minor": cents, pence,
 * paisa) and its worth in taka. A rate is the taka for one unit, as a
 * decimal string with up to 4 places ("121.5"). Whole numbers only, never a
 * float. Rates are typed by people, never fetched. Added by hand (batch 29).
 */
final class Fx
{
    public const TAKA = 'BDT';

    /** Rate times this is a whole number. */
    private const SCALE = 10000;

    /** Taka in paisa for so many minor units, rounded half up (minus the same way round). */
    public static function paisa(int $minor, string $rate): int
    {
        $paisa = intdiv(self::whole(abs($minor) * self::scaled($rate)) + intdiv(self::SCALE, 2), self::SCALE);

        return $minor < 0 ? -$paisa : $paisa;
    }

    /** The rate that follows from the taka that came, 4 places, half up: Fx::rate(1215000, 10000) = "121.5000" is given as "121.5". */
    public static function rate(int $paisa, int $minor): string
    {
        if ($minor === 0) {
            throw new InvalidArgumentException('No rate for nothing.');
        }

        $minor = abs($minor);
        $scaled = intdiv(self::whole(abs($paisa) * 2 * self::SCALE) + $minor, 2 * $minor);

        return self::clean(intdiv($scaled, self::SCALE).'.'.str_pad((string) ($scaled % self::SCALE), 4, '0', STR_PAD_LEFT));
    }

    /** "121.5000" to "121.5", "120.00" to "120". */
    public static function clean(string $rate): string
    {
        return str_contains($rate, '.') ? rtrim(rtrim($rate, '0'), '.') : $rate;
    }

    /** "$1,000.50", "€20", "৳১,২০০": the digits of the page's language (or of $locale), minus kept. */
    public static function show(int $minor, string $currency, ?string $locale = null): string
    {
        $was = app()->getLocale();
        $locale !== null && $locale !== $was && app()->setLocale($locale);

        try {
            if ($currency === self::TAKA) {
                return Money::signed($minor);
            }

            $whole = number_format(intdiv(abs($minor), 100));
            $rest = abs($minor) % 100;

            return ($minor < 0 ? '−' : '').self::sign($currency).Display::digits($whole.($rest === 0 ? '' : '.'.str_pad((string) $rest, 2, '0', STR_PAD_LEFT)));
        } finally {
            app()->getLocale() !== $was && app()->setLocale($was);
        }
    }

    /** "$1,000 USD": where two currencies stand side by side or on a paper. */
    public static function showFull(int $minor, string $currency, ?string $locale = null): string
    {
        return self::show($minor, $currency, $locale).($currency === self::TAKA ? '' : ' '.$currency);
    }

    /** "1 USD = ৳121.50". */
    public static function showRate(string $rate, string $currency): string
    {
        return Display::digits('1').' '.$currency.' = ৳'.Display::digits(self::clean($rate));
    }

    /** For a form: 100050 to "1000.50". */
    public static function plain(?int $minor): string
    {
        return $minor === null ? '' : Money::toTaka($minor);
    }

    /** What a form gave ("1000.5", English digits) to minor units. */
    public static function minor(string|int|null $amount): ?int
    {
        return blank($amount) ? null : Money::toPaisa($amount);
    }

    /** @return array<string, string> code => sign */
    public static function currencies(): array
    {
        return (array) config('hisabdali.freelance.currencies');
    }

    /** For a picker: code => "USD ($)". @return array<string, string> */
    public static function options(): array
    {
        return collect(self::currencies())->map(fn (string $sign, string $code) => $code.' ('.$sign.')')->all();
    }

    public static function sign(string $currency): string
    {
        return self::currencies()[$currency] ?? $currency.' ';
    }

    /** Rules of a rate in a form; numericFields() of the request cleans the digits. @return list<string> */
    public static function rateRules(): array
    {
        return ['regex:/^\d{1,6}(\.\d{1,4})?$/', 'numeric', 'gt:0'];
    }

    /** A product too big for a whole number would turn into a float without a word; the person is told at the box. @throws FreeException too_big */
    private static function whole(int|float $product): int
    {
        return is_int($product) ? $product : throw new FreeException('too_big', [], 'amount', 'free_invoices');
    }

    private static function scaled(string $rate): int
    {
        if (! preg_match('/^(\d{1,8})(?:\.(\d{1,4})0*)?$/', trim($rate), $m)) {
            // It followed from two sums that do not go together, such as crores of taka for one cent.
            preg_match('/^\d{9,}(\.\d+)?$/', trim($rate)) === 1 && throw new FreeException('too_big', [], 'amount', 'free_invoices');

            throw new InvalidArgumentException("Not a rate: {$rate}");
        }

        return (int) $m[1] * self::SCALE + (int) str_pad($m[2] ?? '0', 4, '0');
    }
}
