<?php

namespace App\Modules\StaffMoney\Models;

use App\Models\Account;
use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.06 What came back of an advance: taken off a salary (posted by payroll) or paid back in money (posted by Advances). Not live = undone. Written only by Advances. Added by hand (batch 19). */
class StaffAdvanceEntry extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const SALARY = 'salary';

    public const MONEY = 'money';

    protected $table = 'staff_advance_entries';

    protected $guarded = ['*'];

    protected $attributes = ['live' => true];

    protected function casts(): array
    {
        return ['amount_paisa' => 'integer', 'day' => 'date:Y-m-d', 'live' => 'boolean', 'undone_at' => 'datetime'];
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(StaffAdvance::class, 'staff_advance_id')->withoutGlobalScope('business');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withoutGlobalScope('business');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
