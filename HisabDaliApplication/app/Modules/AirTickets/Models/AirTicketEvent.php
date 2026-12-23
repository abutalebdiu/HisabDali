<?php

namespace App\Modules\AirTickets\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M44.04 What happened to a ticket after it was sold: void, a refund, other days. One that was undone stays with undone_at. Added by hand (batch 27). */
class AirTicketEvent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const VOIDED = 'void';

    public const REFUND = 'refund';

    public const CHANGE = 'change';

    protected $table = 'air_ticket_events';

    protected $guarded = ['*'];

    protected $attributes = ['was' => '{}', 'became' => '{}'];

    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d', 'airline_paisa' => 'integer', 'charge_paisa' => 'integer', 'own_paisa' => 'integer', 'customer_paisa' => 'integer', 'part' => 'boolean',
            'cost_paisa' => 'integer', 'price_paisa' => 'integer', 'was' => 'array', 'became' => 'array', 'undone_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(AirTicket::class, 'ticket_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('air_ticket_events.undone_at');
    }
}
