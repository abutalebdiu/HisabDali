<?php

namespace App\Modules\RentalHandovers\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Support\AssetCareException;
use App\Modules\AssetCare\Support\Readings;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Models\RentalHandoverPhoto;
use App\Modules\Rentals\Models\Rental;
use App\Modules\Rentals\Support\RentalException;
use App\Modules\Rentals\Support\Rentals;
use App\Modules\Rentals\Support\RentalWords;
use App\Modules\Vehicles\Support\VehiclePapers;
use App\Modules\Vehicles\Support\Vehicles;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M39.02 The only writer of rental_handovers: a vehicle is given to the
 * customer, taken back, or one of the two is undone.
 *
 *  - The booking is locked first (Rentals::lock), then the vehicle. The
 *    state of the booking is changed by Rentals only, the meter by Readings
 *    only.
 *  - The real time is kept, before or after the booked one.
 *  - The meter never shows less than it did before: neither less than at
 *    the readings of earlier days nor less than what was written that day.
 *  - A side is undone with a reason while there is no bill; the row stays.
 *
 * What the customer pays more for is Extras, the pictures are
 * HandoverPhotos. Added by hand (batch 24).
 */
final class Handovers
{
    /** Both sides as they stand. @return array{out: ?RentalHandover, back: ?RentalHandover} */
    public static function of(Rental $rental): array
    {
        $rows = self::rows($rental)->standing()->with(['photos', 'creator:id,name'])->get()->keyBy('side');

        return ['out' => $rows->get(RentalHandover::OUT), 'back' => $rows->get(RentalHandover::BACK)];
    }

    /** The one that was undone last, to start the form from: only one number was wrong as a rule. */
    public static function lastUndone(Rental $rental, string $side): ?RentalHandover
    {
        return self::rows($rental)->whereNotNull('undone_at')->where('side', $side)->with('photos')->orderByDesc('undone_at')->first();
    }

    /**
     * The things to ask for: when it is given the list of the business now,
     * when it comes back the list it was given with.
     *
     * @return list<array{key: string, label: ?string}>
     */
    public static function things(Business $business, string $side, ?RentalHandover $out): array
    {
        return $side === RentalHandover::BACK && $out !== null
            ? array_map(fn (array $t) => ['key' => (string) $t['key'], 'label' => $t['label'] ?? null], array_values((array) $out->things))
            : HandoverSettings::list($business);
    }

    /**
     * Papers of the vehicle that are over on a day, and those that end while
     * it is away.
     *
     * @return array{over: list<string>, ends: list<string>} document kinds
     */
    public static function papers(Rental $rental, Business $business, CarbonImmutable $at): array
    {
        $on = fn (CarbonImmutable $day) => collect(VehiclePapers::states($business, [$rental->asset], $day->setTimezone('Asia/Dhaka')->toDateString())[(string) $rental->asset_id] ?? [])->filter(fn (array $p) => $p['state'] === 'over')->keys()->all();
        $over = $on($at);

        return ['over' => $over, 'ends' => $rental->to_at->greaterThan($at) ? array_values(array_diff($on($rental->to_at), $over)) : []];
    }

