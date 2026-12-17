<?php

namespace App\Modules\Cheques\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.15 One step in a cheque's history (made, edited, deposited, cleared,
 * bounced, returned, cancelled). Only added, never changed. Written by
 * hand (batch 9).
 */
class ChequeEvent extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'cheque_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['on_date' => 'date:Y-m-d'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id')->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
