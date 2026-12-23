<?php

namespace App\Modules\PressSteps\Support;

use App\Models\Business;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressSteps\Models\PressStep;
use App\Support\Audit\Audit;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M46.03 The press's own list of steps; the only writer of press_steps. It
 * starts empty: a press takes over the usual ones (config press.steps) with
 * one press, or writes its own. Jobs copy from it, so a change here never
 * touches a job that has begun. Added by hand (batch 29).
 */
final class Steps
{
    /** @return Collection<int, PressStep> in their order */
    public static function of(Business $business, bool $all = false): Collection
    {
        return self::query($business)->when(! $all, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('created_at')->orderBy('name')->get();
    }

    /** @return Collection<int, PressStep> of one kind of printing */
    public static function forKind(Business $business, string $kind): Collection
    {
        return self::of($business)->filter(fn (PressStep $s) => $s->fits($kind))->values();
    }

    public static function any(Business $business): bool
    {
        return self::query($business)->where('active', true)->exists();
    }

    /**
     * @param  array<string, mixed>  $values  name, kinds (list or null), needs_proof, sort (null = at the end)
     *
     * @throws PressException
     */
    public static function save(Business $business, ?PressStep $given, array $values): PressStep
    {
        return DB::transaction(function () use ($business, $given, $values) {
            self::lock($business);
            $row = $given === null ? new PressStep : self::query($business)->whereKey($given->getKey())->lockForUpdate()->firstOrFail();
            $values['name'] = trim((string) preg_replace('/\s+/u', ' ', (string) $values['name']));
            self::query($business)->whereRaw('lower(name) = lower(?)', [$values['name']])->when($given !== null, fn ($q) => $q->whereKeyNot($row->getKey()))->exists() && throw new PressException('name_used', ['name' => $values['name']], 'name');
            $values['kinds'] = empty($values['kinds']) ? null : array_values($values['kinds']);
            $values['sort'] ??= $given?->sort ?? (int) self::query($business)->max('sort') + 1;

            if ($given === null) {
                $most = (int) PressSettings::get('steps_max');
                self::query($business)->count() >= $most && throw new PressException('many', ['n' => Display::number($most)], 'name');
                $row->forceFill(['business_id' => $business->getKey()]);
            }

            $before = $row->only(['name', 'needs_proof', 'sort']);
            $row->fill($values)->save();
            Audit::record('service.press.step.'.($given === null ? 'created' : 'updated'), $row, summary: __('press_steps.audit.'.($given === null ? 'created' : 'updated'), ['name' => $row->name], 'bn'), changes: $given === null ? [] : Audit::compare($before, $row->only(['name', 'needs_proof', 'sort'])), business: $business);

            return $row;
        });
    }

    /** Out of the list for new jobs, or back in it. */
    public static function setActive(PressStep $row, bool $on): void
    {
        if ($row->active !== $on) {
            $row->forceFill(['active' => $on])->save();
            Audit::record('service.press.step.updated', $row, summary: __('press_steps.audit.updated', ['name' => $row->name], 'bn'), changes: ['active' => [! $on, $on]], business: Business::query()->find($row->business_id));
        }
    }

    /** The usual steps, those that are not there yet. @return int how many were added */
    public static function takeUsual(Business $business): int
    {
        return DB::transaction(function () use ($business) {
            self::lock($business);
            $there = self::query($business)->pluck('name')->map(fn ($n) => mb_strtolower($n))->all();
            $locale = app()->getLocale() === 'en' ? 'en' : 'bn';
            $n = 0;

            foreach ((array) PressSettings::get('steps') as $i => $step) {
                if (in_array(mb_strtolower($step['bn']), $there, true) || in_array(mb_strtolower($step['en']), $there, true)) {
                    continue;
                }

                self::save($business, null, ['name' => $step[$locale], 'needs_proof' => (bool) ($step['proof'] ?? false), 'sort' => $i + 1]);
                $n++;
            }

            return $n;
        });
    }

    /** @return Builder<PressStep> */
    private static function query(Business $business): Builder
    {
        return PressStep::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    private static function lock(Business $business): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press.steps:'.$business->getKey()]);
    }
}