    /**
     * Give the vehicle (side out) or take it back (side back). The same form
     * sent twice gives the row of the first time.
     *
     * @param  array{at: CarbonImmutable, km: ?float, no_meter: bool, fuel: ?int, things: array<string, array{state: ?string, note: ?string}>, marks: ?string, note: ?string, giver: string, taker: string, confirmed_name: ?string, papers_ok: bool, key: string, keep_photos: bool}  $data
     *
     * @throws HandoverException
     * @throws RentalException
     * @throws AssetCareException
     */
    public static function write(Rental $rental, string $side, array $data, string $userId): RentalHandover
    {
        return DB::transaction(function () use ($rental, $side, $data, $userId) {
            $rental = Rentals::lock($rental);
            $before = RentalHandover::query()->withoutGlobalScope('business')->where('business_id', $rental->business_id)->where('form_key', $data['key'])->first();

            if ($before !== null) {
                return $before;
            }

            $business = Business::query()->findOrFail($rental->business_id);
            $asset = Asset::query()->withoutGlobalScope('business')->findOrFail($rental->asset_id);
            $rental->setRelation('asset', $asset);
            $out = $side === RentalHandover::BACK ? self::rows($rental)->standing()->where('side', RentalHandover::OUT)->first() : null;
            $at = $data['at']->utc()->startOfMinute();
            self::mustFit($rental, $side, $out, $at);

            $over = $side === RentalHandover::OUT ? self::papers($rental, $business, $at)['over'] : [];

            if ($over !== [] && ! $data['papers_ok']) {
                throw new HandoverException('papers', [], 'papers_ok');
            }

            $things = self::checked(self::things($business, $side, $out), $data['things']);

            // The way of the booking first: it locks the vehicle and says when it is out with somebody else.
            $side === RentalHandover::OUT ? Rentals::out($rental, $at, $userId) : Rentals::back($rental, $at, $userId);
            [$reading, $total] = self::meter($asset, $data['no_meter'] ? null : $data['km'], $at, $out, $userId);

            $row = new RentalHandover;
            $row->forceFill([
                'operation_id' => $rental->getKey(), 'business_id' => $rental->business_id, 'asset_id' => $asset->getKey(), 'side' => $side, 'at' => $at,
                'km' => $reading?->value, 'km_total' => $total, 'asset_reading_id' => $reading?->getKey(), 'fuel' => $data['fuel'], 'things' => $things, 'marks' => $data['marks'], 'note' => $data['note'],
                'giver' => $data['giver'], 'taker' => $data['taker'], 'confirmed_name' => $data['confirmed_name'], 'papers_over' => $over, 'form_key' => $data['key'], 'created_by' => $userId,
            ])->save();

            if ($data['keep_photos'] && ($undone = self::lastUndone($rental, $side)) !== null) {
                RentalHandoverPhoto::query()->withoutGlobalScope('business')->where('rental_handover_id', $undone->getKey())->update(['rental_handover_id' => $row->getKey()]);
            }

            Audit::record('transport.rental.handover.'.$side, $row, summary: __('rental_handovers.audit.'.$side, ['code' => $rental->operation->code, 'asset' => Vehicles::label($asset)], 'bn'),
                meta: array_filter(['at' => $at->toIso8601String(), 'km' => $row->km, 'fuel' => $row->fuel, 'papers_over' => $over], fn ($v) => $v !== null && $v !== []), business: (string) $rental->business_id);

            return $row;
        });
    }

