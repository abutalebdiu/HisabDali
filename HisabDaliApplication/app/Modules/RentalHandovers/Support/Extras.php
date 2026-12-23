<?php

namespace App\Modules\RentalHandovers\Support;

use App\Models\Business;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\Charges;
use App\Modules\Rentals\Support\RentalException;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Rentals\Support\RentalWords;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M39.02 What the customer may have to pay more, worked out from both sides
 * of the handover: hours after the agreed end, km over the included ones,
 * fuel that is short, things that are missing or damaged. It only proposes:
 * a person looks at every line, changes the sum or leaves it empty, and
 * save() puts the lines on the bill through Charges (source "handover").
 * Added by hand (batch 24).
 */
final class Extras
{
    /** Keys of the two lines where the words can be typed too. */
    public const TYPED = ['marks', 'other'];

    /**
     * amount_paisa null: no price was agreed or can be known, the person types
     * it; note: the words under the line.
     *
     * @param  string|null  $lang  of the words: of the page, or null for the bill, which is in the language of the papers of the business
     * @return list<array{key: string, kind: string, label: string, quantity: ?float, rate_paisa: ?int, amount_paisa: ?int, note: ?string}>
     */
    public static function lines(Rental $rental, RentalHandover $out, RentalHandover $back, Business $business, ?string $lang = null): array
    {
        $rules = HandoverSettings::of($business);
        $lang ??= $business->setting('document_language') === 'en' ? 'en' : 'bn';
        $say = fn (string $key, array $values = []) => (string) __('rental_handovers.extras.'.$key, $values, $lang);
        $n = fn (float|int $v) => $lang === 'bn' ? strtr((string) $v, array_combine(range(0, 9), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'])) : (string) $v;
        $lines = array_filter([self::late($rental, $back, (int) $rules['grace_minutes'], $say, $n), self::km($rental, $out, $back, $say, $n), self::fuel($rental, $out, $back, $rules['fuel_eighth_paisa'], $say, $n)]);

        foreach (HandoverWords::worse($out, $back) as $thing) {
            $lines[] = self::line('thing_'.$thing['key'], 'damage', $say($thing['state'], ['thing' => HandoverWords::thing($thing, $lang)]), null, null, null, $thing['note']);
        }

        if (filled($back->marks) && trim((string) $back->marks) !== trim((string) $out->marks)) {
            $lines[] = self::line('marks', 'damage', $say('marks'), null, null, null, $back->marks);
        }

        return array_values($lines);
    }

    /** One free line under the others. @return array{key: string, kind: string, label: string, quantity: null, rate_paisa: null, amount_paisa: null, note: null} */
    public static function other(): array
    {
        return self::line('other', 'other', '', null, null, null, null);
    }

    /**
     * Puts the lines with a sum on the bill, in place of what was put there
     * before. A line left empty is not charged.
     *
     * @param  array<string, int>  $amounts  key of a line => paisa above zero
     * @param  array<string, ?string>  $labels  words typed for marks and other
     *
     * @throws HandoverException no_back, billed
     * @throws RentalException
     */
    public static function save(Rental $rental, array $amounts, array $labels, string $userId): int
    {
        return DB::transaction(function () use ($rental, $amounts, $labels, $userId) {
            $rental = Rentals::lock($rental);
            ['out' => $out, 'back' => $back] = Handovers::of($rental);

            if ($out === null || $back === null || $rental->state !== Rental::RETURNED) {
                throw new HandoverException($rental->invoice_voucher_id !== null ? 'billed' : 'no_back');
            }
            if ($rental->invoice_voucher_id !== null) {
                throw new HandoverException('billed');
            }

            $put = [];
            $kept = [];

            foreach ([...self::lines($rental, $out, $back, Business::query()->findOrFail($rental->business_id)), self::other()] as $line) {
                $paisa = $amounts[$line['key']] ?? 0;

                if ($paisa <= 0) {
                    continue;
                }

                $label = in_array($line['key'], self::TYPED, true) && filled($labels[$line['key']] ?? null) ? (string) $labels[$line['key']] : $line['label'];

                if ($label === '') {
                    throw new HandoverException('other_label', [], 'labels.other');
                }

                // A sum somebody typed over is no longer so many times a rate.
                $same = $line['amount_paisa'] === $paisa;
                $put[] = ['kind' => $line['kind'], 'label' => $label, 'quantity' => $same ? $line['quantity'] : null, 'rate_paisa' => $same ? $line['rate_paisa'] : null, 'amount_paisa' => $paisa];
                $kept[$line['key']] = ['paisa' => $paisa, 'label' => in_array($line['key'], self::TYPED, true) ? $label : null];
            }

            Charges::put($rental, 'handover', $put, $userId);
            RentalHandover::query()->withoutGlobalScope('business')->findOrFail($back->getKey())->forceFill(['extras_at' => now(), 'extras' => (object) $kept])->save();
            Audit::record('transport.rental.handover.extras', $back, summary: __('rental_handovers.audit.extras', ['code' => $rental->operation->code], 'bn'), meta: ['paisa' => array_map(fn (array $k) => $k['paisa'], $kept)], business: (string) $rental->business_id);

            return array_sum(array_column($put, 'amount_paisa'));
        });
    }

    /** Minutes after the agreed end; 0 when it came in time. */
    public static function lateMinutes(Rental $rental, RentalHandover $back): int
    {
        return max(0, (int) $rental->to_at->diffInMinutes($back->at, false));
    }

    // -------------------------------------------------------------- inside

    /** Begun hours after the agreed end. Of a booking by the day, 24 hours late never cost more than a day. @return array<string, mixed>|null */
    private static function late(Rental $rental, RentalHandover $back, int $grace, callable $say, callable $n): ?array
    {
        $minutes = self::lateMinutes($rental, $back);

        if ($minutes <= $grace) {
            return null;
        }

        $hours = (int) ceil($minutes / 60);
        $rate = $rental->extra_hour_paisa;
        $amount = $rate === null ? null : $hours * $rate;
        $day = $rental->unit === 'day' && $rental->rate_paisa > 0 ? $rental->rate_paisa : null;

        if ($amount !== null && $day !== null) {
            $amount = min($amount, intdiv($hours, 24) * $day + min(($hours % 24) * $rate, $day));
        }

        $whole = $amount !== null && $amount === $hours * $rate;

        return self::line('late', 'extra_hours', $say('late', ['n' => $n($hours)]), $whole ? $hours : null, $whole ? $rate : null, $amount ?: null,
            __('rental_handovers.extras.late_note', ['span' => RentalWords::length($minutes)]).($amount !== null && ! $whole ? ' '.__('rental_handovers.extras.day_most') : ''));
    }

    /** @return array<string, mixed>|null */
    private static function km(Rental $rental, RentalHandover $out, RentalHandover $back, callable $say, callable $n): ?array
    {
        $ran = Handovers::ran($out, $back);

        if ($ran === null || $rental->km_included === null || $ran <= $rental->km_included) {
            return null;
        }

        // A begun kilometre is not charged.
        $over = (int) floor($ran - $rental->km_included + 0.001);

        if ($over < 1) {
            return null;
        }

        $rate = $rental->extra_km_paisa;

        return self::line('km', 'extra_km', $say('km', ['n' => $n($over)]), $over, $rate, $rate === null ? null : ($over * $rate ?: null),
            __('rental_handovers.extras.km_note', ['ran' => Display::quantity($ran), 'free' => Display::quantity($rental->km_included)]));
    }

    /** @return array<string, mixed>|null */
    private static function fuel(Rental $rental, RentalHandover $out, RentalHandover $back, ?int $eighth, callable $say, callable $n): ?array
    {
        if ($rental->fuel_by !== 'customer' || $out->fuel === null || $back->fuel === null || $back->fuel >= $out->fuel) {
            return null;
        }

        $short = $out->fuel - $back->fuel;

        return self::line('fuel', 'fuel', $say(HandoverWords::tank($rental->asset) === 'charge' ? 'charge' : 'fuel', ['n' => $n($short)]), $short, $eighth, $eighth === null ? null : ($short * $eighth ?: null),
            __('rental_handovers.extras.fuel_note', ['out' => HandoverWords::level($out->fuel), 'back' => HandoverWords::level($back->fuel)]));
    }

    /** @return array<string, mixed> */
    private static function line(string $key, string $kind, string $label, float|int|null $quantity, ?int $rate, ?int $amount, ?string $note): array
    {
        return ['key' => $key, 'kind' => $kind, 'label' => $label, 'quantity' => $quantity === null ? null : (float) $quantity, 'rate_paisa' => $rate, 'amount_paisa' => $amount, 'note' => $note];
    }
}
