<?php

namespace App\Modules\EventGears\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M68.05 One entry of the log of how many of a thing there are; never changed or deleted, a mistake gets its opposite. Added by hand (batch 41). */
class EventGearCount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** More of them, and fewer. */
    public const MORE = ['bought', 'found'];

    public const FEWER = ['broken', 'lost', 'sold'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'change' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
