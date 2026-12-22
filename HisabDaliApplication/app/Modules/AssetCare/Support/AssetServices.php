<?php

namespace App\Modules\AssetCare\Support;

use App\Models\Asset;
use App\Models\Business;
use App\Models\Document;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\Voucher;
use App\Modules\AssetCare\Models\AssetReading;
use App\Modules\AssetCare\Models\AssetService;
use App\Modules\AssetCare\Models\AssetServiceLog;
use App\Modules\Documents\Support\DocumentStore;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Operations\Support\ScheduleEngine;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * M33.03 The only writer of asset_services and asset_service_logs.
 *
 *  - The next date counts from the day the service was last done (or from
 *    the start of the plan), and so do the km or hours; refresh() works both
 *    out again after every change.
 *  - The date is a schedule of type asset_service with one date at a time
 *    (rule "once"): the job of 07:00 and the list of tasks read it. Doing
 *    the service marks that date done and makes the next one; undoing it
 *    opens the old date again. The job makes dates only so many days ahead;
 *    the nightly job adds a far one when its time comes.
 *  - What it cost is an expense voucher with the asset on it, in the same
 *    transaction. Undoing reverses the voucher.
 *  - Lock order: asset, plan, then the rest.
 *
 * Added by hand (batch 21).
 */
final class AssetServices
{
    /** Fields of a plan that the form sets. */
    private const FIELDS = ['name', 'every_n', 'every_unit', 'every_run', 'run_kind', 'start_on', 'start_value', 'remind_days', 'remind_run', 'expected_paisa', 'party_id', 'note'];

    /**
     * @param  array<string, mixed>  $data  FIELDS, and now_value: what the meter shows today
     *
     * @throws AssetCareException asset_type, asset_closed, plans_max, name_taken, start_high and those of Readings
     */
    public static function create(Asset $asset, array $data, ?string $userId): AssetService
    {
        return DB::transaction(function () use ($asset, $data, $userId) {
            $asset = self::open($asset);
            $most = (int) AssetCareSettings::get('plans_max');

            if (AssetService::withoutGlobalScope('business')->where('asset_id', $asset->getKey())->active()->count() >= $most) {
                throw new AssetCareException('plans_max', ['max' => Display::number($most)], 'name');
            }

            $service = new AssetService;
            $service->forceFill(['business_id' => $asset->business_id, 'asset_id' => $asset->getKey(), 'created_by' => $userId]);
            $service->setRelation('asset', $asset);
            self::fill($service, $data);
            self::nameFree($service);
            $now = $data['now_value'] ?? ($service->start_value !== null && $service->start_on->toDateString() === AssetCareSettings::today() ? $service->start_value : null);

            if ($service->run_kind !== null && $now !== null) {
                $latest = Readings::of($asset)[$service->run_kind] ?? null;

                // The same number twice on one day is one reading.
                if ($latest === null || $latest['on'] !== AssetCareSettings::today() || abs($latest['value'] - (float) $now) > 0.01) {
                    Readings::write($asset, $service->run_kind, AssetCareSettings::today(), (float) $now, $userId, field: isset($data['now_value']) ? 'now_value' : 'start_value');
                }
            }

            self::setStart($service);
            $service->save();
            self::refresh($service);
            self::plan($service, null);
            Audit::record('core.asset.service.created', $service, summary: self::said('created', $service), business: (string) $service->business_id);

            return $service;
        });
    }

    /** @param  array<string, mixed>  $data  FIELDS @throws AssetCareException stopped, name_taken, start_high */
    public static function update(AssetService $service, array $data): AssetService
    {
        return self::under($service, function (AssetService $row) use ($data) {
            if (! $row->isActive()) {
                throw new AssetCareException('stopped', [], 'service');
            }

            self::fill($row, $data);
            self::nameFree($row);
            self::setStart($row);
            $changes = Audit::diff(tap($row)->save());
            self::refresh($row);
            self::plan($row, null);

            if ($changes !== []) {
                Audit::record('core.asset.service.updated', $row, summary: self::said('updated', $row), changes: $changes, business: (string) $row->business_id);
            }
        });
    }

