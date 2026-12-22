<?php

namespace App\Modules\Hr\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.01 What happened to an employee: joined, on leave, back, left, works again. Written only by Employees. Added by hand (batch 18). */
class EmployeeStep extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'employee_steps';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
