<?php

namespace App\Modules\HotelAgents\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M69.05 An online agent that sends guests: what a party has more. Generated
 * by "php artisan hisab:crud hotel_agents", then hand-edited (batch 41).
 * Written only by Support\Agents.
 */
class HotelAgent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ROOMS = 'rooms';

    public const ALL = 'all';

    public const BASES = [self::ROOMS, self::ALL];

    public const HOTEL = 'hotel';

    public const AGENT = 'agent';

    public const TAKERS = [self::HOTEL, self::AGENT];

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $guarded = ['*'];

    protected $attributes = ['base' => self::ROOMS, 'taker' => self::HOTEL, 'state' => self::OPEN];

    protected function casts(): array
    {
        return ['permyriad' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function isOpen(): bool
    {
        return $this->state === self::OPEN;
    }

    public function label(): string
    {
        return (string) $this->party?->name;
    }

    /** "12.5" of 1250; "" when nothing was agreed. */
    public static function percent(?int $permyriad): string
    {
        return $permyriad === null ? '' : rtrim(rtrim(number_format($permyriad / 100, 2, '.', ''), '0'), '.');
    }

    public function auditType(): string
    {
        return 'hotel_agent';
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
