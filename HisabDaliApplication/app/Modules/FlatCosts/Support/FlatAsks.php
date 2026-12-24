<?php

namespace App\Modules\FlatCosts\Support;

use App\Models\Business;
use App\Models\Schedule;
use App\Modules\CommunityWorks\Models\CommunityWork;
use App\Modules\CommunityWorks\Support\Works;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatCharges\Support\Levies;
use App\Modules\FlatCosts\Models\FlatAsk;
use App\Modules\FlatCosts\Models\FlatMeterDue;
use App\Modules\Flats\Models\Flat;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\Flats;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Support\Funds;
use App\Modules\Ledger\Support\Money;
use App\Modules\Meters\Models\MeterReading;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.03, M50.04 Money asked from the flats: for a big repair from all of
 * them in one press, and what the sub-meter of a flat used from that flat.
 * Both become single dues of FlatCharges (Charges::extra), where they are
 * paid, let off or taken back. The only writer of flat_asks and
 * flat_meter_dues. Added by hand (batch 31).
 */
final class FlatAsks
{
    public const WAYS = ['equal', 'size'];

    /** Readings of the last days that may still be asked for. */
    public const METER_DAYS = 100;

    /**
     * A sum laid on the flats, each part up to the next whole taka, so what
     * comes together is never too little.
     *
     * @param  Collection<int, Flat>  $flats
     * @return array<string, int> flat id => paisa
     *
     * @throws FlatException no_size
     */
    public static function split(int $paisa, Collection $flats, string $way): array
    {
        if ($way === 'size') {
            $without = $flats->filter(fn (Flat $f) => ! $f->sq_ft);
            $without->isEmpty() || throw self::no('no_size', ['flats' => $without->take(8)->map(fn (Flat $f) => $f->label())->join(', ')], 'way');
        }

        $all = $way === 'size' ? (int) $flats->sum('sq_ft') : $flats->count();

        return $flats->mapWithKeys(fn (Flat $f) => [(string) $f->getKey() => (int) (intdiv($paisa * ($way === 'size' ? $f->sq_ft : 1) + $all * 100 - 1, $all * 100) * 100)])->all();
    }

    /**
     * What every flat would be asked for, before it is written.
     *
     * @param  array<string, mixed>  $data  paisa (all flats together), way, leave_out (list of flat ids), work_id, fund_id
     * @return array{rows: list<array{flat: Flat, paisa: int}>, sum: int}
     *
     * @throws FlatException nobody, no_size, work, fund, too_much
     */
    public static function plan(Business $business, array $data): array
    {
        filled($data['work_id'] ?? null) && ! Works::takes($business, Works::BUILDING, (string) $data['work_id']) && throw self::no('work', [], 'work_id');
        filled($data['fund_id'] ?? null) && Funds::active($business)->firstWhere('id', $data['fund_id']) === null && throw self::no('fund', [], 'fund_id');
        $out = array_map(strtolower(...), array_map(strval(...), (array) ($data['leave_out'] ?? [])));
        $flats = Flats::active($business)->reject(fn (Flat $f) => in_array((string) $f->getKey(), $out, true))->values();
        $flats->isEmpty() && throw self::no('nobody', [], 'leave_out');
        $most = (int) FlatSettings::get('money_max') * 100;
        // Before it is split: a huge sum times the size is no whole number any more.
        $parts = (int) $data['paisa'] > $most * $flats->count() ? [$most + 1] : self::split((int) $data['paisa'], $flats, (string) $data['way']);
        max($parts) > $most && throw self::no('too_much', ['sum' => Money::show($most)], 'amount');

        return ['rows' => $flats->map(fn (Flat $f) => ['flat' => $f, 'paisa' => $parts[(string) $f->getKey()]])->all(), 'sum' => (int) array_sum($parts)];
    }

    /** @param array<string, mixed> $data as plan(), and title, day, form_key @throws FlatException */
    public static function ask(Business $business, array $data, string $userId): FlatAsk
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            self::lock($business);

            $id = strtolower((string) $data['form_key']);

            if (($old = FlatAsk::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('levy_id', $id)->first()) !== null) {
                return $old;
            }

            $plan = self::plan($business, $data);
            $sums = collect($plan['rows'])->mapWithKeys(fn (array $r) => [(string) $r['flat']->getKey() => $r['paisa']])->all();
            Charges::extra($business, array_column($plan['rows'], 'flat'), $sums, (string) $data['day'], (string) $data['title'], filled($data['fund_id'] ?? null) ? (string) $data['fund_id'] : null, $userId, $id);
            $row = (new FlatAsk)->forceFill(['business_id' => $business->getKey(), 'operation_id' => $data['work_id'] ?? null ?: null, 'title' => $data['title'], 'way' => $data['way'], 'levy_id' => $id, 'created_by' => $userId]);
            $row->save();
            Audit::record('community.building.cost.asked', $row, summary: __('flat_costs.audit.asked', ['title' => $row->title, 'n' => Display::number(count($plan['rows']))], 'bn'), meta: ['taka' => Money::toTaka($plan['sum']), 'flats' => count($plan['rows']), 'way' => $row->way, 'day' => $data['day']], business: $business);

