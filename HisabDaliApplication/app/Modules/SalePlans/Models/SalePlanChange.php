<?php

namespace App\Modules\SalePlans\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M63.05 A plan as it was before it was changed, and why. Added by hand (batch 38). */
class SalePlanChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'sale_plan_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['rows_before' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
