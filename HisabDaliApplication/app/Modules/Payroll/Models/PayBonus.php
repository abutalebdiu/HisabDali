<?php

namespace App\Modules\Payroll\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M79.08 A bonus: for a festival, attendance, good work or something else. Written only by Bonuses. Added by hand (batch 19). */
class PayBonus extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['festival', 'attendance', 'performance', 'other'];

    public const WAYS = ['percent_basic', 'percent_gross', 'fixed'];

    protected $table = 'pay_bonuses';

    protected $guarded = ['*'];

    protected $attributes = ['kind' => 'festival', 'pay_with' => 'own', 'way' => 'percent_basic', 'for_all' => true, 'employee_ids' => '[]', 'min_months' => 0, 'shorter' => 'none', 'max_absent' => 0, 'max_late' => 0];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'value' => 'integer', 'for_all' => 'boolean', 'employee_ids' => 'array', 'min_months' => 'integer', 'max_absent' => 'integer', 'max_late' => 'integer', 'cancelled_at' => 'datetime'];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(PayRun::class, 'pay_bonus_id')->withoutGlobalScope('business');
    }

    public function auditType(): string
    {
        return 'pay_bonus';
    }

    public function auditLabel(): string
    {
        return (string) $this->getAttribute('name');
    }
}
