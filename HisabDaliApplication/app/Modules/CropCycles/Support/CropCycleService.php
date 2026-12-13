<?php

namespace App\Modules\CropCycles\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Crop;
use App\Models\CropVariety;
use App\Models\Operation;
use App\Modules\Assets\Support\AreaUnits;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\OperationSettings;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M06.01 Crop cycle rules on top of the operation service (SRS R1 Part 3b
 * M06.01). Added by hand.
 *
 *  - name template "{crop} {season} {year} – {plot}", filled once, never over
 *    a name the person typed (BR-M06.01-01);
 *  - season suggestion and crop year (BR-M06.01-02, CropSeasons);
 *  - area in শতাংশ through the area conversion of M05.02 (Agent B's
 *    AreaUnits): above the plot refused (MSG-M06.01-02); overlapping open
 *    cycles over the plot only warn (MSG-M06.01-03) and write the audit
 *    event area_overlap_saved; same plot and season warns (MSG-M06.01-04);
 *  - a borga plot copies the landlord and share to the cycle (MSG-M06.01-06);
 *  - the crop list chosen on the form is applied in the same transaction
 *    (FR-M06.04-04).
 *
 * Fields with their own columns are mirrored into attributes under the
 * SRS field keys (season, area_used_value, area_used_unit, area_used_dec,
 * crop_year, share_pct, share_applies_to) so the API and the phone read one
 * shape.
 */
final class CropCycleService
{
    public const TYPE = Operation::CROP_CYCLE;

    /** Attribute keys the form handles itself (not drawn by CustomFields). */
    public const OWN_KEYS = ['season', 'area_used_value', 'area_used_unit', 'area_used_dec', 'crop_year', 'share_pct', 'share_applies_to'];

    /**
     * Create or update a cycle. Warnings must be checked (and confirmed)
     * before; refusals throw OperationException.
     *
     * @param  array<string, mixed>  $data  asset_id, crop_id, crop_variety_id, season_key, planned_start_on, planned_end_on, title, area_value, area_unit, planned_qty, planned_qty_unit, planned_amount_paisa, party_id, share_pct, share_applies_to, attributes
     * @param  list<string>|null  $templateLineIds  crop list lines to apply on create (null = none)
     */
    public static function save(Business $business, array $data, ?Operation $cycle = null, ?string $userId = null, ?string $templateId = null, ?array $templateLineIds = null): Operation
    {
        $plot = self::plot($business, (string) $data['asset_id']);
        $areaDec = self::checkArea($business, $plot, $data['area_value'] ?? null, $data['area_unit'] ?? null, (string) $data['planned_start_on']);
        $season = (string) $data['season_key'];
        $year = CropSeasons::cropYear($season, (string) $data['planned_start_on']);
        $title = trim((string) ($data['title'] ?? ''));

        if ($title === '') {
            $title = self::defaultName($data['crop_id'] ?? null, $data['crop_variety_id'] ?? null, $season, $year, $plot);
        }

        $attributes = (array) ($data['attributes'] ?? []);
        $attributes['season'] = $season;
        $attributes['crop_year'] = $year;
        $attributes['area_used_value'] = $data['area_value'] !== null && $data['area_value'] !== '' ? (float) $data['area_value'] : null;
        $attributes['area_used_unit'] = $data['area_unit'] ?? null;
        $attributes['area_used_dec'] = $areaDec;
        $attributes['share_pct'] = isset($data['party_id']) && $data['party_id'] && isset($data['share_pct']) && $data['share_pct'] !== '' ? round((float) $data['share_pct'], 2) : null;
        $attributes['share_applies_to'] = isset($data['party_id']) && $data['party_id'] ? ($data['share_applies_to'] ?? null) : null;
        $attributes = array_filter($attributes, fn ($v) => $v !== null && $v !== '');
        ksort($attributes);

        $columns = [
            'title' => mb_substr($title, 0, 120),
            'asset_id' => $plot->getKey(),
            'party_id' => $data['party_id'] ?? null,
            'crop_id' => $data['crop_id'] ?? null,
            'crop_variety_id' => $data['crop_variety_id'] ?? null,
            'season_key' => $season,
            'season_id' => CropSeasons::seasonId($season),
            'crop_year' => $year,
            'planned_end_on' => $data['planned_end_on'] ?? null,
            'area_value' => $data['area_value'] ?? null,
            'area_unit' => $data['area_unit'] ?? null,
            'area_dec' => $areaDec,
            'planned_qty' => $data['planned_qty'] ?? null,
            'planned_qty_unit' => $data['planned_qty_unit'] ?? null,
            'planned_amount_paisa' => $data['planned_amount_paisa'] ?? null,
            'attributes' => $attributes,
        ];

        return DB::transaction(function () use ($business, $cycle, $columns, $data, $userId, $templateId, $templateLineIds) {
            $overlap = self::overlap($business, $columns['asset_id'], (string) $data['planned_start_on'], $columns['planned_end_on'], $columns['area_dec'], $cycle?->getKey());

            if ($cycle === null) {
                $cycle = Operations::create($business, self::TYPE, $columns + ['planned_start_on' => $data['planned_start_on']], $userId, $data['client_uuid'] ?? null);

                if ($templateId) {
                    $template = CropCalendar::visibleTemplate($business, $templateId);

                    if ($template) {
                        CropCalendar::apply($cycle, $template, $templateLineIds);
                    }
                }
            } else {
                $oldPlanned = $cycle->planned_start_on?->toDateString();
                $cycle->fill($columns);
                $cycle->version = (int) $cycle->version + 1;
                $cycle->save();

                if ($oldPlanned !== (string) $data['planned_start_on']) {
                    Operations::movePlannedStart($cycle, (string) $data['planned_start_on']);
                    CropCalendar::reanchor($cycle);
                }
            }

            if ($overlap !== null && $overlap['over']) {
                Audit::record(
                    'agri.crop_cycle.cycle.area_overlap_saved',
                    $cycle,
                    $cycle->optionLabel(),
                    [],
                    ['with' => $overlap['codes'], 'total_dec' => $overlap['total'], 'plot_dec' => $overlap['plot']],
                    $business,
                );
            }

            return $cycle;
        });
    }

