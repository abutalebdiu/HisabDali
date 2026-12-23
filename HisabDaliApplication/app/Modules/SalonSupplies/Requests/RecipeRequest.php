<?php

namespace App\Modules\SalonSupplies\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonSupplies\Support\SupplySettings;
use App\Support\FieldRules;

/** M42.05 What a service uses up on average; empty rows are nothing. Added by hand (batch 26). */
class RecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.qty'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // The number of the row stays, so that a message stands at its own row.
        $this->merge(['rows' => array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && (filled($r['item_id'] ?? null) || filled($r['qty'] ?? null)))]);
    }

    public function rules(): array
    {
        return self::rowRules((int) SupplySettings::get('recipe_max'));
    }

    /** @return array<string, mixed> */
    public static function rowRules(int $most, bool $needed = false): array
    {
        return [
            'rows' => [$needed ? 'required' : 'nullable', 'array', 'max:'.$most],
            'rows.*.item_id' => ['required', 'uuid'],
            'rows.*.qty' => ['required', ...FieldRules::quantity(), 'gt:0', 'max:'.(int) SupplySettings::get('qty_max')],
            'rows.*.unit_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<int, array{item_id: string, qty: string, unit_id: ?string}> */
    public function rows(): array
    {
        return array_map(fn (array $r) => ['item_id' => (string) $r['item_id'], 'qty' => (string) $r['qty'], 'unit_id' => ($r['unit_id'] ?? '') ?: null], (array) ($this->validated('rows') ?? []));
    }

    public function attributes(): array
    {
        $f = (array) __('salon_supplies.fields');

        return $f + ['rows.*.item_id' => $f['item'], 'rows.*.qty' => $f['qty'], 'rows.*.unit_id' => $f['unit']];
    }
}
