<?php

namespace App\Modules\ServiceJobs\Models;

use App\Modules\Items\Models\Item;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.07 One line of a quote: labour, or a part (item_id: out of the provider's own stock). Added by hand (batch 23). */
class ServiceQuoteLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_quote_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'unit_paisa' => 'integer', 'amount_paisa' => 'integer', 'position' => 'integer'];
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(ServiceQuote::class, 'service_quote_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withoutGlobalScope('business');
    }
}
