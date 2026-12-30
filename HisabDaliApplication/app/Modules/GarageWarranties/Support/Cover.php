<?php

namespace App\Modules\GarageWarranties\Support;

use App\Models\Business;
use App\Modules\CarePlans\Support\CareWords;
use App\Modules\GarageBills\Models\GarageBill;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\GarageReminders\Support\Meters;
use App\Modules\GarageReminders\Support\Reminders;
use App\Modules\GarageVehicles\Models\GarageVehicle;
use App\Modules\GarageWarranties\Models\GarageWarranty;
use App\Modules\GarageWarranties\Models\GarageWarrantyTerm;
use App\Support\Audit\Audit;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M84.05 What the garage stands for after a bill. The only writer of
 * garage_warranties. A person says it at the bill (or later on the page of
 * the bill's warranty); nothing is proposed but what the owner typed in his
 * own list (GarageWarrantyTerm).
 *
 * For the bill page (GarageBills): @include('garage_warranties::partials.bill',
 * ['job' => $job]) shows the fields warranty[all|<job line id>][days|km|covers|
 * words]; its FormRequest takes rules() and numericFields(), and in its
 * transaction it calls fromBill($bill, $validated, $userId). When the bill is
 * taken back: billGone($bill) (the next services of the bill go with it).
 * Paper of the customer: words($job). Free lines of work that came back:
 * Comebacks::freeIds($job). Added by hand (batch 47).
 */
final class Cover
{
    public const DAYS_MAX = 3650;

    public const KM_MAX = 1000000;

    /** The whole job in the form. */
    public const ALL = 'all';

    // ---------------------------------------------------------------- the form

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'warranty' => ['nullable', 'array', 'max:100'], 'warranty.*' => ['nullable', 'array'],
            'warranty.*.days' => ['nullable', ...FieldRules::count(1, self::DAYS_MAX)], 'warranty.*.km' => ['nullable', ...FieldRules::count(1, self::KM_MAX)],
            'warranty.*.covers' => ['nullable', ...FieldRules::oneOf(GarageWarranty::COVERS)], 'warranty.*.words' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return list<string> */
    public static function numericFields(): array
    {
        return ['warranty.*.days', 'warranty.*.km'];
    }

    /** @return array<string, string> */
    public static function attributes(): array
    {
        return ['warranty.*.days' => (string) __('garage_warranties.fields.days'), 'warranty.*.km' => (string) __('garage_warranties.fields.km'), 'warranty.*.covers' => (string) __('garage_warranties.fields.covers'), 'warranty.*.words' => (string) __('garage_warranties.fields.words')];
    }

    /**
     * What the fields start with: what was said before for this job, or else the owner's usual ones for work of the same name.
     *
     * @return array{all: array{days: ?int, km: ?int, covers: string, words: ?string}, lines: list<array{id: string, name: string, days: ?int, km: ?int, covers: string, words: ?string}>, open: bool} open = a line has something in it
     */
    public static function form(GarageJob $job): array
    {
        $lines = self::linesOf($job);
        // Of the bill that stands, or of the one that was taken back last.
        $last = self::query($job->business_id)->where('job_id', $job->getKey())->with('bill')->get()->sortByDesc(fn (GarageWarranty $w) => $w->bill?->created_at)->groupBy('bill_id')->first() ?? collect();
        $said = $last->filter(fn (GarageWarranty $w) => $w->state === GarageWarranty::STANDS || ! $w->bill?->stands())->keyBy(fn (GarageWarranty $w) => $w->whole ? self::ALL : (string) $w->job_line_id);
        $terms = $last->isNotEmpty() || $lines->isEmpty() ? collect() : GarageWarrantyTerm::query()->withoutGlobalScope('business')->where('business_id', $job->business_id)->get()->keyBy(fn (GarageWarrantyTerm $t) => CareWords::key($t->name));
        $of = fn (?GarageWarranty $w, ?GarageWarrantyTerm $t, string $covers) => match (true) {
            $w !== null => ['days' => $w->until_on === null ? null : (int) $w->starts_on->diffInDays($w->until_on), 'km' => $w->until_km === null ? null : $w->until_km - (int) $w->start_km, 'covers' => $w->covers, 'words' => $w->words],
            // km can only be counted from a meter that was read.
            $t !== null => ['days' => $t->days, 'km' => $job->km === null ? null : $t->km, 'covers' => $t->covers, 'words' => $t->words],
            default => ['days' => null, 'km' => null, 'covers' => $covers, 'words' => null],
        };
        $rows = $lines->map(fn (GarageJobLine $l) => ['id' => (string) $l->getKey(), 'name' => $l->name] + $of($said->get((string) $l->getKey()), $terms->get(CareWords::key($l->name)), $l->kind === GarageJobLine::LABOUR ? 'labour' : 'labour_parts'))->values()->all();

        return ['all' => $of($said->get(self::ALL), null, 'labour'), 'lines' => $rows, 'open' => array_filter($rows, fn (array $r) => $r['days'] !== null || $r['km'] !== null) !== []];
    }

    // ------------------------------------------------------------- writing

    /**
     * What was said at the bill, in the transaction of the bill. Again for the same bill: what is written now holds, a row left empty goes.
     *
     * @param  array<string, mixed>  $data  the rows, or the form with them as 'warranty'
     *
     * @throws ValidationException km without a meter
     */
    public static function fromBill(GarageBill $bill, array $data, string $userId): void
    {
        $rows = array_key_exists('warranty', $data) ? (array) $data['warranty'] : $data;
        $job = $bill->job;
        $lines = self::linesOf($job)->keyBy(fn (GarageJobLine $l) => (string) $l->getKey());
        $before = self::query($bill->business_id)->where('bill_id', $bill->getKey())->lockForUpdate()->get()->keyBy(fn (GarageWarranty $w) => $w->whole ? self::ALL : (string) $w->job_line_id);
        $from = $bill->given_on->toDateString();
        $said = 0;

        foreach ([self::ALL, ...$lines->keys()->all()] as $key) {
            $row = (array) ($rows[$key] ?? []);
            $days = (int) ($row['days'] ?? 0);
            $km = (int) ($row['km'] ?? 0);
            $old = $before->get($key);

            if ($days <= 0 && $km <= 0) {
                $old?->state === GarageWarranty::STANDS && $old->forceFill(['state' => GarageWarranty::GONE])->save();

                continue;
            }
            if ($km > 0 && $job->km === null) {
                throw ValidationException::withMessages(['warranty.'.$key.'.km' => __('garage_warranties.errors.no_meter')]);
            }

            ($old ?? new GarageWarranty)->forceFill([
                'business_id' => $bill->business_id, 'vehicle_id' => $job->vehicle_id, 'job_id' => $job->getKey(), 'bill_id' => $bill->getKey(), 'job_line_id' => $key === self::ALL ? null : $key,
                'whole' => $key === self::ALL, 'name' => $key === self::ALL ? null : mb_substr((string) $lines[$key]->name, 0, 160), 'starts_on' => $from, 'start_km' => $job->km,
                'until_on' => $days > 0 ? CareWords::after($from, $days, 'day') : null, 'until_km' => $km > 0 ? $job->km + $km : null,
                'covers' => in_array($row['covers'] ?? null, GarageWarranty::COVERS, true) ? $row['covers'] : 'labour', 'words' => trim((string) ($row['words'] ?? '')) ?: null,
                'state' => GarageWarranty::STANDS, 'created_by' => $old?->created_by ?? $userId,
            ])->save();
            $said++;
        }

        Comebacks::atBill($bill, $userId);

        if ($said > 0 || $before->isNotEmpty()) {
            Audit::record('service.garage.warranty.said', $job, summary: (string) __('garage_warranties.audit.said', ['n' => Display::number($said)], 'bn'), business: (string) $bill->business_id);
        }
    }

    /** Changed or forgotten at the bill: the same fields on a page of their own. @throws WarrantyException gone|ValidationException */
    public static function rewrite(GarageBill $bill, array $data, string $userId): void
    {
        DB::transaction(function () use ($bill, $data, $userId) {
            // The job first, as at the bill.
            GarageJob::query()->withoutGlobalScope('business')->whereKey($bill->job_id)->lockForUpdate()->first();
            $row = GarageBill::query()->withoutGlobalScope('business')->whereKey($bill->getKey())->lockForUpdate()->first();
            $row?->stands() || throw new WarrantyException('gone');
            self::fromBill($row, $data, $userId);
        });
    }

    /** The bill was taken back: what was said with it goes, the next services too. In the transaction of the bill. */
    public static function billGone(GarageBill $bill): void
    {
        self::query($bill->business_id)->where('bill_id', $bill->getKey())->where('state', GarageWarranty::STANDS)->update(['state' => GarageWarranty::GONE, 'updated_at' => now()]);
        Reminders::billGone($bill);
    }

    // ------------------------------------------------------------- reading

    /**
     * What still runs for a vehicle on a day; without km the last reading counts. Not what this job itself was given.
     *
     * @return Collection<int, GarageWarranty>
     */
    public static function running(GarageVehicle $vehicle, ?string $day = null, ?int $km = null, ?string $butJobId = null): Collection
    {
        $day ??= self::today();
        $km ??= Meters::last([(string) $vehicle->getKey()])[(string) $vehicle->getKey()]['km'] ?? null;

        return self::query($vehicle->business_id)->where('vehicle_id', $vehicle->getKey())->where('state', GarageWarranty::STANDS)->where('starts_on', '<=', $day)->where(fn ($q) => $q->whereNull('until_on')->orWhere('until_on', '>=', $day))
            ->when($butJobId !== null, fn ($q) => $q->where('job_id', '!=', $butJobId))->with('job')->orderByDesc('starts_on')->orderBy('id')->get()->filter(fn (GarageWarranty $w) => $w->runs($day, $km))->values()->toBase();
    }

    /** What was said for a job, for the paper of the customer. @return list<string> */
    public static function words(GarageJob $job): array
    {
        return self::ofJob($job)->map(fn (GarageWarranty $w) => $w->workText().': '.$w->untilText().'। '.$w->coversText().($w->words === null ? '' : '। '.$w->words))->map(fn (string $s) => app()->getLocale() === 'bn' ? $s : str_replace('।', '.', $s))->values()->all();
    }

    /** @return Collection<int, GarageWarranty> what stands for a job, the whole job first */
    public static function ofJob(GarageJob $job): Collection
    {
        return self::query($job->business_id)->where('job_id', $job->getKey())->where('state', GarageWarranty::STANDS)->orderByDesc('whole')->orderBy('created_at')->orderBy('name')->get()->toBase();
    }

    /** @return Builder<GarageWarranty> */
    public static function query(Business|string $business): Builder
    {
        return GarageWarranty::query()->withoutGlobalScope('business')->where('garage_warranties.business_id', $business instanceof Business ? $business->getKey() : $business);
    }

    public static function today(): string
    {
        return CarbonImmutable::now('Asia/Dhaka')->toDateString();
    }

    /** Lines a warranty can be said for: labour first, then parts of the garage; not what the customer brought. @return Collection<int, GarageJobLine> */
    private static function linesOf(GarageJob $job): Collection
    {
        return GarageJobLine::query()->withoutGlobalScope('business')->where('job_id', $job->getKey())->where('state', GarageJobLine::STANDS)->where('kind', '!=', GarageJobLine::OWN)->orderByRaw("kind <> 'labour'")->orderBy('position')->orderBy('id')->get()->toBase();
    }
}
