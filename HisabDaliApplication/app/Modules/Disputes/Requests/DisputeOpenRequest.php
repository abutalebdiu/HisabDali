<?php

namespace App\Modules\Disputes\Requests;

use App\Modules\Disputes\Models\Dispute;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M20.02 What the buyer wants: goods back, a part of the price, or all of it; from the buyer or, out of a complaint, from HisabDali. Added by hand (batch 16). */
class DisputeOpenRequest extends DisputeWordsRequest
{
    protected function numericFields(): array
    {
        return ['wants_amount', 'lines.*'];
    }

    public function rules(): array
    {
        return [
            'wants' => ['required', ...FieldRules::oneOf(Dispute::WANTS)],
            'wants_amount' => ['nullable', 'required_if:wants,'.Dispute::PART, ...FieldRules::money()],
            'lines' => ['nullable', 'array', 'max:50'],
            'lines.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
        ] + parent::rules();
    }

    public function messages(): array
    {
        return ['wants_amount.required_if' => __('dispute.errors.how_much')];
    }

    public function paisa(): ?int
    {
        return $this->validated('wants') === Dispute::PART ? Money::toPaisa((string) $this->validated('wants_amount')) : null;
    }

    /** @return array<string, int> order line id => thousandths of its unit */
    public function lines(): array
    {
        return array_map(fn ($qty) => Num::parse((string) $qty, Num::QTY), array_filter((array) $this->validated('lines'), filled(...)));
    }
}
