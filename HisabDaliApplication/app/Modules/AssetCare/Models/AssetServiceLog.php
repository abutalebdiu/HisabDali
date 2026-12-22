<?php

namespace App\Modules\AssetCare\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\Document;
use App\Models\User;
use App\Models\Voucher;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M33.03 One time a service was done: day, meter, what was done, what it cost. Written only by AssetServices. Added by hand (batch 21). */
class AssetServiceLog extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'asset_service_logs';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'value' => 'float', 'total' => 'float', 'cost_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(AssetService::class, 'asset_service_id')->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('asset_service_logs.undone_at');
    }

    /** What it cost as the books have it: nothing when it was undone or its expense was reversed on the page of expenses. */
    public function costNow(): int
    {
        return $this->undone_at === null && $this->voucher?->status === Voucher::POSTED ? (int) $this->cost_paisa : 0;
    }

    public function isUndone(): bool
    {
        return $this->undone_at !== null;
    }

    public function auditType(): string
    {
        return 'asset_service_log';
    }

    public function auditLabel(): string
    {
        return ($this->service?->name ?? '').' '.$this->done_on?->toDateString();
    }
}
