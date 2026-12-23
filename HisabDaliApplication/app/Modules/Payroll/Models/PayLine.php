<?php

namespace App\Modules\Payroll\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Hr\Models\Employee;
use App\Modules\Parties\Models\Party;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M79.05 One employee in a pay run; approved, it is the payslip (M79.07). Written only by PayRuns and Payslips. Added by hand (batch 19). */
class PayLine extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'pay_lines';

    protected $guarded = ['*'];

    protected $attributes = ['facts' => '{}', 'inputs' => '{}', 'items' => '[]', 'warnings' => '[]', 'gross_paisa' => 0, 'cut_paisa' => 0, 'kept_paisa' => 0, 'advance_paisa' => 0, 'net_paisa' => 0];

    protected function casts(): array
    {
        return [
            'facts' => JsonObject::class, 'inputs' => JsonObject::class, 'items' => 'array', 'warnings' => 'array',
            'gross_paisa' => 'integer', 'cut_paisa' => 'integer', 'kept_paisa' => 'integer', 'advance_paisa' => 'integer', 'net_paisa' => 'integer', 'sms_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayRun::class, 'pay_run_id')->withoutGlobalScope('business');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    /** @return list<array<string, mixed>> */
    public function side(string $side): array
    {
        return array_values(array_filter((array) $this->items, fn ($i) => $i['side'] === $side));
    }

    public function warns(string $key): bool
    {
        return in_array($key, array_column((array) $this->warnings, 'key'), true);
    }

    public function auditType(): string
    {
        return 'pay_line';
    }

    public function auditLabel(): string
    {
        return trim($this->number.' '.$this->getAttribute('name'));
    }
}
