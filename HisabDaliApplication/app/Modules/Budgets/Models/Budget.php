<?php

namespace App\Modules\Budgets\Models;

use App\Models\Account;
use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M23.07 One line of the budget of a month: a heading (or everything, when
 * account_id is empty), for the business or for one asset. Written only by
 * Budgets\Support\Budgets. Added by hand (batch 23).
 */
class Budget extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'budgets';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['month' => 'date:Y-m-d', 'amount_paisa' => 'integer'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }
}
