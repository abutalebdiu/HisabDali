<?php

namespace App\Modules\Couriers\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.04 One piece of news about a parcel; never changed. Added by hand (batch 17). */
class ParcelStep extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'parcel_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
