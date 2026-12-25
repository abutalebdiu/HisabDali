<?php

namespace App\Modules\FamilyRemits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FamilyRemits\Models\FamilyRemit;
use App\Modules\Ledger\Support\Money;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M53.04 Money that came from abroad: who, when, where to, how much; everything else as one likes. Added by hand (batch 33). */
class FamilyRemitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum', 'incentive', 'foreign_sum', 'fee'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'country', 'by_whom', 'words'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $rows = [];

        foreach (array_slice((array) $this->input('purposes', []), 0, 50, true) as $i => $row) {
            $name = is_scalar($row['name'] ?? null) ? trim((string) BanglaInput::text((string) $row['name'])) : '';
            $sum = is_scalar($row['sum'] ?? null) ? trim((string) BanglaInput::number((string) $row['sum'])) : '';
            ($name === '' && $sum === '') || $rows[$i] = ['name' => $name, 'sum' => $sum];
        }

        $this->merge(['purposes' => $rows]);
    }

    public function rules(): array
    {
        return [
            'sum' => ['required', ...FieldRules::money()],
            'incentive' => ['nullable', ...FieldRules::moneyOrZero()],
            'sender' => ['nullable', 'required_without:new_name', 'string', 'regex:/^[mp]:[0-9a-f-]{36}$/i'],
            'new_name' => ['nullable', 'min:2', ...FieldRules::shortText(80)],
            'day' => ['required', ...FieldRules::businessDate()],
            'account' => ['required', 'uuid'],
            'way' => ['nullable', ...FieldRules::oneOf(FamilyRemit::WAYS)],
            'by_whom' => ['nullable', ...FieldRules::shortText(80)],
            'country' => ['nullable', ...FieldRules::shortText(60)],
            'currency' => ['nullable', 'required_with:foreign_sum,fee', ...FieldRules::oneOf((array) config('hisabdali.family.remit_currencies'))],
            'foreign_sum' => ['nullable', ...FieldRules::money()],
            'fee' => ['nullable', ...FieldRules::moneyOrZero()],
            'words' => ['nullable', ...FieldRules::shortText(200)],
            'purposes' => ['array', 'max:'.(int) config('hisabdali.family.remit_purposes_max', 8)],
            'purposes.*.name' => ['required', ...FieldRules::shortText(60)],
            'purposes.*.sum' => ['required', ...FieldRules::money()],
            'form_key' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return ['sender.required_without' => __('family_remits.errors.sender'), 'sender.regex' => __('family_remits.errors.sender')];
    }

    public function attributes(): array
    {
        $f = (array) __('family_remits.fields');

        return $f + ['purposes.*.name' => $f['purpose'], 'purposes.*.sum' => $f['purpose_sum']];
    }

    /** @return array<string, mixed> what Support\Remits takes; a new name wins over the list */
    public function values(): array
    {
        $v = $this->validated();
        $new = $v['new_name'] ?? null;
        [$kind, $id] = $new === null ? explode(':', strtolower((string) $v['sender']), 2) : ['', null];

        return ['day' => $v['day'], 'account' => $v['account'], 'paisa' => Money::toPaisa((string) $v['sum']), 'incentive_paisa' => filled($v['incentive'] ?? null) && Money::toPaisa((string) $v['incentive']) > 0 ? Money::toPaisa((string) $v['incentive']) : null,
            'member_id' => $kind === 'm' ? $id : null, 'party_id' => $kind === 'p' ? $id : null, 'new_name' => $new, 'words' => $v['words'] ?? null, 'key' => $v['form_key'] ?? null,
            'way' => $v['way'] ?? null, 'by_whom' => ($v['way'] ?? null) === 'hand' ? ($v['by_whom'] ?? null) : null, 'country' => $v['country'] ?? null, 'currency' => $v['currency'] ?? null, 'foreign_sum' => $v['foreign_sum'] ?? null, 'fee' => $v['fee'] ?? null,
            'purposes' => array_values(array_map(fn (array $p) => ['name' => $p['name'], 'paisa' => Money::toPaisa((string) $p['sum'])], $v['purposes'] ?? []))];
    }
}
