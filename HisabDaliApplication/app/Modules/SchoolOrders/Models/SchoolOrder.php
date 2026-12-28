<?php

namespace App\Modules\SchoolOrders\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Quotations\Models\Quotation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M66.03 What a school adds to an ordinary sales order (M12.07). Written only by Support\SchoolOrders. Added by hand (batch 39). */
class SchoolOrder extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'school_orders';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['needed_by' => 'date:Y-m-d', 'ended_on' => 'date:Y-m-d', 'year' => 'integer'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class)->withoutGlobalScope('business');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SchoolOrderLine::class)->withoutGlobalScope('business');
    }

    public function number(): string
    {
        return (string) $this->quotation?->displayNumber();
    }

    public function isCancelled(): bool
    {
        return $this->quotation?->status === Quotation::CANCELLED;
    }

    public function auditType(): string
    {
        return 'school_order';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
