<?php

namespace App\Modules\ServiceWarranty\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.13 One thing on a list of goods; at the end the buyer says whether it arrived. Added by hand (batch 24). */
class GoodsLine extends Model
{
    use HasUuids;

    public const STATES = ['good', 'used', 'marked', 'broken'];

    public const ARRIVED = 'arrived';

    public const RESULTS = [self::ARRIVED, 'missing', 'broken'];

    protected $table = 'service_goods_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'quantity' => 'integer', 'value_paisa' => 'integer'];
    }

    public function list(): BelongsTo
    {
        return $this->belongsTo(GoodsList::class, 'service_goods_list_id');
    }
}
