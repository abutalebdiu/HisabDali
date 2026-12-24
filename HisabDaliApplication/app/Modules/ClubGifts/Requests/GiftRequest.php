<?php

namespace App\Modules\ClubGifts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\Ledger\Support\Money;
use App\Modules\MosqueDonations\Requests\AsksWho;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M51.02 Money somebody of the country gives. With a grant chosen, giver and project are those of its terms. Added by hand (batch 31). */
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
        return ['name', 'village', 'words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->tidyWho();
        // The choice of a grant stands on the page for every kind; it counts for one.
        $this->input('kind') === ClubGift::GRANT || $this->merge(['grant_id' => null]);
    }

    public function rules(): array
    {
        return ($this->filled('grant_id') ? [] : $this->whoRules()) + [
            'kind' => ['required', Rule::in(ClubGift::GIVEN)],
            'grant_id' => ['nullable', 'uuid'],
            'amount' => ['required', ...FieldRules::money()],
            'account_id' => ['required', 'uuid'],
            'operation_id' => ['nullable', 'uuid'],
            // A fund, "auto" (that of the grant or the project) or empty for the general one (M51.04, batch 32).
            'fund_id' => $this->input('fund_id') === 'auto' ? ['string'] : ['nullable', 'uuid'],
            'day' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'hide_name' => ['nullable', 'boolean'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('club_gifts.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('amount'))] + ($this->has('fund_id') ? ['fund_id' => (string) $this->validated('fund_id')] : []) + $this->safe()->except(['amount', 'fund_id']);
    }
}
