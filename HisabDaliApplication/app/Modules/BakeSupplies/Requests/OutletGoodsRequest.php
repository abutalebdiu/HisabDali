<?php

namespace App\Modules\BakeSupplies\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BakeSupplies\Support\SupplySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M67.04 What an outlet usually takes and its own prices, from a day on. Added by hand (batch 40). */
class OutletGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['goods.*.price'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['from_on' => is_string($this->input('from_on')) ? trim((string) BanglaInput::digits($this->input('from_on'))) : $this->input('from_on')]);
    }

    public function rules(): array
    {
        $today = CarbonImmutable::parse(SupplySettings::today());

        return ['from_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.SupplySettings::firstDay(), 'before_or_equal:'.$today->addYear()->toDateString()], 'goods' => ['required', 'array', 'max:1000'], 'goods.*' => ['array'], 'goods.*.usual' => ['nullable', 'boolean'], 'goods.*.price' => ['nullable', ...FieldRules::moneyOrZero()]];
    }

    /** @return array<string, array{usual: bool, price: ?int}> */
    public function terms(): array
    {
        return array_map(fn (array $g) => ['usual' => ! empty($g['usual']), 'price' => filled($g['price'] ?? null) && (float) $g['price'] > 0 ? Money::toPaisa((string) $g['price']) : null], (array) $this->validated('goods'));
    }

    public function attributes(): array
    {
        return ['from_on' => __('bake_supplies.fields.from_on'), 'goods.*.price' => __('bake_supplies.fields.price')];
    }
}
