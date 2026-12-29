<?php

namespace App\Modules\FurnitureGoods\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M71.02 A paper on which logs or planks were measured. Written only by Support\Tallies. Added by hand (batch 42). */
class FurnitureTally extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const LOG = 'log';

    public const PLANK = 'plank';

    protected $table = 'furniture_tallies';

    protected $guarded = ['*'];

    protected $hidden = ['form_key'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'rows' => 'array', 'pieces' => 'integer'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'furniture_tally';
    }

    public function auditLabel(): string
    {
        return (string) $this->day?->toDateString();
    }
}
