<?php

namespace App\Modules\CoopMembers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CoopMembers\Support\CoopSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M49.01 The rules of an association: what it is, the admission fee and the shares. Added by hand (batch 30). */
class RulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['fee', 'price', 'shares_least', 'shares_most'];
    }

    protected function textFields(): array
    {
        return ['reg_number', 'licence_words'];
    }

    public function rules(): array
    {
        $sum = ['nullable', ...FieldRules::money(), 'max:'.CoopSettings::get('money_max')];
        $count = ['nullable', ...FieldRules::count(1, (int) CoopSettings::get('shares_max'))];

        return [
            'kind' => ['nullable', Rule::in(CoopSettings::KINDS)],
            'reg_number' => ['nullable', ...FieldRules::shortText(60)], 'reg_on' => ['nullable', ...FieldRules::businessDate()], 'licence_words' => ['nullable', ...FieldRules::longText(300)],
            'fee' => $sum, 'price' => $sum, 'price_from' => ['nullable', ...FieldRules::planDate()],
            'shares_least' => $count, 'shares_most' => $count, 'share_parts' => ['nullable', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $d = $v->getData();
            filled($d['price'] ?? null) !== filled($d['price_from'] ?? null) && filled($d['price'] ?? null) && $v->errors()->add('price_from', (string) __('coop_members.errors.price_pair'));
            $last = collect($this->prices())->max('from');
            filled($d['price'] ?? null) && filled($d['price_from'] ?? null) && $last !== null && $d['price_from'] < $last && $v->errors()->add('price_from', (string) __('coop_members.errors.price_from'));
            filled($d['shares_least'] ?? null) && filled($d['shares_most'] ?? null) && (int) $d['shares_most'] < (int) $d['shares_least'] && $v->errors()->add('shares_most', (string) __('coop_members.errors.most_less'));
        }];
    }

    public function attributes(): array
    {
        return (array) __('coop_members.fields');
    }

    /** What CoopSettings::save() takes. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $prices = $this->prices();

        // The same day again puts the price of that day right.
        if (filled($v['price'] ?? null)) {
            $prices = collect($prices)->reject(fn (array $p) => $p['from'] === $v['price_from'])->push(['from' => $v['price_from'], 'paisa' => Money::toPaisa((string) $v['price'])])->sortBy('from')->values()->all();
        }

        $int = fn (string $k) => blank($v[$k] ?? null) ? null : (int) $v[$k];

        return [
            'kind' => $v['kind'] ?? null, 'reg_number' => $v['reg_number'] ?? null, 'reg_on' => $v['reg_on'] ?? null, 'licence_words' => $v['licence_words'] ?? null,
            'fee_paisa' => blank($v['fee'] ?? null) ? null : Money::toPaisa((string) $v['fee']), 'share_prices' => $prices,
            'shares_least' => $int('shares_least'), 'shares_most' => $int('shares_most'), 'share_parts' => $this->boolean('share_parts'),
        ];
    }

    /** @return list<array{from: string, paisa: int}> */
    private function prices(): array
    {
        return array_values((array) CoopSettings::of(CurrentBusiness::get())['share_prices']);
    }
}
