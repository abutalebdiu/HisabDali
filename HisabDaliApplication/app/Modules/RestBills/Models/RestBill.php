<?php

namespace App\Modules\RestBills\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\RestBills\Support\Bills;
use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestWaiters\Models\RestWaiter;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M82.05 A bill of a restaurant: an ordinary sale of the counter, with the order it belongs to. It stands or falls with the sale. Written by App\Modules\RestBills\Support\Bills. Added by hand (batch 46). */
class RestBill extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'rest_bills';

    protected $guarded = ['*'];

    protected $attributes = ['stands' => true, 'part' => 1];

    protected function casts(): array
    {
        return ['day' => 'date', 'stands' => 'boolean', 'vat_inside' => 'boolean', 'undone_at' => 'datetime', 'food_paisa' => 'integer', 'less_paisa' => 'integer', 'service_paisa' => 'integer', 'vat_paisa' => 'integer', 'service_figure' => 'integer', 'part' => 'integer', 'token' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(RestOrder::class, 'order_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function waiter(): BelongsTo
    {
        return $this->belongsTo(RestWaiter::class, 'waiter_id')->withoutGlobalScope('business');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RestBillLine::class, 'bill_id')->withoutGlobalScope('business');
    }

    public function number(): string
    {
        return (string) $this->voucher?->number;
    }

    /** "টেবিল ৪" or "পার্সেল ২৩", in the language of the page or of the paper it is printed on. */
    public function place(?string $locale = null): string
    {
        $page = app()->getLocale();
        app()->setLocale($locale ?? $page);

        try {
            return $this->order_kind === 'table' && filled($this->table_name) ? Bills::tableTitle((string) $this->table_name) : trim(__('rest_bills.kinds.'.$this->order_kind).' '.\App\Support\Display::number($this->token));
        } finally {
            app()->setLocale($page);
        }
    }
}
