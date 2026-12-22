<?php

namespace App\Modules\Cod\Models;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M18.01 One change of hands of an order's money. Added by hand (batch 14). */
class CodMove extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'cod_moves';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }
}
