<?php

namespace App\Modules\ServiceOffices\Models;

use App\Modules\ServiceBills\Models\ServiceBillPayment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M81.16 Money an office paid one provider for several bills at once; its shares are ServiceBillPayment. Written only by Support\OfficePays. Added by hand (batch 48). */
class OfficePayment extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_office_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'taken_at' => 'datetime', 'undone_at' => 'datetime'];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(ServiceOffice::class, 'service_office_id');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ServiceBillPayment::class, 'service_office_payment_id')->orderBy('taken_at')->orderBy('id');
    }

    public function auditType(): string
    {
        return 'service_office_payment';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
