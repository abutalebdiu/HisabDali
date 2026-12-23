<?php

namespace App\Modules\StaffFunds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.10 Who takes part in the provident fund, from when until when. Written only by PfBook. Added by hand (batch 26). */
class StaffPfMember extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'staff_pf_members';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['from_on' => 'date:Y-m-d', 'until_on' => 'date:Y-m-d'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }
}
