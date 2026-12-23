<?php

namespace App\Modules\TravelCosts\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M44.05 What a supplier gives back of a cost and what of it is lost; it counts while its voucher (TQ) stands. Written only by Support\Costs. Added by hand (batch 28). */
class TravelCostBack extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'travel_cost_backs';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['back_paisa' => 'integer', 'due_paisa' => 'integer', 'lost_paisa' => 'integer', 'day' => 'date:Y-m-d'];
    }

    public function cost(): BelongsTo
    {
        return $this->belongsTo(TravelCost::class, 'cost_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stands(): bool
    {
        return (bool) $this->voucher?->isPosted();
    }
}
