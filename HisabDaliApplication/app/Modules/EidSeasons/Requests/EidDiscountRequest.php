<?php

namespace App\Modules\EidSeasons\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\EidSeasons\Models\EidDiscount;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M62.05 A discount of a season: for what, how much, which days. Added by hand (batch 38). */
class EidDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['percent', 'off', 'from_on', 'to_on'];
    }

    public function rules(): array
    {
        return [
            'scope' => ['required', ...FieldRules::oneOf(EidDiscount::SCOPES)],
            'category_id' => ['nullable', 'required_if:scope,category', 'uuid'],
            'cloth_good_id' => ['nullable', 'required_if:scope,good', 'uuid'],
            'item_id' => ['nullable', 'required_if:scope,item', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf([EidDiscount::PERCENT, EidDiscount::TAKA])],
            'percent' => ['nullable', 'required_if:kind,percent', ...FieldRules::percent(), 'min:0.01'],
            'off' => ['nullable', 'required_if:kind,taka', ...FieldRules::money()],
            'from_on' => ['nullable', ...FieldRules::planDate()],
            'to_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:from_on'],
            'confirm_below' => ['nullable', 'boolean'],
        ];
    }

    /** As SeasonDiscounts::add() takes it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();

        return ['scope' => $v['scope'], 'category_id' => $v['category_id'] ?? null, 'cloth_good_id' => $v['cloth_good_id'] ?? null, 'item_id' => $v['item_id'] ?? null, 'kind' => $v['kind'], 'from_on' => $v['from_on'] ?? null, 'to_on' => $v['to_on'] ?? null,
            'percent_bp' => $v['kind'] === EidDiscount::PERCENT ? (int) round((float) $v['percent'] * 100) : null, 'off_paisa' => $v['kind'] === EidDiscount::TAKA ? Money::toPaisa((string) $v['off']) : null];
    }

    public function attributes(): array
    {
        return (array) __('eid_seasons.fields');
    }

    public function messages(): array
    {
        return array_fill_keys(['category_id.required_if', 'cloth_good_id.required_if', 'item_id.required_if'], __('eid_seasons.errors.target')) + array_fill_keys(['percent.required_if', 'off.required_if'], __('eid_seasons.errors.how_much'));
    }
}
