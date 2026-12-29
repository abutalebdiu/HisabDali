<?php

namespace App\Modules\HotelAgents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\HotelStays\Models\HotelStay;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M69.05 What was agreed with the agent for one stay, copied when it was booked. What came of it is in the books. Written only by Support\Agents and Support\Commissions. Added by hand (batch 41). */
class HotelAgentStay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['permyriad' => 'integer', 'net_paisa' => 'integer', 'typed_paisa' => 'integer', 'typed_off' => 'boolean'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(HotelAgent::class, 'agent_id')->withoutGlobalScope('business');
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(HotelStay::class, 'stay_id')->withoutGlobalScope('business');
    }
}
