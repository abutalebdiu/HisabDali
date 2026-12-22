<?php

namespace App\Modules\Hr\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.02 One month of a business's attendance: open, or closed with the figures kept as they were. Written only by MonthClose. Added by hand (batch 18). */
class HrMonth extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'hr_months';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'totals' => JsonObject::class];
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function auditType(): string
    {
        return 'hr_month';
    }

    public function auditLabel(): string
    {
        return (string) $this->month;
    }
}
