<?php

namespace App\Modules\Delivery\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M19.02 One time the goods could not be given. Written by DeliveryTries alone. Added by hand (batch 14). */
class DeliveryTry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const REASONS = ['away', 'no_answer', 'later', 'address', 'other'];

    public $timestamps = false;

    protected $table = 'delivery_tries';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['try_no' => 'integer', 'next_on' => 'date', 'tried_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
