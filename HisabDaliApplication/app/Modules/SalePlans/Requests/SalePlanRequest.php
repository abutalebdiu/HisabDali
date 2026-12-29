<?php

namespace App\Modules\SalePlans\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalePlans\Support\PlanSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M63.05 A plan as the pages send it: a new one (goods or a sale that is there, down payment, days), money for it, or new days. Sums and rights are looked at again by SalePlans. Added by hand (batch 38). */
class SalePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['items.*.qty', 'items.*.price', 'cash_price', 'down', 'count', 'rows.*.amount', 'amount', 'remind_days', 'first_on', 'rows.*.due_on'];
    }

    protected function mobileFields(): array
    {
        return ['mobile', 'guarantor.mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'guarantor.name', 'note', 'word', 'override_reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'];
        $account = ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')];
        $rows = ['rows' => ['nullable', 'array', 'max:'.(2 * (int) PlanSettings::get('count_max'))], 'rows.*' => ['array'], 'rows.*.due_on' => ['nullable', ...FieldRules::planDate()], 'rows.*.amount' => $money];
        $more = ['remind_days' => ['nullable', ...FieldRules::count(0, (int) PlanSettings::get('remind_max'))], 'note' => ['nullable', 'string', 'max:500'], 'guarantor' => ['nullable', 'array'], 'guarantor.party_id' => ['nullable', 'uuid'], 'guarantor.name' => ['nullable', ...FieldRules::shortText(100)], 'guarantor.mobile' => ['nullable', ...FieldRules::mobile()], 'guarantor.same_person' => ['nullable', 'boolean']];

        return match (true) {
            $this->routeIs('panel.sale_plans.pay') => ['form_key' => ['required', 'uuid'], 'amount' => ['required', ...FieldRules::money(), 'max:9999999.99'], 'account_id' => $account],
            $this->routeIs('panel.sale_plans.update') => $rows + ['word' => ['required', 'string', 'min:3', 'max:200']],
            $this->routeIs('panel.sale_plans.details') => $more,
            default => $rows + $more + [
                'form_key' => ['required', 'uuid'],
                'sale_id' => ['nullable', 'uuid'],
                'party_id' => ['nullable', 'uuid'], 'name' => ['nullable', ...FieldRules::shortText(100)], 'mobile' => ['nullable', ...FieldRules::mobile()], 'same_person' => ['nullable', 'boolean'],
                'items' => ['nullable', 'array', 'max:'.(int) PlanSettings::get('lines')], 'items.*' => ['array'],
                'items.*.number' => ['nullable', 'string', 'max:200'], 'items.*.item_id' => ['nullable', 'uuid'], 'items.*.qty' => ['nullable', ...FieldRules::count(1, 1000)], 'items.*.price' => $money,
                // Only for the eye, beside the price by instalments; never kept.
                'cash_price' => $money,
                'down' => $money, 'account_id' => $account, 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
                'count' => ['nullable', ...FieldRules::count(1, (int) PlanSettings::get('count_max'))], 'freq' => ['nullable', ...FieldRules::oneOf(['weekly', 'monthly'])], 'first_on' => ['nullable', ...FieldRules::planDate()],
                'show' => ['nullable', 'boolean'],
            ],
        };
    }

    /** As SalePlans takes it: the rows in paisa. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $v['rows'] = array_values(array_map(fn (array $r) => ['due_on' => $r['due_on'] ?? null, 'paisa' => filled($r['amount'] ?? null) ? Money::toPaisa((string) $r['amount']) : 0], (array) ($v['rows'] ?? [])));

        return $v;
    }

    public function attributes(): array
    {
        $words = (array) __('sale_plans.fields');

        return $words + collect(['number' => 'items.*.number', 'item_id' => 'items.*.item_id', 'price' => 'items.*.price', 'qty' => 'items.*.qty', 'due_on' => 'rows.*.due_on', 'row_amount' => 'rows.*.amount', 'guarantor_mobile' => 'guarantor.mobile', 'guarantor_name' => 'guarantor.name'])->mapWithKeys(fn ($path, $key) => [$path => $words[$key]])->all();
    }
}