            return $row;
        });
    }

    /** What was asked for a work and what came of it, without what was taken back since; as Levies::all gives it. @return Collection<int, object> */
    public static function ofWork(CommunityWork $work): Collection
    {
        $ids = FlatAsk::query()->withoutGlobalScope('business')->where('business_id', $work->business_id)->where('operation_id', $work->getKey())->pluck('levy_id')->all();

        return $ids === [] ? collect() : Levies::all(Business::query()->findOrFail($work->business_id))->filter(fn (object $l) => in_array($l->id, $ids, true))->values();
    }

    // ------------------------------------------------------------------ meters

    /**
     * Readings of sub-meters of the last months that no flat was asked for yet, the newest first.
     *
     * @return Collection<int, object{reading: MeterReading, flat_id: ?string}> flat_id: the flat this meter was for last time
     */
    public static function readings(Business $business): Collection
    {
        $rows = MeterReading::query()->withoutGlobalScope('business')->where('meter_readings.business_id', $business->getKey())->where('entry_kind', MeterReading::READING)
            ->where('reading_on', '>=', now('Asia/Dhaka')->subDays(self::METER_DAYS)->toDateString())->where('units_used', '>', 0)->whereHas('meter', fn ($m) => $m->withoutGlobalScope('business')->whereNotNull('parent_meter_id'))
            ->whereNotIn('id', self::asked($business))->with('meter')->orderByDesc('reading_on')->orderBy('id')->limit(300)->get();
        $last = FlatMeterDue::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->orderBy('created_at')->pluck('asset_id', 'meter_id');

        return $rows->map(fn (MeterReading $r) => (object) ['reading' => $r, 'flat_id' => $last[(string) $r->meter_id] ?? null])->toBase();
    }

    /**
     * One reading becomes a single due of a flat: its units at the price of
     * the meter, as M13.14 worked it out. Once; again only when the due was
     * taken back.
     *
     * @throws FlatException reading, no_price, asked, flat, too_much
     */
    public static function meter(Business $business, string $readingId, string $flatId, string $day, string $userId): FlatMeterDue
    {
        return DB::transaction(function () use ($business, $readingId, $flatId, $day, $userId) {
            self::lock($business);
            $reading = MeterReading::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('entry_kind', MeterReading::READING)->with('meter')->whereKey($readingId)->lockForUpdate()->first();
            $at = 'flat.'.$readingId;
            $reading !== null && $reading->meter->isSubMeter() || throw self::no('reading', [], $at);
            $sum = (int) $reading->estimate_paisa;
            $sum > 0 || throw self::no('no_price', ['meter' => $reading->meter->name], $at);
            $sum <= (int) FlatSettings::get('money_max') * 100 || throw self::no('too_much', ['sum' => Money::show((int) FlatSettings::get('money_max') * 100)], $at);
            $flat = Flats::find($business, $flatId);
            $flat !== null && $flat->isActive() || throw self::no('flat', [], $at);
            ! self::asked($business)->contains($readingId) || throw self::no('asked', ['meter' => $reading->meter->name], $at);
            $title = (string) __('flat_costs.meters.due', ['what' => __('meters.options.utility.'.$reading->meter->utility, [], 'bn'), 'units' => self::bn($reading->units_used), 'unit' => __('meters.unit_short.'.$reading->meter->unit, [], 'bn'), 'day' => self::bn($reading->reading_on->format('d/m/Y'))], 'bn');
            $levy = Charges::extra($business, [$flat], [(string) $flat->getKey() => $sum], $day, $title, null, $userId);
            $row = FlatMeterDue::query()->withoutGlobalScope('business')->where('meter_reading_id', $readingId)->first() ?? new FlatMeterDue;
            $row->forceFill(['business_id' => $business->getKey(), 'meter_id' => $reading->meter_id, 'meter_reading_id' => $readingId, 'asset_id' => $flat->getKey(), 'levy_id' => $levy, 'amount_paisa' => $sum, 'created_by' => $userId])->save();
            Audit::record('community.building.cost.meter_asked', $flat, summary: __('flat_costs.audit.meter', ['flat' => $flat->auditLabel(), 'meter' => $reading->meter->name], 'bn'), meta: ['taka' => Money::toTaka($sum), 'day' => $day], business: $business);

            return $row;
        });
    }

    // ------------------------------------------------------------------- steps

    /** Readings a due stands for that was not taken back. @return Collection<int, string> */
    private static function asked(Business $business): Collection
    {
        return FlatMeterDue::query()->withoutGlobalScope('business')->where('flat_meter_dues.business_id', $business->getKey())->whereNotNull('meter_reading_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('schedules')->whereColumn('schedules.business_id', 'flat_meter_dues.business_id')->whereRaw("schedules.notes = 'levy:' || flat_meter_dues.levy_id")->where('status', '!=', Schedule::CANCELLED))->pluck('meter_reading_id')->map(strval(...))->toBase();
    }

    /** One press at a time for a building. */
    private static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['flats.ask:'.$business->getKey()]);
    }

    /** "১২০.৫" for papers in Bangla. */
    private static function bn(mixed $number): string
    {
        $words = (string) $number;

        return strtr(str_contains($words, '.') ? rtrim(rtrim($words, '0'), '.') : $words, array_combine(range(0, 9), mb_str_split('০১২৩৪৫৬৭৮৯')));
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): FlatException
    {
        return new FlatException($reason, $values, $field, 'flat_costs');
    }
}