    /** The cycle's plot: an active land asset of the business (MSG-M06.01-01 when there is none). */
    public static function plot(Business $business, string $assetId): Asset
    {
        $plot = Asset::withoutGlobalScopes()->where('business_id', $business->getKey())
            ->whereKey($assetId)->where('asset_type', 'land')->first();

        if (! $plot) {
            throw new OperationException('crop_cycles.msg.no_plot', [], 'asset_id');
        }

        return $plot;
    }

    /** Active land plots of the business: id => "PL-001 উত্তরের জমি". @return array<string, string> */
    public static function plotOptions(Business $business, ?string $keep = null): array
    {
        return Asset::withoutGlobalScopes()->where('business_id', $business->getKey())
            ->where('asset_type', 'land')
            ->where(fn ($q) => $q->where('status', Asset::ACTIVE)->when($keep, fn ($k) => $k->orWhere('id', $keep)))
            ->orderBy('code')->get()
            ->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => $a->label()])->all();
    }

    /** শতাংশ of an area in a unit, or null when the unit has no value (OI-05). */
    public static function toDecimal(Business $business, mixed $value, ?string $unit, ?string $date = null): ?float
    {
        if ($value === null || $value === '' || ! $unit) {
            return null;
        }

        $factor = AreaUnits::factor($unit, $business, $date);

        return $factor === null ? null : AreaUnits::toDecimal((float) $value, $factor);
    }

    /**
     * BR-M06.01-03 (1): a cycle may not use more than its plot. Returns the
     * area in শতাংশ (null when unknown). Both in no-value units → compared
     * only when the units are the same.
     */
    public static function checkArea(Business $business, Asset $plot, mixed $value, ?string $unit, string $date): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $dec = self::toDecimal($business, $value, $unit, $date);
        $plotDec = $plot->area_dec !== null ? (float) $plot->area_dec : null;

        $over = match (true) {
            $dec !== null && $plotDec !== null => $dec > $plotDec + 0.00005,
            $unit !== null && $unit === $plot->area_unit && $plot->area_value !== null => (float) $value > (float) $plot->area_value + 0.00005,
            default => false,
        };

        if ($over) {
            throw new OperationException('crop_cycles.msg.area_over_plot', [
                'area' => self::areaText($business, $dec, $value, $unit),
                'plot_area' => self::areaText($business, $plotDec, $plot->area_value, $plot->area_unit),
            ], 'area_value');
        }

        return $dec;
    }

    /**
     * BR-M06.01-03 (2): other open cycles on the plot whose dates overlap.
     * null when none; else names, codes, the total in শতাংশ and whether it is
     * over the plot (only then does the form warn, MSG-M06.01-03).
     *
     * @return array{names: string, codes: list<string>, total: ?float, plot: ?float, over: bool}|null
     */
    public static function overlap(Business $business, string $plotId, string $start, ?string $end, ?float $areaDec, ?string $exceptId = null): ?array
    {
        $today = OperationSettings::today();
        $others = Operation::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())
            ->where('operation_type', self::TYPE)
            ->where('asset_id', $plotId)
            ->whereIn('status', ['planned', 'active', 'harvesting'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->get()
            ->filter(function (Operation $o) use ($start, $end, $today) {
                $oStart = ($o->starts_on ?? $o->planned_start_on)?->toDateString();
                $oEnd = $o->planned_end_on?->toDateString();

                if ($oEnd !== null && $oEnd < $today) {
                    $oEnd = $today;
                }

                return ($oEnd === null || $start <= $oEnd) && ($end === null || $oStart === null || $oStart <= $end);
            });

        if ($others->isEmpty()) {
            return null;
        }

        $plot = Asset::withoutGlobalScopes()->find($plotId);
        $plotDec = $plot?->area_dec !== null ? (float) $plot->area_dec : null;
        $known = $areaDec !== null && $others->every(fn (Operation $o) => $o->area_dec !== null);
        $total = $known ? round($areaDec + (float) $others->sum(fn (Operation $o) => (float) $o->area_dec), 4) : null;

        return [
            'names' => $others->map(fn (Operation $o) => '"'.$o->title.'"')->join(', '),
            'codes' => $others->pluck('code')->all(),
            'total' => $total,
            'plot' => $plotDec,
            'over' => $total !== null && $plotDec !== null && $total > $plotDec + 0.00005,
        ];
    }

    /**
     * Warnings the person confirms before saving: area overlap
     * (MSG-M06.01-03) and same plot and season (MSG-M06.01-04).
     *
     * @return list<string>
     */
    public static function warnings(Business $business, array $data, ?Operation $cycle = null): array
    {
        $out = [];

        try {
            $plot = self::plot($business, (string) $data['asset_id']);
        } catch (OperationException) {
            return [];
        }

        $dec = self::toDecimal($business, $data['area_value'] ?? null, $data['area_unit'] ?? null, (string) $data['planned_start_on']);
        $overlap = self::overlap($business, $plot->getKey(), (string) $data['planned_start_on'], $data['planned_end_on'] ?? null, $dec, $cycle?->getKey());

        if ($overlap && $overlap['over']) {
            $out[] = (string) __('crop_cycles.msg.area_overlap', [
                'names' => $overlap['names'],
                'total' => AreaUnits::show($overlap['total'], $business),
                'plot_area' => AreaUnits::show($overlap['plot'], $business),
            ]);
        }

        $year = CropSeasons::cropYear((string) $data['season_key'], (string) $data['planned_start_on']);
        $same = Operation::withoutGlobalScope('business')
            ->where('business_id', $business->getKey())
            ->where('operation_type', self::TYPE)
            ->where('asset_id', $plot->getKey())
            ->where('season_key', $data['season_key'])
            ->where('crop_year', $year)
            ->whereNotIn('status', ['abandoned'])
            ->when($cycle, fn ($q) => $q->whereKeyNot($cycle->getKey()))
            ->first();

        if ($same && ! ($overlap && $overlap['over'])) {
            $out[] = (string) __('crop_cycles.msg.same_season', ['name' => $same->title]);
        }

        return $out;
    }

    /**
     * Borga terms of a plot to copy to a new cycle (MSG-M06.01-06): the
     * landlord and the share kept on the plot by M05.02 (ownership borga,
     * owner_party_id, attributes.share_pct).
     *
     * @return array{party_id: string, landlord: string, share_pct: ?float, share_applies_to: ?string}|null
     */
    public static function borgaTerms(Asset $plot): ?array
    {
        if ($plot->ownership !== 'borga' || ! $plot->owner_party_id) {
            return null;
        }

        $pct = $plot->typeAttribute('share_pct');

        return [
            'party_id' => (string) $plot->owner_party_id,
            'landlord' => (string) ($plot->ownerParty()->withoutGlobalScopes()->value('name') ?? ''),
            'share_pct' => $pct !== null && $pct !== '' ? (float) $pct : null,
            'share_applies_to' => $plot->typeAttribute('share_applies_to'),
        ];
    }

    /** "আলু রবি ২০২৬–২৭ – পুকুর পাড়ের জমি" (BR-M06.01-01). */
    public static function defaultName(?string $cropId, ?string $varietyId, string $season, int $year, Asset $plot): string
    {
        $crop = $cropId ? Crop::query()->find($cropId) : null;
        $variety = $varietyId ? CropVariety::query()->find($varietyId) : null;
        $cropName = $crop?->label() ?? ($variety?->label() ?? '');
        $template = (string) OperationSettings::get('crop_cycle.name_template');

        $name = strtr($template, [
            '{crop}' => $cropName,
            '{season}' => CropSeasons::label($season, $crop?->key),
            '{year}' => CropSeasons::yearLabel($year),
            '{plot}' => (string) $plot->name,
        ]);

        return trim(preg_replace('/\s+/u', ' ', $name), " –-");
    }

    /** Text of an area for messages: "৪০ শতাংশ", or the typed value and unit when it has no শতাংশ value. */
    public static function areaText(Business $business, ?float $dec, mixed $value, ?string $unit): string
    {
        if ($dec !== null) {
            return AreaUnits::show($dec, $business);
        }

        return $value !== null ? Display::quantity((float) $value).' '.($unit ? AreaUnits::name($unit) : '') : '—';
    }

    /** Planned start the form opens with: today. */
    public static function defaultStart(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }
}
