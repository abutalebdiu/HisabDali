<?php

namespace App\Modules\CityBus\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M40.03 One share of a bus, in hundredths of a percent; without a party the business's own. Written only by Owners. Added by hand (batch 26). */
class BusOwner extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'bus_owners';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['percent_bp' => 'integer'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function name(): string
    {
        return $this->party_id === null ? (string) __('bus_shares.own') : (string) $this->party?->name;
    }
}
