<?php

namespace App\Modules\Rentals\Support;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Models\RentalCharge;
use App\Modules\Sales\Support\DiscountLimits;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Facades\DB;

/**
 * M39.03 What is added to the rent of a rental or taken off it, before its
 * bill is made. Lines of a source (handover: worked out when the vehicle
 * came back; hand: typed on the page of the rental) are replaced as a whole.
 * The only writer of rental_charges. Added by hand (batch 24).
 */
final class Charges
{
    public const SOURCES = ['handover', 'hand'];

    /** Most lines of one source. */
    private const MOST = 30;

    /**
     * @param  list<array{kind: string, label?: ?string, quantity?: int|float|string|null, rate_paisa?: ?int, amount_paisa: int}>  $lines  amounts above zero; kind discount is taken off
     *
     * @throws RentalException charge_state, charge_line, discount_whole, discount_limit
     */
    public static function put(Rental $rental, string $source, array $lines, ?string $userId = null): Rental
    {
        if (! in_array($source, self::SOURCES, true) || count($lines) > self::MOST) {
            throw new RentalException('charge_line', [], 'charges');
        }

        return DB::transaction(function () use ($rental, $source, $lines, $userId) {
            $row = Rentals::lock($rental);

            if ($row->isBilled() || in_array($row->state, [Rental::COMPLETED, Rental::CANCELLED], true)) {
                throw new RentalException('charge_state', [], 'charges');
            }

            $old = $row->charges()->where('source', $source)->get();
            $new = [];

            foreach (array_values($lines) as $line) {
                if (! in_array($line['kind'] ?? null, RentalCharge::KINDS, true) || ! is_int($line['amount_paisa'] ?? null) || $line['amount_paisa'] <= 0) {
                    throw new RentalException('charge_line', [], 'charges');
                }

                $label = trim((string) ($line['label'] ?? ''));
                $new[] = ['kind' => $line['kind'], 'label' => $label === '' ? null : mb_substr($label, 0, 120), 'quantity' => $line['quantity'] ?? null, 'rate_paisa' => $line['rate_paisa'] ?? null, 'amount_paisa' => $line['amount_paisa']];
            }

            self::discount($row, $source, $old, $new, $userId);
            RentalCharge::query()->withoutGlobalScope('business')->whereKey($old->modelKeys())->delete();
            // Their order on the page and in the bill is the order they came in.
            $at = now();

            foreach ($new as $i => $values) {
                (new RentalCharge)->forceFill($values + ['operation_id' => $row->getKey(), 'business_id' => $row->business_id, 'source' => $source, 'created_by' => $userId, 'created_at' => $at->copy()->addSeconds($i), 'updated_at' => $at])->save();
            }

            $row->unsetRelation('charges');
            $words = fn (iterable $all) => collect($all)->map(fn ($c) => __('rentals.kinds.'.$c['kind'], [], 'bn').' '.Money::toTaka((int) $c['amount_paisa']))->implode('; ');

            if ($words($old) !== $words($new)) {
                Audit::record('transport.rental.booking.charges', $row->operation, summary: __('rentals.audit.charges', ['code' => $row->code()], 'bn'), changes: ['charges' => [$words($old), $words($new)]], meta: ['source' => $source], business: (string) $row->business_id);
            }

            return $row;
        });
    }

    /** Never more than there is to pay; one that is new or higher within what the role of the person may give (M12.05). @param iterable<RentalCharge> $old @param list<array<string, mixed>> $new */
    private static function discount(Rental $row, string $source, iterable $old, array $new, ?string $userId): void
    {
        $off = fn (iterable $all) => (int) collect($all)->filter(fn ($c) => $c['kind'] === RentalCharge::DISCOUNT)->sum(fn ($c) => (int) $c['amount_paisa']);
        $kept = $row->charges()->where('source', '!=', $source)->get();
        $discount = $off($new) + $off($kept);
        $gross = (int) $row->rent_paisa + (int) collect($new)->sum('amount_paisa') + (int) $kept->sum('amount_paisa') - $discount;

        if ($discount > $gross) {
            throw new RentalException('discount_whole', ['amount' => Money::show($gross)], 'discount');
        }

        $limit = $off($new) > $off($old) ? DiscountLimits::limitFor(Business::query()->findOrFail($row->business_id), $userId) : null;

        if ($limit !== null && ! DiscountLimits::within($discount, $gross, $limit)) {
            throw new RentalException('discount_limit', ['limit' => Display::number(rtrim(rtrim(number_format($limit, 2, '.', ''), '0'), '.'))], 'discount');
        }
    }
}
