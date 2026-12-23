<?php

namespace App\Modules\PressJobs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Operation;
use App\Models\User;
use App\Modules\LaundryPrices\Support\LaundryWords;
use App\Modules\Parties\Models\Party;
use App\Modules\PressEstimates\Models\PressEstimate;
use App\Modules\PressSteps\Models\PressJobStep;
use App\Modules\Quotations\Models\Quotation;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M46.01 A job of a printing press; its operation (JB-…) has the same key.
 * Written by App\Modules\PressJobs\Support\Jobs. The price is shown with
 * service.press.estimate.view only. Added by hand (batch 28).
 */
class PressJob extends Model
{
    use BelongsToBusiness;

    /** Order taken, being worked on, ready, handed over, called off. */
    public const PLANNED = 'planned';

    public const ACTIVE = 'active';

    public const READY = 'ready';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    /** Still to be made. */
    public const TO_DO = [self::PLANNED, self::ACTIVE];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['serial' => 'integer', 'quantity' => 'integer', 'due_on' => 'date:Y-m-d', 'urgent' => 'boolean', 'proof_on' => 'date:Y-m-d', 'price_paisa' => 'integer', 'advance_paisa' => 'integer', 'estimate_option' => 'integer', 'quotation_line' => 'integer',
            'started_on' => 'date:Y-m-d', 'ready_on' => 'date:Y-m-d', 'delivered_on' => 'date:Y-m-d', 'cancelled_on' => 'date:Y-m-d'];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(PressEstimate::class)->withoutGlobalScope('business');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withoutGlobalScope('business');
    }

    /** M46.03 (batch 29) The steps of the work, in their order; none for a job that goes without. */
    public function steps(): HasMany
    {
        return $this->hasMany(PressJobStep::class, 'job_id')->withoutGlobalScope('business')->orderBy('sort');
    }

    /** M46.03 Has the customer agreed to the proof (or was it written so by hand)? */
    public function consented(): bool
    {
        return $this->proof_on !== null || $this->proof_by !== null;
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "কাজ ১২": what people say. */
    public function number(): string
    {
        return (string) __('press_jobs.number', ['n' => Display::number($this->serial)]);
    }

    /** "JB-26-SRV0-0012" */
    public function code(): string
    {
        return (string) $this->operation?->code;
    }

    public function stateLabel(): string
    {
        return (string) __('press_jobs.states.'.$this->state);
    }

    /** Can what is written be changed? */
    public function isOpen(): bool
    {
        return in_array($this->state, [self::PLANNED, self::ACTIVE, self::READY], true);
    }

    /** The day, or the hour where one was agreed, is over and it is not ready. */
    public function isLate(): bool
    {
        if (! in_array($this->state, self::TO_DO, true)) {
            return false;
        }

        $now = CarbonImmutable::now('Asia/Dhaka');
        [$day, $today] = [$this->due_on->toDateString(), $now->toDateString()];

        return $day < $today || ($day === $today && $this->due_time !== null && $this->due_time < $now->format('H:i'));
    }

    /** "২৫ ডিসেম্বর ২০২৬, বিকাল ৫:০০" */
    public function dueText(): string
    {
        return Display::date($this->due_on).($this->due_time === null ? '' : ', '.LaundryWords::time($this->due_time));
    }

    /** The quotation that stands; one that was cancelled or refused no longer does. */
    public function liveQuotation(): ?Quotation
    {
        $q = $this->quotation;

        return $q === null || in_array($q->status, [Quotation::CANCELLED, Quotation::REJECTED], true) ? null : $q;
    }

    /** Audit log subject type; the same as the job's operation. */
    public function auditType(): string
    {
        return 'operation';
    }

    public function auditLabel(): string
    {
        return $this->code();
    }
}