    /**
     * It did not happen, or something in it is wrong: the booking is where
     * it was before. The way out can only be undone after the way back.
     *
     * @throws HandoverException undone_already, billed, back_first
     * @throws RentalException
     */
    public static function undo(RentalHandover $handover, string $reason, string $userId): void
    {
        DB::transaction(function () use ($handover, $reason, $userId) {
            $rental = Rentals::lock($handover->rental);
            $row = RentalHandover::query()->withoutGlobalScope('business')->whereKey($handover->getKey())->lockForUpdate()->firstOrFail();

            if ($row->undone_at !== null) {
                throw new HandoverException('undone_already');
            }
            if ($rental->invoice_voucher_id !== null) {
                throw new HandoverException('billed');
            }
            if ($row->side === RentalHandover::OUT && self::rows($rental)->standing()->where('side', RentalHandover::BACK)->exists()) {
                throw new HandoverException('back_first');
            }

            $row->side === RentalHandover::BACK ? Rentals::undoBack($rental, $userId) : Rentals::undoOut($rental, $userId);

            if ($row->reading !== null && $row->reading->cancelled_at === null) {
                Readings::cancel($row->reading->load('asset'), $reason, $userId);
            }

            $row->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => mb_substr($reason, 0, 200)])->save();
            $handover->setRawAttributes($row->getAttributes(), true);
            Audit::record('transport.rental.handover.undone', $row, summary: __('rental_handovers.audit.undone_'.$row->side, ['code' => $rental->operation->code], 'bn'), meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /** Km it ran while it was away; null when one side has none. */
    public static function ran(?RentalHandover $out, ?RentalHandover $back): ?float
    {
        return $out?->km_total === null || $back?->km_total === null ? null : max(0.0, round($back->km_total - $out->km_total, 1));
    }

    // -------------------------------------------------------------- inside

    /** @throws HandoverException */
    private static function mustFit(Rental $rental, string $side, ?RentalHandover $out, CarbonImmutable $at): void
    {
        $wanted = $side === RentalHandover::OUT ? Rental::PLANNED : Rental::ACTIVE;

        if ($rental->state !== $wanted) {
            throw new HandoverException($side === RentalHandover::OUT ? 'not_planned' : 'not_out');
        }
        if ($at->greaterThan(CarbonImmutable::now()->addMinutes((int) HandoverSettings::get('ahead_minutes')))) {
            throw new HandoverException('future', [], 'at');
        }
        if ($side === RentalHandover::OUT && $at->lessThan(CarbonImmutable::now()->subDays((int) HandoverSettings::get('back_days')))) {
            throw new HandoverException('too_old', ['days' => Display::number((int) HandoverSettings::get('back_days'))], 'at');
        }
        if ($side === RentalHandover::BACK && $at->lessThan($out?->at ?? $rental->out_at)) {
            throw new HandoverException('before_out', ['time' => RentalWords::time($out?->at ?? $rental->out_at)], 'at');
        }

        // Written later: on that day it may still have been with the customer before.
        $busy = $side === RentalHandover::OUT ? Rental::query()->withoutGlobalScope('business')->where('asset_id', $rental->asset_id)->whereKeyNot($rental->getKey())->where('out_at', '<=', $at)->where('back_at', '>', $at)->orderByDesc('back_at')->first() : null;

        if ($busy !== null) {
            throw new HandoverException('was_out', ['time' => RentalWords::time($busy->back_at)], 'at');
        }
    }

    /**
     * Every thing of the list with how it is; what the form sent beside it is left out.
     *
     * @param  list<array{key: string, label: ?string}>  $list
     * @param  array<string, array{state: ?string, note: ?string}>  $typed
     * @return list<array{key: string, label: ?string, state: string, note: ?string}>
     *
     * @throws HandoverException thing
     */
    private static function checked(array $list, array $typed): array
    {
        $out = [];

        foreach ($list as $thing) {
            $state = $typed[$thing['key']]['state'] ?? null;

            if (! in_array($state, RentalHandover::STATES, true)) {
                throw new HandoverException('thing', ['thing' => HandoverWords::thing($thing)], 'things.'.$thing['key']);
            }

            $note = trim((string) ($typed[$thing['key']]['note'] ?? ''));
            $out[] = $thing + ['state' => $state, 'note' => $note === '' ? null : mb_substr($note, 0, 120)];
        }

        return $out;
    }

    /**
     * Writes the meter. Readings compares with the days before and after;
     * of the same day it does not know the order, this does.
     *
     * @return array{0: ?AssetReading, 1: ?float}
     *
     * @throws HandoverException km_lower, km_higher
     * @throws AssetCareException
     */
    private static function meter(Asset $asset, ?float $km, CarbonImmutable $at, ?RentalHandover $out, string $userId): array
    {
        if ($km === null) {
            return [null, null];
        }

        $day = $at->setTimezone('Asia/Dhaka')->toDateString();
        Readings::lock($asset);
        $total = Readings::totalOn($asset, AssetReading::KM, $day, $km);
        $other = fn (string $when) => RentalHandover::query()->withoutGlobalScope('business')->standing()->where('asset_id', $asset->getKey())->whereNotNull('km_total')->whereRaw("(at at time zone 'Asia/Dhaka')::date = ?", [$day])->where('at', $when, $at);
        // What was written that day before this moment, and the other handovers by their own time.
        $written = AssetReading::query()->withoutGlobalScope('business')->standing()->where('asset_id', $asset->getKey())->where('kind', AssetReading::KM)->where('read_on', $day)->where('created_at', '<', $at->addMinute())
            ->whereNotIn('id', RentalHandover::query()->withoutGlobalScope('business')->where('asset_id', $asset->getKey())->whereNotNull('asset_reading_id')->select('asset_reading_id'))->max('total');
        $least = max((float) ($out?->km_total ?? 0), (float) ($other('<=')->max('km_total') ?? 0), (float) ($written ?? 0));
        $most = $other('>')->min('km_total');
        $shown = fn (float $t) => ['km' => Display::quantity(max(0, round($t - ($total - $km), 1)))];

        if ($total < $least - 0.01) {
            throw new HandoverException('km_lower', $shown($least), 'km');
        }
        if ($most !== null && $total > (float) $most + 0.01) {
            throw new HandoverException('km_higher', $shown((float) $most), 'km');
        }

        $reading = Readings::write($asset, AssetReading::KM, $day, $km, $userId, 'holder', field: 'km');

        return [$reading, $reading->total];
    }

    /** @return Builder<RentalHandover> */
    private static function rows(Rental $rental): Builder
    {
        return RentalHandover::query()->withoutGlobalScope('business')->where('operation_id', $rental->getKey());
    }
}
