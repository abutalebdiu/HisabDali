<?php

namespace App\Modules\LaundryClaims\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryClaims\Models\LaundryClaim;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SaleBuilder;
use App\Support\FieldRules;

/** M43.05 What happened to a piece of clothes. Added by hand (batch 27). */
class LaundryClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['worth', 'age_months'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'piece_id' => ['nullable', 'uuid', 'required_without:line_id'],
            'line_id' => ['nullable', 'uuid'],
            'kind' => ['required', ...FieldRules::oneOf(LaundryClaim::KINDS)],
            'seen_on' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(500)],
            'worth' => ['nullable', ...FieldRules::money()],
            'age_months' => ['nullable', ...FieldRules::count(0, 600)],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('laundry_claims.fields') + ['piece_id' => __('laundry_claims.piece')];
    }

    /** @return array<string, mixed> for Claims::open, without the picture */
    public function details(): array
    {
        $v = $this->validated();

        return ['form_key' => $v['form_key'], 'piece_id' => $v['piece_id'] ?? null, 'line_id' => $v['line_id'] ?? null, 'kind' => $v['kind'], 'seen_on' => $v['seen_on'], 'note' => $v['note'] ?? null,
            'worth_paisa' => filled($v['worth'] ?? null) ? Money::toPaisa(SaleBuilder::taka($v['worth'])) : null, 'age_months' => filled($v['age_months'] ?? null) ? (int) $v['age_months'] : null];
    }
}
