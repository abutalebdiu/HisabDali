<?php

namespace App\Modules\CodRemits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\CodRemits\Models\CodRemitLine;
use App\Modules\CodRemits\Support\CodRemitSettings;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;

/** M18.07 What came for each order of a draft, the charges and what really came into the account. Added by hand (batch 16). */
class RemitUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['came', 'other_charge', 'lines.*.handed', 'lines.*.charge'];
    }

    protected function textFields(): array
    {
        return ['reference', 'note', 'lines.*.note'];
    }

    public function rules(): array
    {
        $oneOf = fn (array $options) => FieldRules::oneOf(array_map(strval(...), array_keys($options)));
        $max = (int) CodRemitSettings::get('max_lines');

        return [
            'remitted_on' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', ...$oneOf(MoneyAccounts::options())],
            'reference' => ['nullable', ...FieldRules::shortText(60)],
            'note' => ['nullable', ...FieldRules::shortText(500)],
            'came' => ['required', ...FieldRules::moneyOrZero()],
            'other_charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'charge_category_id' => ['nullable', ...$oneOf(CategoryVouchers::categoryOptions('expense'))],
            'extra_category_id' => ['nullable', ...$oneOf(CategoryVouchers::categoryOptions('income'))],
            'lines' => ['nullable', 'array', 'max:'.$max],
            'lines.*.handed' => ['required', ...FieldRules::moneyOrZero()],
            'lines.*.charge' => ['nullable', ...FieldRules::moneyOrZero()],
            'lines.*.reason' => ['nullable', ...FieldRules::oneOf(CodRemitLine::REASONS)],
            'lines.*.note' => ['nullable', ...FieldRules::shortText(200)],
            'add' => ['nullable', 'array', 'max:'.$max],
            'add.*' => ['uuid'],
            'drop' => ['nullable', 'array', 'max:'.$max],
            'drop.*' => ['uuid'],
            'do' => ['nullable', 'in:save,confirm'],
        ];
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        $data = $this->validated();

        return [
            'remitted_on' => $data['remitted_on'], 'account_id' => $data['account_id'], 'reference' => ($data['reference'] ?? null) ?: null, 'note' => ($data['note'] ?? null) ?: null, 'came_paisa' => self::paisa($data['came']),
            'other_charge_paisa' => self::paisa($data['other_charge'] ?? null), 'charge_category_id' => ($data['charge_category_id'] ?? null) ?: null, 'extra_category_id' => ($data['extra_category_id'] ?? null) ?: null,
        ];
    }

    /** @return array<string, array{handed_paisa: int, charge_paisa: int, reason: ?string, note: ?string}> line id => what came */
    public function lines(): array
    {
        return array_map(fn (array $l) => [
            'handed_paisa' => self::paisa($l['handed']), 'charge_paisa' => self::paisa($l['charge'] ?? null), 'reason' => ($l['reason'] ?? null) ?: null, 'note' => ($l['note'] ?? null) ?: null,
        ], (array) ($this->validated()['lines'] ?? []));
    }

    /** @return list<string> */
    public function picked(string $key): array
    {
        return array_values((array) ($this->validated()[$key] ?? []));
    }

    public function attributes(): array
    {
        return ['lines.*.handed' => __('cod_remit.fields.handed'), 'lines.*.charge' => __('cod_remit.fields.charge'), 'lines.*.reason' => __('cod_remit.fields.reason'), 'lines.*.note' => __('cod_remit.fields.line_note')] + (array) __('cod_remit.fields');
    }

    private static function paisa(mixed $taka): int
    {
        return blank($taka) ? 0 : Money::toPaisa((string) $taka);
    }
}
