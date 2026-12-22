<?php

namespace App\Modules\Hr\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.02 One change of an attendance row: who, when, from what to what, and why. Never changed or deleted. Added by hand (batch 18). */
class HrAttendanceChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'hr_attendance_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old' => JsonObject::class, 'new' => JsonObject::class, 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
