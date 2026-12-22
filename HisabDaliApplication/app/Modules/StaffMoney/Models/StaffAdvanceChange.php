<?php

namespace App\Modules\StaffMoney\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.06 A change of an advance's plan: a month put off, or another instalment. Never changed or deleted. Written only by Advances. Added by hand (batch 19). */
class StaffAdvanceChange extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const UPDATED_AT = null;

    public const PUT_OFF = 'put_off';

    public const INSTALMENT = 'instalment';

    protected $table = 'staff_advance_changes';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['old_paisa' => 'integer', 'new_paisa' => 'integer', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
