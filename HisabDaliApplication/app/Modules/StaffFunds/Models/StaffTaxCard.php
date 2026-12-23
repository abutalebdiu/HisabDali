<?php

namespace App\Modules\StaffFunds\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\Hr\Models\Employee;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M79.10 What an employee told for the tax on their salary. Written only by
 * TaxCards. category, dependants and tin read and write as plain text and
 * are encrypted in the table. Added by hand (batch 26).
 */
class StaffTaxCard extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'staff_tax_cards';

    protected $guarded = ['*'];

    protected $attributes = ['is_on' => false, 'investment_paisa' => 0, 'before_income_paisa' => 0, 'before_tax_paisa' => 0];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'investment_paisa' => 'integer', 'before_income_paisa' => 'integer', 'before_tax_paisa' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('business');
    }

    /** What was told for this income year. @return array{investment: int, income: int, tax: int} */
    public function told(string $incomeYear): array
    {
        $now = $this->told_year === $incomeYear;

        return ['investment' => $now ? $this->investment_paisa : 0, 'income' => $now ? $this->before_income_paisa : 0, 'tax' => $now ? $this->before_tax_paisa : 0];
    }

    public function auditType(): string
    {
        return 'staff_tax_card';
    }
}
