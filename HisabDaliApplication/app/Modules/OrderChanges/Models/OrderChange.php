<?php

namespace App\Modules\OrderChanges\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\SellerOrders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M17.08 Real weight or price beside what was ordered; made and moved only by OrderChanges. Added by hand (batch 14). */
class OrderChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const ASKED = 'asked';

    public const DONE = 'done';

    public const REFUSED = 'refused';

    public const LAPSED = 'lapsed';

    public const WITHDRAWN = 'withdrawn';

    public const REASONS = ['weight', 'quality', 'short', 'other'];

    protected $table = 'order_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'lines' => 'array', 'old_total_paisa' => 'integer', 'new_total_paisa' => 'integer', 'needs_yes' => 'boolean',
            'asked_at' => 'datetime', 'answer_by' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class, 'seller_order_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'order_change';
    }

    public function auditLabel(): string
    {
        return (string) $this->order?->number;
    }
}
