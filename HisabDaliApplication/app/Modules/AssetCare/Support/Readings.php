<?php

namespace App\Modules\AssetCare\Support;

use App\Models\Asset;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetServiceLog;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * M33.03 The only writer of asset_readings (km or hours of an asset).
 *
 *  - A meter does not go backwards: a reading is not less than the one before
 *    it and not more than the one after it. A wrong one is taken away with a
 *    reason; when the meter itself was changed that is said with a reason,
 *    and what the old one had run is carried on.
 *  - Every write holds the row of the asset, so two people cannot pass each
 *    other.
 *
 * Added by hand (batch 21).
 */
final class Readings
{
    /**
     * @param  string  $source  hand, service or holder; the last two may be written after a later one of the same day
     *
     * @throws AssetCareException reading_lower, reading_higher, reading_too_fast, new_meter_last, new_meter_first
     */
    public static function write(Asset $asset, string $kind, string $day, float $value, ?string $userId, string $source = 'hand', bool $newMeter = false, ?string $reason = null, string $field = 'value'): AssetReading
    {
        return DB::transaction(function () use ($asset, $kind, $day, $value, $userId, $source, $newMeter, $reason, $field) {
            self::lock($asset);
            $value = round($value, 1);
            $until = self::rows($asset, $kind)->where('read_on', '<=', $day)->orderByDesc('read_on')->orderByDesc('total')->first();
            $after = self::rows($asset, $kind)->where('read_on', '>', $day)->orderBy('read_on')->orderBy('total')->first();

            if ($newMeter) {
                if ($after !== null) {
                    throw new AssetCareException('new_meter_last', ['day' => Display::date($after->read_on)], 'new_meter');
                }
                if ($until === null) {
                    throw new AssetCareException('new_meter_first', [], 'new_meter');
                }

                $carried = (float) $until->total;
            } else {
                $carried = (float) ($until?->carried ?? ($after?->new_meter ? 0 : $after?->carried) ?? 0);
                // Of the same day only the form asks for the order; a service at noon may be written in the evening.
                $floor = $source === 'hand' ? $until : self::rows($asset, $kind)->where('read_on', '<', $day)->orderByDesc('read_on')->orderByDesc('total')->first();
                self::fits($value + $carried, $floor, $after, $day, $kind, $field);
            }

            $row = new AssetReading;
            $row->forceFill([
                'business_id' => $asset->business_id, 'asset_id' => $asset->getKey(), 'kind' => $kind, 'read_on' => $day, 'value' => $value, 'carried' => $carried, 'total' => round($value + $carried, 1),
                'new_meter' => $newMeter, 'reason' => $newMeter ? $reason : null, 'source' => $source, 'created_by' => $userId,
            ])->save();

            if ($source === 'hand') {
                Audit::record('core.asset.reading.created', $row, summary: __('asset_care.audit.reading', ['asset' => $asset->label(), 'value' => $row->value.' '.$kind], 'bn'),
                    meta: array_filter(['day' => $day, 'new_meter' => $newMeter, 'reason' => $reason]), business: (string) $asset->business_id);
            }

            return $row;
        });
    }

    /**
     * Take a wrong reading away; the row stays with who and why.
     *
     * @throws AssetCareException reading_gone, reading_of_service, reading_has_later
     */
    public static function cancel(AssetReading $reading, string $reason, ?string $userId, bool $withService = false): void
    {
        DB::transaction(function () use ($reading, $reason, $userId, $withService) {
            self::lock($reading->asset);
            $row = AssetReading::withoutGlobalScope('business')->whereKey($reading->getKey())->lockForUpdate()->firstOrFail();

            if ($row->cancelled_at !== null) {
                throw new AssetCareException('reading_gone', [], 'reading');
            }
            if (! $withService && AssetServiceLog::withoutGlobalScope('business')->standing()->where('asset_reading_id', $row->getKey())->exists()) {
                throw new AssetCareException('reading_of_service', [], 'reading');
            }
            if ($row->new_meter && self::rows($reading->asset, $row->kind)->whereKeyNot($row->getKey())->where('carried', $row->carried)->exists()) {
                throw new AssetCareException('reading_has_later', [], 'reading');
            }

            $row->forceFill(['cancelled_at' => now(), 'cancelled_by' => $userId, 'cancel_reason' => mb_substr($reason, 0, 200)])->save();
            Audit::record('core.asset.reading.cancelled', $row, summary: __('asset_care.audit.reading_cancelled', ['asset' => $reading->asset->label(), 'value' => $row->value.' '.$row->kind], 'bn'),
                meta: ['reason' => $reason], business: (string) $row->business_id);
        });
    }

