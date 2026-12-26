<?php

namespace App\Modules\FatCattle\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M59.01 Animals bought together on one day. The sums are in the trades of its animals. Written only by Support\FatBuys. Added by hand (batch 36). */
class FatBuy extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'fat_buys';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['done_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function animals(): HasMany
    {
        return $this->hasMany(FatAnimal::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'fat_buy';
    }

    public function auditLabel(): string
    {
        return (string) $this->done_on?->toDateString();
    }
}
