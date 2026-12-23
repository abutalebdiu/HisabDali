<?php

namespace App\Modules\PressJobs\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\Operations\Support\Operations;
use App\Modules\Operations\Support\StatusFlow;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressEstimates\Support\Estimates;
use App\Modules\PressJobs\Models\PressJob;
use App\Modules\PressProofs\Models\PressProof;
use App\Modules\PressRates\Support\PressCustomers;
use App\Modules\PressRates\Support\PressException;
use App\Modules\PressRates\Support\PressSettings;
use App\Modules\PressSteps\Support\JobSteps;
use App\Modules\Quotations\Models\Quotation;
use App\Modules\Quotations\Models\QuotationLine;
use App\Modules\Quotations\Support\Quotations;
use App\Support\Audit\Audit;
use App\Support\BanglaInput;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M46.01 The only writer of press_jobs and of their operations.
 *
 *  - A job comes from an estimate, from a line of a quotation the customer
 *    agreed to, from an old job, or is typed.
 *  - One line of a quotation is one job, also when two people press at once.
 *  - Money is only with the quotation: a job without one can get one
 *    (quote()), and its advance and invoice are those of M12.07.
 *  - Locks: the quotation or the estimate first, then the job.
 *
 * Added by hand (batch 28).
 */
final class Jobs
{
    private const TEXTS = ['name' => 120, 'size' => 120, 'paper' => 200, 'colours' => 80, 'finishing' => 300, 'file_place' => 200, 'notes' => 1000, 'proof_by' => 100];

