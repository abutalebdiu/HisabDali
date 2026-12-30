<?php

namespace App\Modules\Hatchery\Requests;

use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\LivestockBooks\Requests\TradeRequest;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.05 What the forms of the hatchery share: days in Bangla digits, a pond or a place, who pays and how. Added by hand (batch 47). */
trait ReadsHatch
{
    /** @param list<string> $fields */
    private function readDays(array $fields): void
    {
        foreach ($fields as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }
    }

    /** @return array<string, mixed> */
    private function placeRules(): array
    {
        return ['livestock_unit_id' => ['nullable', 'uuid', Rule::exists('livestock_units', 'id')->where('business_id', CurrentBusiness::id())->where('form', 'pond')], 'place' => ['nullable', ...FieldRules::shortText(80)]];
    }

    /** @param list<string> $pays @return array<string, mixed> */
    private function moneyRules(array $pays, string $required = 'required'): array
    {
        return [
            'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'party_name' => Access::allows(TradeRequest::PARTY_KEY) ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
            'pay' => [$required, ...FieldRules::oneOf($pays)],
            'paid' => $this->input('pay') === 'part' ? ['required', ...FieldRules::money()] : ['exclude'],
            'payment_account_id' => ['nullable', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))],
        ];
    }

    /** @param array<string, mixed> $v @return array<string, mixed> */
    private function paying(array $v): array
    {
        return ['party_id' => ($v['party_id'] ?? null) ?: null, 'party_name' => ($v['party_name'] ?? null) ?: null, 'pay' => ($v['pay'] ?? null) ?: 'now', 'paid_paisa' => $this->paisa($v['paid'] ?? null), 'payment_account_id' => ($v['payment_account_id'] ?? null) ?: null];
    }

    private function paisa(mixed $taka): int
    {
        return blank($taka) ? 0 : Money::toPaisa((string) $taka);
    }

    private function key(array $v): string
    {
        return strtolower((string) $v['form_key']);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_filter((array) __('hatchery.fields'), is_string(...));
    }
}
