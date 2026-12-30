<?php

namespace App\Modules\Parties\Models;

use App\Models\Business;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M10.05 A link to one party's account, sent to that party by SMS; written only by Support\StatementLinks. Added by hand (batch 50). */
class PartyStatementLink extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'party_statement_links';

    protected $guarded = ['*'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'stopped_at' => 'datetime'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function owningBusiness(): BelongsTo
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('stopped_at')->where('expires_at', '>', now());
    }
}
