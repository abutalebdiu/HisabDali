<?php

namespace App\Modules\ServiceBills\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.09 Money taken for a bill: cash, bKash or Nagad into the provider's hand, or online through HisabDali's gateway. One undone stays and counts no more. Added by hand (batch 23). */
class ServiceBillPayment extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_bill_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'taken_at' => 'datetime', 'undone_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(ServiceBill::class, 'service_bill_id');
    }
}
