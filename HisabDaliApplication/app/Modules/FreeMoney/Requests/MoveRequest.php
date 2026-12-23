<?php

namespace App\Modules\FreeMoney\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FreeProjects\Support\Fx;
use App\Support\FieldRules;

/** M47.03 A fee, something bought, a count or an opening; sums in the wallet's own money. Added by hand (batch 29). */
class MoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount', 'rate'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        $kind = (string) $this->route('kind');

        return [
            'form_key' => ['required', 'uuid'],
            // Nothing at all may be counted.
            'amount' => ['required', ...($kind === 'correction' ? FieldRules::moneyOrZero() : FieldRules::money())],
            'rate' => ['nullable', ...Fx::rateRules()],
            'day' => [$kind === 'correction' ? 'nullable' : 'required', ...FieldRules::businessDate()],
            'words' => [in_array($kind, ['correction', 'bought'], true) ? 'required' : 'nullable', ...FieldRules::shortText(150)],
            'project_id' => ['nullable', 'uuid'], 'account_id' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return collect(['amount', 'rate', 'day', 'words', 'project_id', 'account_id'])->mapWithKeys(fn (string $f) => [$f => __('free_money.fields.'.$f)])->all();
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return ['minor' => (int) Fx::minor($this->validated('amount'))] + $this->safe()->except(['amount']);
    }
}
