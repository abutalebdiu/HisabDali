<?php

namespace App\Modules\CityBus\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M40.03 Tickets sold: so many at a fare, a stretch of a ticket book, or one sum; of a round or of the whole day. Written only by Sheets. Added by hand (batch 26). */
class BusTicket extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const FARE = 'fare';

    public const BOOK = 'book';

    public const SUM = 'sum';

    protected $table = 'bus_tickets';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected $attributes = ['returned' => 0];

    protected function casts(): array
    {
        return ['fare_paisa' => 'integer', 'first_no' => 'integer', 'last_no' => 'integer', 'returned' => 'integer', 'count' => 'integer', 'amount_paisa' => 'integer'];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(BusSheet::class, 'bus_sheet_id')->withoutGlobalScope('business');
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(BusRound::class, 'bus_round_id')->withoutGlobalScope('business');
    }
}
