<?php

namespace App\Modules\StaffFunds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.10 One line in the register of the provident fund. Written only by PfBook. Added by hand (batch 26). */
class StaffPfRow extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    /** The business holds it: it stands on 2175. */
    public const BOOKS = 'books';

    /** It stands in the bank account of the fund itself, outside the books of the business. */
    public const FUND = 'fund';

    protected $table = 'staff_pf_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'own_paisa' => 'integer', 'business_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayRun::class, 'pay_run_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('staff_pf_rows.undone_at');
    }
}
