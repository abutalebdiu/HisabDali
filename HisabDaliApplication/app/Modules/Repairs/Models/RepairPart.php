<?php

namespace App\Modules\Repairs\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M63.03 A part for one ticket: out of the stock (it leaves the stock with the bill) or in words. Written by App\Modules\Repairs\Support\Parts. Added by hand (batch 38). */
class RepairPart extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rate_paisa' => 'integer'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class, 'ticket_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function qtyText(): string
    {
        return Display::quantity($this->qty).($this->item ? ' '.$this->item->unitSymbol() : '');
    }
}
