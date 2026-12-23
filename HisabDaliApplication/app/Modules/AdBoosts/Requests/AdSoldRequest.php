<?php

namespace App\Modules\AdBoosts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M80.09 "Sold": the sum is only for the poster and may stay empty, and so may to whom (M80.15, batch 24: one of the talks about the ad). Added by hand (batch 20). */
class AdSoldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['sold_for'];
    }

    public function rules(): array
    {
        return ['sold_for' => ['nullable', ...array_slice(FieldRules::money(), 0, 2), 'min:1', 'max:'.(int) AdSettings::get('max_price')], 'buyer_chat' => ['nullable', 'uuid']];
    }

    public function paisa(): ?int
    {
        return filled($this->validated('sold_for')) ? Money::toPaisa((string) $this->validated('sold_for')) : null;
    }

    public function attributes(): array
    {
        return ['sold_for' => __('ad_boosts.mine.sold_for'), 'buyer_chat' => __('ad_rating.sold.who')];
    }
}
