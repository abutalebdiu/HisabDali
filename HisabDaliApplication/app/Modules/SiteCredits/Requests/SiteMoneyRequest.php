<?php

namespace App\Modules\SiteCredits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M64.02 Money for a site. Added by hand (batch 38). */
class SiteMoneyRequest extends FormRequest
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
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on')]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'], 'done_on' => ['required', ...FieldRules::businessDate()], 'amount' => ['required', ...FieldRules::money()],
            'payment_account_id' => ['required', ...FieldRules::oneOf(array_keys(SalesBook::paymentAccounts(CurrentBusiness::get())))], 'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('site_credits.take.fields'));
    }
}
