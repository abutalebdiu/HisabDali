<?php

namespace App\Modules\MosqueDonations\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Models\MosqueDonation;
use App\Modules\MosqueDonations\Support\Donations;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M48.02 Money somebody gives. Added by hand (batch 30). */
class GiftRequest extends FormRequest
{
    use AsksWho;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'village', 'words', 'kind_words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->tidyWho();
    }

    public function rules(): array
    {
        return $this->whoRules() + [
            'kind' => ['required', Rule::in(MosqueDonation::GIVEN)],
            'kind_words' => $this->input('kind') === MosqueDonation::OTHER ? ['required', ...FieldRules::shortText(60)] : ['exclude'],
            'amount' => ['required', ...FieldRules::money()],
            'account_id' => ['required', 'uuid'],
            'fund_id' => ['nullable', Rule::when($this->input('fund_id') !== Donations::AUTO, 'uuid')],
            'operation_id' => ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'hide_name' => ['nullable', 'boolean'],
            'zakat_yes' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('mosque_donations.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        // A page without the choice of a fund (none is kept apart) sends no field: then the kind decides.
        return ['paisa' => Money::toPaisa((string) $this->validated('amount')), 'fund_id' => $this->has('fund_id') ? $this->validated('fund_id') : Donations::AUTO] + $this->safe()->except(['amount', 'fund_id']);
    }
}
