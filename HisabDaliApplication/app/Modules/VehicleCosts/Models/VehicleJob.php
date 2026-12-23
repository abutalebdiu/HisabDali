<?php

namespace App\Modules\VehicleCosts\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Document;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\AssetCare\Models\AssetServiceLog;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M37.05 One repair of a vehicle. Written only by VehicleJobs. Added by hand (batch 24). */
class VehicleJob extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'vehicle_jobs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'value' => 'float', 'undone_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VehicleJobLine::class)->withoutGlobalScope('business')->orderBy('line_no');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function serviceLog(): BelongsTo
    {
        return $this->belongsTo(AssetServiceLog::class, 'asset_service_log_id')->withoutGlobalScope('business');
    }

    public function expenseVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'expense_voucher_id')->withoutGlobalScope('business');
    }

    public function partsVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'parts_voucher_id')->withoutGlobalScope('business');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function undoer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('vehicle_jobs.undone_at');
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    /** Is there anything in the books behind it? */
    public function hasVouchers(): bool
    {
        return $this->expense_voucher_id !== null || $this->parts_voucher_id !== null;
    }

    /** What all lines cost together, as written. Needs lines. */
    public function total(): int
    {
        return (int) $this->lines->sum('amount_paisa');
    }

    public function auditType(): string
    {
        return 'vehicle_job';
    }

    public function auditLabel(): string
    {
        return $this->title.' '.$this->done_on?->toDateString();
    }
}
