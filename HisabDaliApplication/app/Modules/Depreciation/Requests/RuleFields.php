<?php

namespace App\Modules\Depreciation\Requests;

use App\Modules\Depreciation\Models\DepreciationTerm;
use App\Modules\Depreciation\Support\DepreciationSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/** M33.05 The boxes of a rule, on two forms: how, how much a year or for how many years, and what is left at the end. Added by hand (batch 25). */
trait RuleFields
{
    /** @return array<string, list<mixed>> */
    private function ruleRules(): array
    {
        $none = $this->input('method') === DepreciationTerm::NONE;
        $straight = $this->input('method') === DepreciationTerm::STRAIGHT;

        return [
            'method' => ['required', ...FieldRules::oneOf(DepreciationTerm::METHODS)],
            'rate' => $none ? ['exclude'] : ['nullable', $straight ? 'required_without:years' : 'required', ...FieldRules::percent(), 'gt:0'],
            'years' => $straight ? ['nullable', 'numeric', 'decimal:0,2', 'min:0.09', 'max:'.(int) DepreciationSettings::get('years_max')] : ['exclude'],
            'residual' => $none ? ['exclude'] : ['nullable', ...FieldRules::moneyOrZero()],
            'opening' => ['nullable', ...FieldRules::moneyOrZero()],
            'note' => ['nullable', ...FieldRules::shortText((int) DepreciationSettings::get('note'))],
        ];
    }

    /** Years win over a rate that was only proposed. @return array{method: string, rate_bp: ?int, life_months: ?int, residual_paisa: int, opening_paisa: ?int, note: ?string} */
    private function rule(): array
    {
        $v = $this->validated();
        $years = blank($v['years'] ?? null) ? null : (string) $v['years'];

        return ['method' => (string) $v['method'], 'rate_bp' => $years !== null || blank($v['rate'] ?? null) ? null : Num::parse((string) $v['rate'], 2), 'life_months' => $years === null ? null : max(1, Num::mulDiv(Num::parse($years, 2), 12, 100)),
            'residual_paisa' => self::paisa($v['residual'] ?? null) ?? 0, 'opening_paisa' => self::paisa($v['opening'] ?? null), 'note' => $v['note'] ?? null];
    }

    private static function paisa(mixed $taka): ?int
    {
        return blank($taka) ? null : Money::toPaisa((string) $taka);
    }
}
