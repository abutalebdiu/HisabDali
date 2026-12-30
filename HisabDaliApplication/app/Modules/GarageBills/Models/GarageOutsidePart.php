<?php

namespace App\Modules\GarageBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\GarageJobs\Models\GarageJob;
use App\Modules\GarageJobs\Models\GarageJobLine;
use App\Modules\Parties\Models\Party;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M84.03 A part that was bought at another shop for a job: from whom, what it cost, paid or owed. Written by App\Modules\GarageBills\Support\OutsideParts. Added by hand (batch 47). */
class GarageOutsidePart extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const STANDS = 'stands';

    public const UNDONE = 'undone';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['cost_paisa' => 'integer', 'row_no' => 'integer', 'day' => 'date:Y-m-d', 'undone_at' => 'immutable_datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(GarageJob::class, 'job_id')->withoutGlobalScope('business');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(GarageJobLine::class, 'job_line_id')->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** owed, part (some of it was paid when it was bought) or paid: key of garage_bills.outside. */
    public function payWord(): string
    {
        return match (true) {
            // Several jobs on one form: the money may have reached only the first.
            $this->account_id === null, $this->voucher !== null && (int) $this->voucher->paid_paisa === 0 && (int) $this->voucher->total_paisa > 0 => 'owed',
            $this->voucher !== null && (int) $this->voucher->paid_paisa < (int) $this->voucher->total_paisa => 'part',
            default => 'paid',
        };
    }

    public function stands(): bool
    {
        return $this->state === self::STANDS;
    }

    public function shopName(): string
    {
        return (string) ($this->party?->name ?? $this->shop ?? '');
    }

    public function qtyText(): string
    {
        return Display::quantity((string) $this->qty);
    }
}