    /**
     * What the total was when the meter showed this value on this day (the
     * start of a plan; nothing is written).
     */
    public static function totalOn(Asset $asset, string $kind, string $day, float $value): float
    {
        $row = self::rows($asset, $kind)->where('read_on', '<=', $day)->orderByDesc('read_on')->orderByDesc('total')->first()
            ?? self::rows($asset, $kind)->orderBy('read_on')->orderBy('total')->first();

        return round($value + (float) ($row?->carried ?? 0), 1);
    }

    /**
     * The meters of many assets at once: the newest reading and the average
     * use of a day (null while the readings span too few days).
     *
     * @param  list<string>  $assetIds
     * @return array<string, array<string, array{on: string, value: float, carried: float, total: float, a_day: ?float}>> asset id => kind => meter
     */
    public static function meters(array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }

        $since = CarbonImmutable::parse(AssetCareSettings::today())->subDays((int) AssetCareSettings::get('average_days'))->toDateString();
        $newest = DB::table('asset_readings')->whereIn('asset_id', $assetIds)->whereNull('cancelled_at')
            ->selectRaw('distinct on (asset_id, kind) asset_id, kind, read_on, value, carried, total')
            ->orderBy('asset_id')->orderBy('kind')->orderByDesc('read_on')->orderByDesc('total')->get();
        $first = DB::table('asset_readings')->whereIn('asset_id', $assetIds)->whereNull('cancelled_at')->groupBy('asset_id', 'kind')
            ->selectRaw('asset_id, kind, min(read_on) as all_on, min(total) as all_total, min(read_on) filter (where read_on >= ?) as near_on, min(total) filter (where read_on >= ?) as near_total', [$since, $since])
            ->get()->keyBy(fn (object $r) => $r->asset_id.'|'.$r->kind);
        $out = [];

        foreach ($newest as $row) {
            $f = $first[$row->asset_id.'|'.$row->kind];
            $a = self::average((string) $row->read_on, (float) $row->total, $f->near_on, $f->near_total) ?? self::average((string) $row->read_on, (float) $row->total, $f->all_on, $f->all_total);
            $out[(string) $row->asset_id][(string) $row->kind] = ['on' => substr((string) $row->read_on, 0, 10), 'value' => (float) $row->value, 'carried' => (float) $row->carried, 'total' => (float) $row->total, 'a_day' => $a];
        }

        return $out;
    }

    /** @return array<string, array{on: string, value: float, carried: float, total: float, a_day: ?float}> kind => meter */
    public static function of(Asset $asset): array
    {
        return self::meters([(string) $asset->getKey()])[(string) $asset->getKey()] ?? [];
    }

    /** Hold the asset; every change of its readings, services and holders goes through here first. */
    public static function lock(Asset $asset): Asset
    {
        return Asset::withoutGlobalScope('business')->whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
    }

    /** @return Builder<AssetReading> */
    private static function rows(Asset $asset, string $kind): Builder
    {
        return AssetReading::withoutGlobalScope('business')->standing()->where('asset_id', $asset->getKey())->where('kind', $kind);
    }

    private static function average(string $on, float $total, ?string $from, mixed $fromTotal): ?float
    {
        if ($from === null) {
            return null;
        }

        $days = (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($on));

        return $days < max(1, (int) AssetCareSettings::get('average_least_days')) || $total <= (float) $fromTotal ? null : ($total - (float) $fromTotal) / $days;
    }

    private static function fits(float $total, ?AssetReading $floor, ?AssetReading $after, string $day, string $kind, string $field): void
    {
        $told = fn (AssetReading $r) => ['value' => Display::quantity($r->value), 'unit' => __('asset_care.kinds.'.$kind), 'day' => Display::date($r->read_on)];

        if ($floor !== null && $total < round((float) $floor->total, 1) - 0.01) {
            throw new AssetCareException('reading_lower', $told($floor), $field);
        }
        if ($after !== null && $total > round($after->new_meter ? (float) $after->carried : (float) $after->total, 1) + 0.01) {
            throw new AssetCareException('reading_higher', $told($after), $field);
        }

        $most = (float) (((array) AssetCareSettings::get('most_a_day'))[$kind] ?? 0);

        if ($floor !== null && $most > 0) {
            $days = 1 + (int) CarbonImmutable::parse($floor->read_on->toDateString())->diffInDays(CarbonImmutable::parse($day));

            if ($total - (float) $floor->total > $days * $most) {
                throw new AssetCareException('reading_too_fast', $told($floor), $field);
            }
        }
    }
}
