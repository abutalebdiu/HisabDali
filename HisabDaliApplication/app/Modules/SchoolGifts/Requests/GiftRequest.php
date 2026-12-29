<?php

namespace App\Modules\SchoolGifts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Requests\AsksWho;
use App\Modules\SchoolGifts\Models\SchoolGift;
use App\Modules\SchoolGifts\Support\Gifts;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M73.05 Money somebody gives to a school or madrasa. Added by hand (batch 43). */
class GiftRequest extends FormRequest
{
    use AsksWho;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'day'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village', 'words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->tidyWho();
    }

    public function rules(): array
    {
        return $this->whoRules() + [
            'kind' => ['required', Rule::in(SchoolGift::KINDS)],
            'amount' => ['required', ...FieldRules::money()],
            'account_id' => ['required', 'uuid'],
            // A fund, "auto" (the one that fits the kind) or empty for the general one.
            'fund_id' => $this->input('fund_id') === Gifts::AUTO ? ['string'] : ['nullable', 'uuid'],
            'zakat_yes' => ['nullable', 'boolean'],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'hide_name' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('school_gifts.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('amount')), 'fund_id' => $this->has('fund_id') ? (string) $this->validated('fund_id') : Gifts::AUTO, 'zakat_yes' => $this->boolean('zakat_yes')] + $this->safe()->except(['amount', 'fund_id', 'zakat_yes']);
    }
}