    /**
     * @param  array<string, mixed>  $data  form_key; name, kind, quantity, size, paper, colours, finishing, file_place, notes; due_on, due_time, urgent; proof_on, proof_by; price_paisa (null = not said);
     *                                      party_id, or customer_name and mobile; estimate_id with estimate_option, or quotation_id with quotation_line
     *
     * @throws PressException
     */
    public static function create(Business $business, array $data, string $userId): PressJob
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['press.job:'.$business->getKey()]);

            if (($before = self::query($business)->where('form_key', $data['form_key'])->first()) !== null) {
                return $before;
            }

            $from = self::source($business, $data);

            if ($from['there'] !== null) {
                return $from['there'];
            }

            $row = (new PressJob)->forceFill(['business_id' => $business->getKey(), 'serial' => 1 + (int) self::query($business)->max('serial'), 'state' => PressJob::PLANNED, 'form_key' => $data['form_key'], 'created_by' => $userId]
                + $from['columns'] + self::columns($data) + self::due($data, null) + PressCustomers::of($business, $from['customer'] ?? $data, true, true));
            $operation = Operations::create($business, Operation::PRESS_JOB, ['title' => self::title($row), 'planned_start_on' => PressSettings::today(), 'planned_end_on' => $row->due_on->toDateString(), 'party_id' => $row->party_id], $userId);
            $row->forceFill(['id' => $operation->getKey(), 'operation_id' => $operation->getKey()])->setRelation('operation', $operation)->save();
            Audit::record('service.press.job.created', $operation, summary: __('press_jobs.audit.created', ['code' => $operation->code, 'name' => $row->name], 'bn'), meta: array_filter(['price_paisa' => $row->price_paisa, 'quantity' => $row->quantity]), business: $business);

            return $row;
        });
    }

    /**
     * While it is not handed over. The customer and the price stay as they are while a quotation stands.
     *
     * @param  array<string, mixed>  $data  as create(); price_paisa only when it was asked for
     *
     * @throws PressException
     */
    public static function change(PressJob $given, array $data): PressJob
    {
        return DB::transaction(function () use ($given, $data) {
            $row = self::lock($given);
            $row->isOpen() || throw new PressException('state', ['state' => $row->stateLabel()]);
            $business = Business::query()->findOrFail($row->business_id);
            $facts = fn () => ['due_on' => $row->due_on->toDateString(), 'proof_on' => $row->proof_on?->toDateString()] + $row->only(['name', 'kind', 'quantity', 'size', 'paper', 'colours', 'finishing', 'file_place', 'due_time', 'urgent', 'price_paisa', 'party_id', 'notes']);
            $before = $facts();
            $values = self::columns($data);

            if ($row->liveQuotation() === null) {
                $values += PressCustomers::of($business, $data, true, true);
            } else {
                unset($values['price_paisa']);
            }

            // Once a proof was shown, what the customer said is written there (M46.03).
            if (PressProof::query()->withoutGlobalScope('business')->where('job_id', $row->getKey())->exists()) {
                unset($values['proof_on'], $values['proof_by']);
            }

            self::adopt($row);
            $row->forceFill($values + self::due($data, $row))->save();
            $row->operation->forceFill(['title' => self::title($row), 'party_id' => $row->party_id, 'planned_end_on' => $row->due_on->toDateString()])->save();
            $changes = Audit::compare($before, $facts());
            $changes !== [] && Audit::record('service.press.job.updated', $row->operation, summary: __('press_jobs.audit.updated', ['code' => $row->code()], 'bn'), changes: $changes, business: $business);

            return $given->setRawAttributes($row->getAttributes(), true)->setRelation('operation', $row->operation);
        });
    }

    /**
     * One step on or back, with the day of today. The steps between "being worked on" and "ready" are M46.03:
     * JobSteps::follow keeps them in line with the state. What has to be asked first is asked by the pages (JobSteps::gate).
     *
     * @throws PressException state, reason, billed
     */
    public static function move(PressJob $given, string $to, ?string $reason = null): PressJob
    {
        return DB::transaction(function () use ($given, $to, $reason) {
            $row = self::lock($given);

            if ($row->state === $to) {
                return $given->setRawAttributes($row->getAttributes(), true);
            }
            if (! StatusFlow::for('operation', Operation::PRESS_JOB)->allows($row->state, $to)) {
                throw new PressException('state', ['state' => $row->stateLabel()]);
            }

            $from = $row->state;
            $today = PressSettings::today();
            $reason = trim((string) $reason) === '' ? null : mb_substr(trim((string) $reason), 0, 200);

            if ($to === PressJob::CANCELLED) {
                $reason === null && throw new PressException('reason', [], 'reason');
                // With other jobs in the same quotation nobody can say whose bill it is: the page warns.
                $q = $row->liveQuotation();
                $q !== null && self::sisters($row)->doesntExist() && JobMoney::of($q)['billed'] > 0 && throw new PressException('billed');
            }

            // Taken up again while another job was made of the same line of the quotation: that one has it now.
            if ($row->state === PressJob::CANCELLED && $row->quotation_id !== null && self::sisters($row)->where('quotation_line', $row->quotation_line)->exists()) {
                $row->forceFill(['quotation_id' => null, 'quotation_line' => null]);
            }

            $days = ['started_on' => $row->started_on?->toDateString(), 'ready_on' => $row->ready_on?->toDateString(), 'delivered_on' => null, 'cancelled_on' => null, 'cancel_reason' => null];
            $row->forceFill(match ($to) {
                PressJob::PLANNED => ['started_on' => null, 'ready_on' => null] + $days,
                PressJob::ACTIVE => ['started_on' => $days['started_on'] ?? $today, 'ready_on' => null] + $days,
                PressJob::READY => ['ready_on' => $days['ready_on'] ?? $today] + $days,
                PressJob::DELIVERED => ['delivered_on' => $today] + $days,
                default => ['cancelled_on' => $today, 'cancel_reason' => $reason] + $days,
            } + ['state' => $to]);
            self::adopt($row);
            Operations::transition($row->operation, $to, max($today, $row->operation->starts_on?->toDateString() ?? $today), $reason, true);
            $row->save();
            JobSteps::follow($row, $from, $to);

            return $given->setRawAttributes($row->getAttributes(), true)->setRelation('operation', $row->operation);
        });
    }

    /**
     * A quotation (M12.07) for a job that has none, so that an advance can be taken and a bill made there.
     *
     * @param  bool  $order  the customer has ordered already: make it the sales order at once
     *
     * @throws PressException price, state|\App\Modules\Quotations\Support\QuotationException
     */
    public static function quote(PressJob $given, string $userId, bool $order): Quotation
    {
        return DB::transaction(function () use ($given, $userId, $order) {
            $row = self::lock($given);

            if (($there = $row->liveQuotation()) !== null) {
                return $there;
            }

            $row->state === PressJob::CANCELLED && throw new PressException('state', ['state' => $row->stateLabel()]);
            (int) $row->price_paisa > 0 || throw new PressException('price', [], 'price');
            $business = Business::query()->findOrFail($row->business_id);
            $quotation = Estimates::quotation($business, [['name' => $row->name, 'spec' => implode(', ', array_filter([$row->size, $row->paper, $row->colours, $row->finishing])), 'qty' => $row->quantity, 'price' => (int) $row->price_paisa]], $row->only(['party_id', 'customer_name', 'mobile']), $userId);
            $order && $quotation = Quotations::order($business, $quotation, $userId);
            $row->forceFill(['quotation_id' => $quotation->getKey(), 'quotation_line' => 1, 'party_id' => $quotation->party_id ?? $row->party_id])->save();
            $row->operation->party_id !== $row->party_id && $row->operation->forceFill(['party_id' => $row->party_id])->save();
            Audit::record('service.press.job.quoted', $row->operation, summary: __('press_jobs.audit.quoted', ['code' => $row->code(), 'number' => $quotation->displayNumber()], 'bn'), business: $business);
            $given->setRawAttributes($row->getAttributes(), true)->setRelation('quotation', $quotation);

            return $quotation;
        });
    }

    /** M46.03 (batch 29) What the proofs of a job come to, called by Proofs with the job locked. */
    public static function consent(PressJob $row, ?string $day, ?string $by): void
    {
        $row->forceFill(['proof_on' => $day, 'proof_by' => $by])->save();
    }

    /** M46.03 An advance agreed for this job; null = as the settings say. */
    public static function agreeAdvance(PressJob $given, ?int $paisa): PressJob
    {
        return DB::transaction(function () use ($given, $paisa) {
            $row = self::lock($given);
            $row->state === PressJob::CANCELLED && throw new PressException('state', ['state' => $row->stateLabel()]);
            $paisa !== null && $row->price_paisa !== null && $paisa > $row->price_paisa && $row->liveQuotation() === null && throw new PressException('advance_more', [], 'advance');

            if ($row->advance_paisa !== $paisa) {
                $changes = ['advance_paisa' => [$row->advance_paisa, $paisa]];
                $row->forceFill(['advance_paisa' => $paisa])->save();
                Audit::record('service.press.job.updated', $row->operation, summary: __('press_jobs.audit.updated', ['code' => $row->code()], 'bn'), changes: $changes, business: Business::query()->findOrFail($row->business_id));
            }

            return $given->setRawAttributes($row->getAttributes(), true);
        });
    }

    /** M46.03 All of it is out, on that day: the state goes on to delivered. Called by Deliveries with the job locked. */
    public static function handedOver(PressJob $row, string $day): void
    {
        in_array($row->state, PressJob::TO_DO, true) && self::move($row, PressJob::READY);
        self::move($row, PressJob::DELIVERED);
        $row->forceFill(['delivered_on' => $day, 'ready_on' => min($day, $row->ready_on->toDateString())])->save();
    }

    /** The job as it is now, for nobody else until the transaction ends. */
    public static function lock(PressJob $given): PressJob
    {
        return PressJob::query()->withoutGlobalScope('business')->whereKey($given->getKey())->lockForUpdate()->firstOrFail()->load(['operation', 'quotation']);
    }

    /** @return Builder<PressJob> */
    public static function query(Business $business): Builder
    {
        return PressJob::query()->withoutGlobalScope('business')->where('press_jobs.business_id', $business->getKey());
    }

    /** By the running number, the number of the operation, the name of the work, the customer or the mobile. @return Builder<PressJob> */
    public static function search(Business $business, string $words): Builder
    {
        $words = trim((string) BanglaInput::digits($words));
        $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');

        return self::query($business)->where(fn ($q) => $q->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(customer_name) like ?', [$like])
            ->orWhereHas('operation', fn ($o) => $o->whereRaw('lower(code) like ?', [$like]))
            ->when(preg_match('/^\d{1,9}$/', $words) === 1, fn ($w) => $w->orWhere('serial', (int) $words))
            ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('mobile', 'like', '%'.$digits.'%')));
    }

    /**
     * What the page of a new job starts with: from a quantity of an estimate, a line of a quotation, or an old job ("আগের মতো").
     *
     * @return array<string, mixed> boxes of the page; [] when there is nothing to take
     */
    public static function start(Business $business, ?string $estimateId, int $option, ?string $quotationId, int $line, ?string $like): array
    {
        if (Str::isUuid($quotationId)) {
            $q = Quotation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->with(['party', 'lines'])->find($quotationId);
            $l = $q?->lines->firstWhere('line_no', $line);

            return $l === null ? [] : ['quotation_id' => (string) $q->getKey(), 'quotation_line' => $line, 'price_paisa' => $l->netPaisa(), 'party_id' => $q->party_id, 'customer_name' => $q->customerName(), 'mobile' => $q->party_id === null ? $q->prospect_mobile : null, 'number' => $q->displayNumber()] + self::spec($q, $l);
        }

        if (Str::isUuid($estimateId)) {
            $e = Estimates::query($business)->find($estimateId);

            return ($price = $e?->prices()[$option] ?? null) === null ? [] : ['estimate_id' => (string) $e->getKey(), 'estimate_option' => $option, 'quantity' => $price['qty'], 'price_paisa' => $price['price'], 'party_id' => $e->party_id, 'customer_name' => $e->customer_name, 'mobile' => $e->party_id === null ? $e->mobile : null, 'number' => $e->number()] + self::ofEstimate($e);
        }

        $old = Str::isUuid($like) ? self::query($business)->find($like) : null;

        return $old === null ? [] : ['number' => $old->number()] + ($old->party_id === null ? $old->only(['customer_name', 'mobile']) : ['party_id' => $old->party_id]) + $old->only(['name', 'kind', 'quantity', 'size', 'paper', 'colours', 'finishing', 'file_place', 'notes', 'price_paisa']);
    }

    /** Live jobs of a quotation by the number of its line. @return array<int, PressJob> */
    public static function ofQuotation(Quotation $quotation): array
    {
        return PressJob::query()->withoutGlobalScope('business')->where('quotation_id', $quotation->getKey())->where('state', '<>', PressJob::CANCELLED)->get()->keyBy('quotation_line')->all();
    }

    /** Has the customer agreed to it, so that work can start? */
    public static function agreed(Quotation $quotation): bool
    {
        return $quotation->status === Quotation::ACCEPTED || $quotation->isOrder();
    }

    /** Other live jobs of the same quotation. */
    private static function sisters(PressJob $row): Builder
    {
        return PressJob::query()->withoutGlobalScope('business')->where('quotation_id', $row->quotation_id)->whereKeyNot($row->getKey())->where('state', '<>', PressJob::CANCELLED);
    }

    /** Where it comes from, locked and checked. @return array{columns: array<string, mixed>, customer: ?array<string, mixed>, there: ?PressJob} */
    private static function source(Business $business, array $data): array
    {
        if (filled($data['quotation_id'] ?? null)) {
            $q = Quotation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereKey($data['quotation_id'])->lockForUpdate()->first() ?? throw new PressException('line', [], 'quotation_id');
            self::agreed($q) || throw new PressException('not_agreed', ['number' => $q->number]);
            $line = QuotationLine::query()->withoutGlobalScope('business')->where('quotation_id', $q->getKey())->where('line_no', (int) ($data['quotation_line'] ?? 0))->first() ?? throw new PressException('line', [], 'quotation_id');
            [$estimate, $option] = Estimates::behind($q, $line) ?? [null, null];

            return ['there' => self::ofQuotation($q)[$line->line_no] ?? null, 'customer' => ['party_id' => $q->party_id, 'customer_name' => $q->prospect_name, 'mobile' => $q->prospect_mobile],
                'columns' => ['quotation_id' => $q->getKey(), 'quotation_line' => $line->line_no, 'price_paisa' => $line->netPaisa(), 'estimate_id' => $estimate?->getKey(), 'estimate_option' => $option]];
        }

        if (filled($data['estimate_id'] ?? null)) {
            $row = Str::isUuid($data['estimate_id']) ? Estimates::query($business)->whereKey($data['estimate_id'])->lockForUpdate()->with('quotation')->first() : null;
            $row !== null && isset($row->prices()[(int) ($data['estimate_option'] ?? 0)]) || throw new PressException('option', [], 'estimate_id');
            // With a quotation the job comes from there, once the customer has agreed.
            ($q = $row->liveQuotation()) !== null && throw new PressException('not_agreed', ['number' => $q->number]);

            return ['there' => null, 'customer' => null, 'columns' => ['estimate_id' => $row->getKey(), 'estimate_option' => (int) ($data['estimate_option'] ?? 0)]];
        }

        return ['there' => null, 'customer' => null, 'columns' => []];
    }

    /** A name that became a customer when the quotation was ordered: the job belongs to that customer too. */
    private static function adopt(PressJob $row): void
    {
        if ($row->party_id === null && ($party = $row->liveQuotation()?->party_id) !== null) {
            $row->forceFill(['party_id' => $party]);
            $row->operation->forceFill(['party_id' => $party]);
        }
    }

    /** The words of a line: those of the estimate behind it, else its description. @return array<string, mixed> */
    private static function spec(Quotation $q, QuotationLine $line): array
    {
        [$estimate, $option] = Estimates::behind($q, $line) ?? [null, null];
        $qty = intdiv($line->qtyMilli(), 1000);

        if ($estimate !== null) {
            return ['quantity' => $qty > 1 ? $qty : ($estimate->prices()[$option]['qty'] ?? $qty)] + self::ofEstimate($estimate);
        }

        return ['name' => mb_substr((string) $line->description, 0, 120), 'kind' => 'other', 'quantity' => max(1, $qty), 'notes' => mb_strlen((string) $line->description) > 120 ? (string) $line->description : null];
    }

    /** @return array<string, mixed> */
    private static function ofEstimate(PressEstimate $e): array
    {
        $spec = $e->spec();

        return ['name' => $e->name, 'kind' => $e->kind, 'size' => $spec->size(), 'paper' => $spec->paper(), 'colours' => $spec->colours(), 'finishing' => $spec->finishing(), 'notes' => $e->notes];
    }

    /** @return array<string, mixed> */
    private static function columns(array $data): array
    {
        $out = [];

        foreach (self::TEXTS as $key => $most) {
            $text = trim((string) ($data[$key] ?? ''));
            $out[$key] = $text === '' ? null : mb_substr($text, 0, $most);
        }

        $out['name'] === null && throw new PressException('job_name', [], 'name');
        (int) ($data['quantity'] ?? 0) > 0 || throw new PressException('quantity', [], 'quantity');
        in_array($data['kind'] ?? null, PressEstimate::KINDS, true) || throw new PressException('kind', [], 'kind');
        $proof = filled($data['proof_on'] ?? null) ? (string) $data['proof_on'] : null;
        $proof !== null && $proof > PressSettings::today() && throw new PressException('proof_future', [], 'proof_on');

        return $out + ['kind' => $data['kind'], 'quantity' => (int) $data['quantity'], 'urgent' => (bool) ($data['urgent'] ?? false), 'proof_on' => $proof] + (array_key_exists('price_paisa', $data) ? ['price_paisa' => $data['price_paisa']] : []);
    }

    /** The day of delivery: from today on, unless it stays what it was. @return array{due_on: string, due_time: ?string} */
    private static function due(array $data, ?PressJob $row): array
    {
        $day = filled($data['due_on'] ?? null) ? (string) $data['due_on'] : throw new PressException('due', [], 'due_on');
        [$today, $most] = [PressSettings::today(), (int) PressSettings::get('due_days_max')];

        if ($day !== $row?->due_on?->toDateString()) {
            $day < $today && throw new PressException('due_past', [], 'due_on');
            $day > CarbonImmutable::parse($today)->addDays($most)->toDateString() && throw new PressException('due_far', ['n' => Display::number($most)], 'due_on');
        }

        return ['due_on' => $day, 'due_time' => filled($data['due_time'] ?? null) ? (string) $data['due_time'] : null];
    }

    private static function title(PressJob $row): string
    {
        return mb_substr($row->serial.' '.$row->name.', '.$row->customer_name, 0, 120);
    }
}