    /** No more news of it; what was done stays. */
    public static function stop(AssetService $service, ?string $reason): AssetService
    {
        return self::under($service, function (AssetService $row) use ($reason) {
            if (! $row->isActive()) {
                throw new AssetCareException('stopped', [], 'service');
            }

            self::halt($row, $reason);
        });
    }

    /** @throws AssetCareException asset_closed, running, name_taken */
    public static function start(AssetService $service): AssetService
    {
        return self::under($service, function (AssetService $row) {
            if ($row->isActive()) {
                throw new AssetCareException('running', [], 'service');
            }

            self::open($row->asset);
            self::nameFree($row);
            $row->forceFill(['state' => AssetService::ACTIVE, 'stopped_at' => null, 'stop_reason' => null])->save();
            self::refresh($row);
            self::plan($row, null);
            Audit::record('core.asset.service.started', $row, summary: self::said('started', $row), business: (string) $row->business_id);
        });
    }

    /** A plan nothing was ever written for can go altogether. @throws AssetCareException has_logs */
    public static function delete(AssetService $service): void
    {
        self::under($service, function (AssetService $row) {
            if (AssetServiceLog::withoutGlobalScope('business')->where('asset_service_id', $row->getKey())->exists()) {
                throw new AssetCareException('has_logs', [], 'service');
            }

            Audit::record('core.asset.service.deleted', $row, summary: self::said('deleted', $row), business: (string) $row->business_id);
            $schedule = $row->schedule_id;
            $row->delete();
            // Its dates go with it.
            $schedule === null || Schedule::withoutGlobalScope('business')->whereKey($schedule)->first()?->delete();
        });
    }

    /**
     * The service was done. $data: form_key, done_on, value (the meter),
     * work, cost_paisa, account_id (heading), pay (now|due),
     * payment_account_id, party_id.
     *
     * @throws AssetCareException stopped, asset_closed, already_day, value_needed, due_party, and those of Readings
     */
    public static function done(AssetService $service, array $data, ?string $userId): AssetServiceLog
    {
        return DB::transaction(function () use ($service, $data, $userId) {
            $asset = Readings::lock($service->asset);
            $row = self::row($service);
            $again = AssetServiceLog::withoutGlobalScope('business')->where('business_id', $row->business_id)->where('form_key', $data['form_key'])->first();

            if ($again !== null) {
                return $again;
            }

            if (! $asset->isActive()) {
                throw new AssetCareException('asset_closed', ['asset' => $asset->label()], 'done_on');
            }
            if (! $row->isActive()) {
                throw new AssetCareException('stopped', [], 'done_on');
            }

            $day = (string) $data['done_on'];

            if (AssetServiceLog::withoutGlobalScope('business')->standing()->where('asset_service_id', $row->getKey())->where('done_on', $day)->exists()) {
                throw new AssetCareException('already_day', ['day' => Display::date(CarbonImmutable::parse($day))], 'done_on');
            }

            $value = isset($data['value']) ? (float) $data['value'] : null;

            if ($row->every_run !== null && $value === null) {
                throw new AssetCareException('value_needed', ['unit' => __('asset_care.kinds.'.$row->run_kind)], 'value');
            }

            $kind = $row->run_kind ?? AssetCareSettings::meterOf($asset);
            $reading = $value !== null && $kind !== null ? Readings::write($asset, $kind, $day, $value, $userId, 'service') : null;
            $cost = (int) ($data['cost_paisa'] ?? 0);
            $party = ($data['party_id'] ?? null) ?: null;
            $voucher = $cost > 0 ? self::expense($asset, $row, $data, $cost, $party, $userId) : null;

            $log = new AssetServiceLog;
            $log->forceFill([
                'business_id' => $row->business_id, 'asset_service_id' => $row->getKey(), 'asset_id' => $asset->getKey(), 'form_key' => $data['form_key'], 'done_on' => $day, 'due_on' => $row->next_on?->toDateString(),
                'run_kind' => $reading !== null ? $kind : null, 'value' => $reading !== null ? $value : null, 'total' => $reading?->total, 'asset_reading_id' => $reading?->getKey(), 'work' => $data['work'] ?? null, 'party_id' => $party,
                'cost_paisa' => $cost > 0 ? $cost : null, 'voucher_id' => $voucher?->getKey(), 'created_by' => $userId,
            ])->save();
            $log->setRelation('service', $row)->setRelation('asset', $asset);

            self::refresh($row);
            self::plan($row, $day);
            Audit::record('core.asset.service.done', $log, summary: self::said('done', $row), meta: array_filter(['day' => $day, 'cost_paisa' => $cost, 'voucher' => $voucher?->number]), business: (string) $row->business_id);
            $service->setRawAttributes($row->getAttributes(), true);

            return $log;
        });
    }

