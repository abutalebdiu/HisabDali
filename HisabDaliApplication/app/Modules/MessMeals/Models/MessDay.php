<?php

namespace App\Modules\MessMeals\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M54.02 A day whose meals somebody has checked. Written by MessMeals\Support\Meals only. Added by hand (batch 33). */
class MessDay extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'mess_days';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'checked_at' => 'datetime'];
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
