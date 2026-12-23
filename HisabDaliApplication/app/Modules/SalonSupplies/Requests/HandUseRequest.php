<?php

namespace App\Modules\SalonSupplies\Requests;

use App\Modules\SalonSupplies\Support\SupplySettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M42.05 Cosmetics used without a bill. Added by hand (batch 26). */
class HandUseRequest extends RecipeRequest
{
    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        $own = fn (string $table) => ['nullable', 'uuid', Rule::exists($table, 'id')->where('business_id', CurrentBusiness::id())];

        return self::rowRules((int) SupplySettings::get('recipe_max'), true) + [
            'form_key' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'service_id' => $own('salon_services'), 'staff_id' => $own('salon_staff'), 'note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, mixed> as Usage::hand() */
    public function details(): array
    {
        $v = $this->validated();

        return ['day' => (string) $v['day'], 'rows' => $this->rows(), 'service_id' => ($v['service_id'] ?? '') ?: null, 'staff_id' => ($v['staff_id'] ?? '') ?: null, 'note' => ($v['note'] ?? '') ?: null, 'key' => strtolower((string) $v['form_key'])];
    }
}
