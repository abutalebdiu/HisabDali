<?php

namespace App\Modules\LivestockBooks\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\HeadCount;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** M30.02 The list of animals, batches and ponds with their money. Reads only. Added by hand (batch 25). */
final class Books
{
    /**
     * Animals and batches with money in these days, and those that are there
     * now; the group or pond itself when something was written on it alone;
     * "" for what names nobody.
     *
     * @return Collection<string, object{key: string, unit: ?LivestockUnit, batch: ?LivestockBatch, label: string, sub: string, heads: ?HeadCount, running: bool, money: array<string, int>}>
     */
    public static function rows(Business $business, ?string $from, string $to, bool $finished = true): Collection
    {
        $money = UnitMoney::of($business, $from, $to);
        $units = LivestockUnit::query()->withoutGlobalScope('business')->where('livestock_units.business_id', $business->getKey())->with('asset')->get()->sortBy(fn (LivestockUnit $u) => [array_search($u->form, LivestockUnit::FORMS, true), $u->asset->name, $u->asset->code]);
        $batches = LivestockBatch::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with('operation')->get()->sortByDesc(fn (LivestockBatch $b) => (string) $b->operation->starts_on)->groupBy('livestock_unit_id');
        $animals = Heads::many('livestock_unit_id', $units->filter->isAnimal()->map(fn (LivestockUnit $u) => (string) $u->getKey())->values()->all());
        $flocks = Heads::many('livestock_batch_id', $batches->flatten(1)->map(fn (LivestockBatch $b) => (string) $b->getKey())->all());
        $out = collect();

        foreach ($units as $unit) {
            $id = (string) $unit->getKey();
            $key = 'u-'.$id;

            if ($unit->isAnimal()) {
                $heads = $animals[$id] ?? new HeadCount;
                $there = $heads->alive > 0 && $unit->asset->status === Asset::ACTIVE;

                if ($there || ($finished && isset($money[$key]))) {
                    $out[$key] = (object) ['key' => $key, 'unit' => $unit, 'batch' => null, 'label' => $unit->label(), 'sub' => $unit->kindName(), 'heads' => $heads, 'running' => $there, 'money' => $money[$key] ?? UnitMoney::NONE];
                }

                continue;
            }

            foreach ($batches[$id] ?? [] as $batch) {
                $batch->setRelation('unit', $unit);
                $mine = 'b-'.$batch->getKey();

                if ($batch->isRunning() || ($finished && isset($money[$mine]))) {
                    $out[$mine] = (object) ['key' => $mine, 'unit' => $unit, 'batch' => $batch, 'label' => $unit->asset->name.': '.$batch->operation->title, 'sub' => $unit->kindName().' · '.$batch->operation->code,
                        'heads' => $flocks[(string) $batch->getKey()] ?? new HeadCount(estimated: $unit->isPond()), 'running' => $batch->isRunning(), 'money' => $money[$mine] ?? UnitMoney::NONE];
                }
            }

            if (isset($money[$key])) {
                $out[$key] = (object) ['key' => $key, 'unit' => $unit, 'batch' => null, 'label' => $unit->label(), 'sub' => (string) __('livestock_books.unit_level'), 'heads' => null, 'running' => $unit->asset->status === Asset::ACTIVE, 'money' => $money[$key]];
            }
        }

        if (isset($money[''])) {
            $out[''] = (object) ['key' => '', 'unit' => null, 'batch' => null, 'label' => (string) __('livestock_books.loose'), 'sub' => (string) __('livestock_books.loose_help'), 'heads' => null, 'running' => true, 'money' => $money['']];
        }

        return $out;
    }

    /** "লালী ১টি, উত্তরের পুকুর আন্দাজ ৮০০টি": who is alive and has no value here. @param Collection<string, object> $rows */
    public static function still(Collection $rows): string
    {
        return $rows->filter(fn (object $r) => $r->heads !== null && $r->heads->alive > 0)
            ->map(fn (object $r) => (string) __('livestock_books.'.($r->heads->estimated ? 'still_fish' : 'still_one'), ['name' => $r->batch === null ? $r->unit->asset->name : $r->label, 'n' => Display::number($r->heads->alive)]))->implode(', ');
    }

    /**
     * Running batches for the choice of an expense or income of the farm (labour, electricity).
     *
     * @param  bool  $late  for an expense: those that were over not long ago too, and the one asked for (batch 51); a bill comes after the last bird or fish
     * @return array<string, string> operation id => name
     */
    public static function operationOptions(bool $late = false, ?string $keep = null): array
    {
        $name = fn (LivestockBatch $b) => $b->unit->asset->name.': '.$b->operation->title.' ('.$b->operation->code.')';
        $out = LivestockBatch::query()->running()->with(['operation', 'unit.asset'])->get()->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->operation_id => $name($b)])->all();

        if ($late) {
            $since = CarbonImmutable::parse(LivestockSettings::today())->subDays((int) LivestockSettings::get('late_days'))->toDateString();
            $out += LivestockBatch::query()->whereHas('operation', fn ($q) => $q->where('status', 'completed')->where(fn ($w) => $w->where('ends_on', '>=', $since)->when($keep, fn ($k) => $k->orWhere('id', $keep))))->with(['operation', 'unit.asset'])->get()
                ->sortByDesc(fn (LivestockBatch $b) => $b->operation->ends_on?->toDateString())->mapWithKeys(fn (LivestockBatch $b) => [(string) $b->operation_id => __('livestock.over_option', ['name' => $name($b), 'day' => Display::date($b->operation->ends_on)])])->all();
        }

        return $out;
    }

    /** Animals that were sold or lost not long ago, for an expense whose bill came later, and the one asked for (batch 51). @return array<string, string> asset id => name */
    public static function goneOptions(?string $keep = null): array
    {
        $since = CarbonImmutable::parse(LivestockSettings::today())->subDays((int) LivestockSettings::get('late_days'))->toDateString();

        return Asset::query()->ofType('animal')->whereIn('status', [Asset::SOLD, Asset::RETIRED])->where(fn ($q) => $q->where('status_on', '>=', $since)->when($keep, fn ($k) => $k->orWhere('id', $keep)))->orderByDesc('status_on')->orderBy('code')->limit(100)->get()
            ->mapWithKeys(fn (Asset $a) => [(string) $a->getKey() => __('livestock.over_option', ['name' => $a->label(), 'day' => Display::date($a->status_on)])])->all();
    }
}
