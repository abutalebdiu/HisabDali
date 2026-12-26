<?php

namespace App\Modules\Warranties\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Items\Models\Item;
use App\Modules\Parties\Models\Party;
use App\Modules\Serials\Models\SerialUnit;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M63.02 A thing a customer brought because of its warranty: here, at the
 * service centre, back, handed over. It is the customer's: never in the stock
 * or the books. Written only by Warranties\Support\Claims. Added by hand
 * (batch 38).
 */
class WarrantyClaim extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const HERE = 'here';

    public const SENT = 'sent';

    public const BACK = 'back';

    public const DONE = 'done';

    public const STATES = [self::HERE, self::SENT, self::BACK, self::DONE];

    public const RESULTS = ['repaired', 'replaced', 'refused', 'shop_new'];

    protected $table = 'warranty_claims';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::HERE, 'has_slip' => false];

    protected function casts(): array
    {
        return ['has_slip' => 'boolean', 'came_on' => 'date', 'sent_on' => 'date', 'back_on' => 'date', 'handed_on' => 'date', 'no' => 'integer'];
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class)->withoutGlobalScope('business');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(SerialUnit::class, 'serial_unit_id')->withoutGlobalScope('business');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function center(): BelongsTo
    {
        return $this->belongsTo(ServiceCenter::class, 'service_center_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'warranty_claim';
    }

    public function auditLabel(): string
    {
        return '#'.$this->no;
    }
}
