<?php

namespace App\Modules\StaffFunds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Hr\Models\Employee;
use App\Modules\Payroll\Models\PayRun;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.10 Tax an approved salary kept back. Written only by SalaryKept. Added by hand (batch 26). */
class StaffTaxRow extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'staff_tax_rows';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['pay_paisa' => 'integer', 'tax_paisa' => 'integer', 'undone_at' => 'datetime'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayRun::class, 'pay_run_id')->withoutGlobalScope('business');
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(SalaryTaxYear::class, 'salary_tax_year_id');
    }

    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('undone_at');
    }
}
