<?php

namespace App\Modules\VetVisits\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M78.02 The bill of a visit: an ordinary sale. It stands or falls with the sale. Written by App\Modules\VetVisits\Support\VisitBills. Added by hand (batch 45). */
class VetBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'vet_bills';

    protected $guarded = ['*'];

    protected $attributes = ['stands' => true];

    protected function casts(): array
    {
        return ['stands' => 'boolean', 'undone_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(VetVisit::class, 'visit_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VetBillLine::class, 'bill_id')->withoutGlobalScope('business');
    }
}
