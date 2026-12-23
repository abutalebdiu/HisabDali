<?php

namespace App\Modules\AirTickets\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Travellers\Models\Traveller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M44.04 One air ticket of one traveller. cost_paisa is what the supplier
 * takes for it: shown only with service.travel.ticket.cost. Written only by
 * Support\Tickets and TicketChanges. Added by hand (batch 27).
 */
class AirTicket extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ISSUED = 'issued';

    public const VOID = 'void';

    public const REFUNDED = 'refunded';

    /** A part was used or can still be used, the rest was given back. */
    public const PART = 'part';

    public const STATES = [self::ISSUED, self::VOID, self::REFUNDED, self::PART];

    protected $table = 'air_tickets';

    protected $guarded = ['*'];

    /** Never in an array or JSON of a page by accident. */
    protected $hidden = ['cost_paisa', 'fare_paisa', 'tax_paisa', 'commission_paisa'];

    protected function casts(): array
    {
        return [
            'no' => 'integer', 'departs_on' => 'date:Y-m-d', 'returns_on' => 'date:Y-m-d', 'fare_paisa' => 'integer', 'tax_paisa' => 'integer', 'commission_paisa' => 'integer',
            'cost_paisa' => 'integer', 'price_paisa' => 'integer', 'matched_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(AirTicketSale::class, 'sale_id')->withoutGlobalScope('business');
    }

    public function traveller(): BelongsTo
    {
        return $this->belongsTo(Traveller::class)->withoutGlobalScope('business');
    }

    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AirTicketEvent::class, 'ticket_id')->withoutGlobalScope('business')->orderBy('created_at')->orderBy('id');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->where('air_tickets.state', '!=', self::VOID);
    }

    public function isVoid(): bool
    {
        return $this->state === self::VOID;
    }

    public function stateLabel(): string
    {
        return (string) __('air_tickets.states.'.$this->state);
    }

    public function auditType(): string
    {
        return 'air_ticket';
    }

    public function auditLabel(): string
    {
        return trim(($this->ticket_number ?? '').' '.$this->name);
    }
}