    /**
     * It was not done after all, or written wrongly: the expense is reversed,
     * its reading goes, and the date it answered is open again.
     *
     * @throws AssetCareException undone
     */
    public static function undo(AssetServiceLog $log, string $reason, ?string $userId): void
    {
        DB::transaction(function () use ($log, $reason, $userId) {
            Readings::lock($log->asset);
            $row = self::row($log->service);
            $entry = AssetServiceLog::withoutGlobalScope('business')->whereKey($log->getKey())->lockForUpdate()->firstOrFail();

            if ($entry->isUndone()) {
                throw new AssetCareException('undone', [], 'reason');
            }

            $voucher = $entry->voucher;

            if ($voucher !== null && $voucher->status === Voucher::POSTED) {
                Vouchers::reverse($voucher, $reason, $userId);
            }

            $entry->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => $reason])->save();
            $reading = $entry->asset_reading_id === null ? null : AssetReading::withoutGlobalScope('business')->find($entry->asset_reading_id);

            if ($reading !== null && $reading->cancelled_at === null) {
                Readings::cancel($reading->setRelation('asset', $log->asset), $reason, $userId, true);
            }

            self::refresh($row);
            self::plan($row, null);
            Audit::record('core.asset.service.undone', $entry, summary: self::said('undone', $row), meta: ['reason' => $reason, 'day' => $entry->done_on->toDateString(), 'voucher' => $voucher?->number], business: (string) $row->business_id);
            $log->setRawAttributes($entry->getAttributes(), true);
        });
    }

    /** The picture of the bill, as a paper of the asset (M34.01). Called after done(): a paper that fails does not undo the service. */
    public static function bill(AssetServiceLog $log, UploadedFile $file): void
    {
        $business = Business::query()->findOrFail($log->business_id);

        if (DocumentStore::wouldOverflow($business, (int) $file->getSize())) {
            throw new AssetCareException('paper_full', [], 'paper');
        }

        $title = mb_substr(__('asset_care.bill_title', ['name' => $log->service->name]), 0, 100);
        $paper = DocumentStore::store($file, $log->asset, ['kind' => 'other', 'title' => $title, 'taken_on' => $log->done_on->toDateString()], $business);
        $log->forceFill(['document_id' => $paper->getKey()])->save();
    }

    /** The asset is sold, retired or put away: nobody is told about its services any more. Inside AssetRegister's transaction. */
    public static function assetClosed(Asset $asset): void
    {
        AssetService::withoutGlobalScope('business')->where('asset_id', $asset->getKey())->active()->lockForUpdate()->get()
            ->each(fn (AssetService $row) => self::halt($row->setRelation('asset', $asset), (string) __('asset_care.asset_closed', [], 'bn')));
    }

    // ------------------------------------------------------------------ steps

    /** The last time it was done and the next day and km, from the logs that stand. */
    private static function refresh(AssetService $row): void
    {
        $logs = AssetServiceLog::withoutGlobalScope('business')->standing()->where('asset_service_id', $row->getKey())->selectRaw('max(done_on) as day, max(total) as total')->toBase()->first();
        $day = $logs->day === null ? null : substr((string) $logs->day, 0, 10);
        $total = $logs->total === null ? null : (float) $logs->total;
        $from = max($row->start_on->toDateString(), $day ?? '');
        $fromTotal = $row->every_run === null ? null : max((float) ($row->start_total ?? 0), (float) ($total ?? 0));

        $row->forceFill([
            'last_on' => $day,
            'last_total' => $total,
            'next_on' => $row->every_n === null ? null : self::after($from, $row->every_n, $row->every_unit),
            'next_total' => $fromTotal === null ? null : round($fromTotal + $row->every_run, 1),
        ])->save();
    }

    private static function after(string $day, int $n, string $unit): string
    {
        $from = CarbonImmutable::parse($day);

        $next = match ($unit) {
            'day' => $from->addDays($n),
            'week' => $from->addWeeks($n),
            default => $from->addMonthsNoOverflow($n),
        };

        return $next->toDateString();
    }

    /** Bring the schedule in line with next_on. $doneOn: the open date was answered on this day; null: the plan itself changed. */
    private static function plan(AssetService $row, ?string $doneOn): void
    {
        $next = $row->isActive() ? $row->next_on?->toDateString() : null;
        $schedule = $row->schedule_id === null ? null : Schedule::withoutGlobalScope('business')->find($row->schedule_id);

        if ($schedule === null && $next === null) {
            return;
        }

        $schedule ??= new Schedule;
        $schedule->forceFill([
            'business_id' => $row->business_id,
            'schedule_type' => 'asset_service',
            'title' => mb_substr($row->name, 0, 120),
            'asset_id' => $row->asset_id,
            // No party: the news would name the workshop instead of the asset.
            'rule' => ['freq' => 'once'],
            'starts_on' => $next ?? $schedule->starts_on?->toDateString(),
            'remind_before_days' => (int) $row->remind_days,
            'amount_paisa' => $row->expected_paisa,
            // A date that is over already is made too, so that a late service shows.
            'attributes' => ['service_id' => (string) $row->getKey()] + ($next !== null ? ['generate_from' => $next] : []),
            'status' => $next !== null ? Schedule::ACTIVE : Schedule::CANCELLED,
        ]);
        $schedule->exists || $schedule->created_by = $row->created_by;
        $schedule->save();

        if ($row->schedule_id === null) {
            $row->forceFill(['schedule_id' => $schedule->getKey()])->save();
        }

        $dates = fn () => DB::table('schedule_occurrences')->where('schedule_id', $schedule->getKey());
        $old = $dates()->whereIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED])->when($next !== null, fn ($q) => $q->where('due_on', '!=', $next));
        $doneOn === null ? $old->delete() : $old->update(['status' => ScheduleOccurrence::DONE, 'done_on' => $doneOn, 'updated_at' => now()]);

        if ($next !== null) {
            // A date answered before (undone since, or the next one falls on the same day) is open again.
            $dates()->where('due_on', $next)->whereNotIn('status', [ScheduleOccurrence::PENDING, ScheduleOccurrence::MISSED])
                ->update(['status' => ScheduleEngine::reopenStatus($next), 'done_on' => null, 'skip_reason' => null, 'notified_at' => null, 'updated_at' => now()]);
            ScheduleEngine::generate($schedule);
        } else {
            ScheduleEngine::refreshNextDue($schedule);
        }
    }

    private static function halt(AssetService $row, ?string $reason): void
    {
        $row->forceFill(['state' => AssetService::STOPPED, 'stopped_at' => now(), 'stop_reason' => $reason !== null && $reason !== '' ? mb_substr($reason, 0, 200) : null])->save();
        self::plan($row, null);
        Audit::record('core.asset.service.stopped', $row, summary: self::said('stopped', $row), meta: array_filter(['reason' => $reason]), business: (string) $row->business_id);
    }

    /** @param array<string, mixed> $data */
    private static function expense(Asset $asset, AssetService $row, array $data, int $cost, ?string $party, ?string $userId): Voucher
    {
        $due = ($data['pay'] ?? 'now') === 'due';

        if ($due && $party === null) {
            throw new AssetCareException('due_party', [], 'party_id');
        }

        return CategoryVouchers::record(Business::query()->findOrFail($row->business_id), 'expense', [
            'voucher_date' => $data['done_on'],
            'party_id' => $party,
            'asset_id' => (string) $asset->getKey(),
            'notes' => mb_substr(__('asset_care.expense_note', ['name' => $row->name, 'asset' => $asset->label()], 'bn'), 0, 500),
            'lines' => [['account_id' => (string) $data['account_id'], 'amount_paisa' => $cost, 'description' => $row->name]],
            'payments' => $due ? [] : [['account_id' => (string) $data['payment_account_id'], 'amount_paisa' => $cost]],
        ], $userId);
    }

    /** @param array<string, mixed> $data */
    private static function fill(AssetService $row, array $data): void
    {
        $row->forceFill(array_intersect_key($data, array_flip(self::FIELDS)));

        if ($row->every_n === null) {
            $row->every_unit = null;
        }
        if ($row->every_run === null) {
            $row->forceFill(['run_kind' => null, 'start_value' => null, 'start_total' => null, 'remind_run' => null]);
        }
    }

    /** The same service twice would remind twice (a form sent two times). */
    private static function nameFree(AssetService $row): void
    {
        $same = AssetService::withoutGlobalScope('business')->where('asset_id', $row->asset_id)->active()->when($row->exists, fn ($q) => $q->whereKeyNot($row->getKey()))
            ->whereRaw('lower(name) = ?', [mb_strtolower((string) $row->name)])->exists();

        if ($same) {
            throw new AssetCareException('name_taken', ['name' => $row->name], 'name');
        }
    }

    /** What the meter had run in all at the start of the plan. */
    private static function setStart(AssetService $row): void
    {
        if ($row->every_run === null) {
            return;
        }

        $total = Readings::totalOn($row->asset, $row->run_kind, $row->start_on->toDateString(), (float) $row->start_value);
        $meter = Readings::of($row->asset)[$row->run_kind] ?? null;

        if ($meter !== null && $total > $meter['total'] + 0.01) {
            throw new AssetCareException('start_high', ['value' => Display::quantity($meter['value']), 'unit' => __('asset_care.kinds.'.$row->run_kind), 'day' => Display::date(CarbonImmutable::parse($meter['on']))], 'start_value');
        }

        $row->start_total = $total;
    }

    /** The asset, locked, when a service may be planned for it. */
    private static function open(Asset $asset): Asset
    {
        $row = Readings::lock($asset);

        if (! AssetCareSettings::takesService($row)) {
            throw new AssetCareException('asset_type', [], 'asset_id');
        }
        if (! $row->isActive()) {
            throw new AssetCareException('asset_closed', ['asset' => $row->label()], 'asset_id');
        }

        return $row;
    }

    private static function row(AssetService $service): AssetService
    {
        return AssetService::withoutGlobalScope('business')->whereKey($service->getKey())->with('asset')->lockForUpdate()->firstOrFail();
    }

    /** Run on the locked rows; the caller's model gets the new values. */
    private static function under(AssetService $service, Closure $do): AssetService
    {
        return DB::transaction(function () use ($service, $do) {
            Readings::lock($service->asset);
            $row = self::row($service);
            $do($row);

            return $row->exists ? $service->setRawAttributes($row->getAttributes(), true) : $service;
        });
    }

    private static function said(string $what, AssetService $row): string
    {
        return (string) __('asset_care.audit.'.$what, ['name' => $row->name, 'asset' => $row->asset->label()], 'bn');
    }
}
