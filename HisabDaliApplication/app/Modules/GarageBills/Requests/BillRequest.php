<?php

namespace App\Modules\GarageBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\GarageBills\Support\Others;
use App\Modules\GarageJobs\Models\GarageJobConsent;
use App\Modules\GarageJobs\Support\Settings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M84.03 The form of a bill: prices and discounts by line, lines that are not charged, the whole discount, the money, the return of the vehicle; with the warranty and the next service of M84.05. Added by hand (batch 47). */
class BillRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['rates.*', 'discounts.*', 'discount_value', 'paid', ...Others::fields()['numeric']];
    }

    protected function textFields(): array
    {
        return ['taken_by', 'yes_by', 'override_reason'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:'.Settings::get('price_max_taka')];
        $lines = ['nullable', 'array', 'max:'.Settings::get('lines_max')];

        return [
            'form_key' => ['required', 'uuid'], 'rates' => $lines, 'rates.*' => $money, 'discounts' => $lines, 'discounts.*' => $money, 'free' => $lines, 'free.*' => ['nullable', 'boolean'],
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])], 'discount_value' => $money, 'store' => ['nullable', 'uuid', Rule::exists('stock_locations', 'id')->where('business_id', CurrentBusiness::id())->where('status', 'active')],
            'paid' => $money, 'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'rest' => ['nullable', 'string', 'in:back,later,keep'], 'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'yes_how' => ['nullable', ...FieldRules::oneOf(GarageJobConsent::HOW)], 'yes_by' => ['nullable', ...FieldRules::shortText(60)], 'deliver' => ['nullable', 'boolean'], 'taken_by' => ['nullable', ...FieldRules::shortText(60)],
        ] + Others::fields()['rules'];
    }

    public function attributes(): array
    {
        $words = (array) __('garage_bills.fields');

        return $words + ['rates.*' => $words['rate'], 'discounts.*' => $words['line_discount']] + Others::fields()['names'];
    }

    /** As JobMoney::bill() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach (array_keys((array) ($v['rates'] ?? []) + (array) ($v['free'] ?? []) + (array) ($v['discounts'] ?? [])) as $id) {
            $rate = $v['rates'][$id] ?? null;
            // The box stands on the page for every line: not ticked = charged.
            $lines[$id] = ['free' => ! empty($v['free'][$id])] + (filled($rate) ? ['rate_paisa' => Money::toPaisa((string) $rate)] : []) + ['discount_type' => 'amount', 'discount_value' => $v['discounts'][$id] ?? null];
        }

        $rest = (string) ($v['rest'] ?? 'later');

        return [
            'form_key' => $v['form_key'], 'lines' => $lines, 'discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null, 'store' => $v['store'] ?? null, 'amount' => $v['paid'] ?? null, 'account_id' => $v['account_id'] ?? null,
            // An advance is kept only by who may take a bill back too.
            'rest' => $rest === 'keep' && ! Access::allows('service.garage.bill.manage') ? 'later' : $rest, 'override_reason' => $v['override_reason'] ?? null,
            'yes_how' => $v['yes_how'] ?? null, 'yes_by' => $v['yes_by'] ?? null, 'deliver' => ! empty($v['deliver']), 'taken_by' => $v['taken_by'] ?? null, 'warranty' => $v['warranty'] ?? [], 'reminder' => $v['reminder'] ?? [],
        ];
    }
}
