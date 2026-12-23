<?php

namespace App\Modules\StaffFunds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\StaffFunds\Models\StaffPfRow;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M79.10 The small forms of the provident fund and gratuity; which fields count follows from the route. Added by hand (batch 26). */
class FundMoneyRequest extends FormRequest
{
    /** Last part of the route name => fields beside the day. */
    private const FIELDS = [
        'join' => [], 'stop' => [], 'join_many' => ['people'], 'opening' => ['own', 'business', 'place', 'key'], 'paid' => ['own', 'business', 'note', 'key'],
        'interest' => ['amount', 'place', 'note', 'key'], 'move' => ['account_id', 'note', 'key'], 'store' => ['note', 'some'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['own', 'business', 'amount'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    /** Joining and stopping have a name of their own for the day. */
    private function dayField(): string
    {
        return ['join' => 'from_on', 'join_many' => 'from_on', 'stop' => 'until_on'][$this->action()] ?? 'day';
    }

    private function action(): string
    {
        return (string) str($this->route()->getName())->afterLast('.');
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(collect($this->only([$this->dayField()]))->map(fn ($v) => is_string($v) ? trim((string) BanglaInput::digits($v)) : $v)->all());
    }

    public function rules(): array
    {
        $all = [
            'people' => ['required', 'array', 'min:1', 'max:1000'], 'own' => ['nullable', ...FieldRules::moneyOrZero()], 'business' => ['nullable', ...FieldRules::moneyOrZero()], 'amount' => ['required', ...FieldRules::money()],
            'place' => ['required', ...FieldRules::oneOf([StaffPfRow::BOOKS, StaffPfRow::FUND])], 'account_id' => ['required', 'uuid'], 'note' => ['nullable', ...FieldRules::shortText(200)], 'key' => ['required', 'uuid'],
            'some' => ['array', 'max:1000'],
        ];
        $rules = array_intersect_key($all, array_flip(self::FIELDS[$this->action()]));

        foreach (['people', 'some'] as $list) {
            isset($rules[$list]) && $rules[$list.'.*'] = ['uuid'];
        }

        return [$this->dayField() => ['required', ...FieldRules::businessDate()]] + $rules;
    }

    public function day(): string
    {
        return (string) $this->validated($this->dayField());
    }

    public function paisa(string $field): int
    {
        return Money::toPaisa((string) ($this->validated($field) ?: '0'));
    }

    public function place(): string
    {
        return (string) $this->validated('place');
    }

    public function note(): ?string
    {
        return $this->validated('note') ?: null;
    }

    public function key(): string
    {
        return strtolower((string) $this->validated('key'));
    }

    public function attributes(): array
    {
        return (array) __('staff_funds.fields');
    }
}
