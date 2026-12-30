<?php

namespace App\Modules\ServicePlans\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.16 Money for a contract that went from the buyer to the provider by hand, written down by the provider. Never deleted, only undone. Added by hand (batch 48). */
class ContractPayment extends Model
{
    use HasUuids;

    protected $table = 'service_contract_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'amount_paisa' => 'integer', 'taken_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(ServiceContract::class, 'service_contract_id');
    }

    public function taker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }
}
