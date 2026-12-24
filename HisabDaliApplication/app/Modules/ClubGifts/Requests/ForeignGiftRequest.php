<?php

namespace App\Modules\ClubGifts\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ClubGifts\Models\ClubGift;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M51.02 Money from abroad. Whether it may be written at all is asked by Support\Foreign. Added by hand (batch 31). */
class ForeignGiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['words', 'approval_no'];
    }

    public function rules(): array
    {
        $grant = $this->filled('grant_id');

        return [
            'grant_id' => ['nullable', 'uuid'],
            'party_id' => [Rule::requiredIf(! $grant), 'nullable', 'uuid'],
            'operation_id' => [Rule::requiredIf(! $grant), 'nullable', 'uuid'],
            'amount' => ['required', ...FieldRules::money()],
            'day' => ['required', ...FieldRules::businessDate()],
            'approval_no' => ['required', ...FieldRules::shortText(80)],
            'approval_on' => ['required', ...FieldRules::businessDate()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'form_key' => ['required', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('club_foreign.fields') + (array) __('club_gifts.fields');
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return ['kind' => ClubGift::FOREIGN, 'who' => 'known', 'paisa' => Money::toPaisa((string) $this->validated('amount'))] + $this->safe()->except(['amount']);
    }
}
