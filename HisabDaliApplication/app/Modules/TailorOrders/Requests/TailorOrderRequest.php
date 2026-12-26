<?php

namespace App\Modules\TailorOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\TailorMeasures\Requests\SealsFigures;
use App\Modules\TailorMeasures\Support\TailorSettings;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M62.02 An order as the page sends it: a new one with rows, or a change with lines by their id. Charges, rights and measurements are checked again by Orders. Added by hand (batch 37). */
class TailorOrderRequest extends FormRequest
{
    use SealsFigures;

    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.pieces', 'lines.*.price', 'lines.*.cloth_qty', 'lines.*.cloth_rate', 'urgent_sum', 'discount_value', 'paid'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'notes', 'lines.*.for_whom', 'lines.*.model', 'lines.*.cloth_words', 'lines.*.sit'];
    }

    public function rules(): array
    {
        $money = ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'];

        return [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'lines' => ['nullable', 'array', 'max:'.TailorSettings::get('lines_max')],
            'lines.*' => ['array'],
            // A new order: what is written in a row without clothes is not left out without a word (only "more" and "boxes" may).
            'lines.*.garment_id' => ['nullable', 'uuid', ...($this->isMethod('POST') && ! $this->boolean('more') && ! $this->boolean('boxes') ? ['required_with:lines.*.for_whom,lines.*.price,lines.*.model,lines.*.cloth_words,lines.*.cloth_item_id,lines.*.cloth_qty'] : [])],
            'lines.*.for_whom' => ['nullable', ...FieldRules::shortText(60)],
            'lines.*.pieces' => ['nullable', ...FieldRules::count(0, (int) TailorSettings::get('pieces_max'))],
            'lines.*.price' => $money,
            'lines.*.model' => ['nullable', ...FieldRules::shortText(300)],
            'lines.*.cloth' => ['nullable', 'string', 'in:own,shop'],
            'lines.*.cloth_words' => ['nullable', ...FieldRules::shortText(200)],
            'lines.*.swatch' => ['nullable', 'boolean'],
            'lines.*.cloth_item_id' => ['nullable', 'uuid'],
            'lines.*.cloth_qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999'],
            'lines.*.cloth_rate' => $money,
            'lines.*.figures' => ['nullable', 'array', 'max:40'],
            'lines.*.figures.*' => ['nullable', 'string', 'max:12'],
            'lines.*.sit' => ['nullable', ...FieldRules::shortText(100)],
            'trial_on' => ['nullable', 'date_format:Y-m-d'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'urgent' => ['nullable', 'boolean'],
            'urgent_sum' => $money,
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'discount_value' => $money,
            'notes' => ['nullable', 'string', 'max:500'],
            'paid' => $money,
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'override_reason' => ['nullable', ...FieldRules::shortText(200)],
            'sms_ok' => ['nullable', 'boolean'],
        ];
    }

    /** As Orders::create() takes it; rows without clothes are left out. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach ((array) ($v['lines'] ?? []) as $at => $row) {
            if (filled($row['garment_id'] ?? null)) {
                $lines[] = ['at' => $at, 'garment_id' => strtolower($row['garment_id']), 'for_whom' => $row['for_whom'] ?? null, 'pieces' => filled($row['pieces'] ?? null) ? (int) $row['pieces'] : 1, 'cloth' => $row['cloth'] ?? 'own', 'cloth_item_id' => $row['cloth_item_id'] ?? null, 'cloth_qty' => $row['cloth_qty'] ?? null]
                    + $this->words($row) + (filled($row['cloth_rate'] ?? null) ? ['cloth_rate_paisa' => Money::toPaisa((string) $row['cloth_rate'])] : []);
            }
        }

        return array_intersect_key($v, array_flip(['form_key', 'party_id', 'name', 'mobile', 'same_person', 'account_id'])) + ['lines' => $lines, 'amount' => $v['paid'] ?? null] + $this->terms($v);
    }

    /** As Orders::change() takes it. @return array<string, mixed> */
    public function changes(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach ((array) ($v['lines'] ?? []) as $id => $row) {
            $lines[(string) $id] = $this->words($row) + (filled($row['pieces'] ?? null) ? ['pieces' => (int) $row['pieces']] : []);
        }

        return ['lines' => $lines] + $this->terms($v);
    }

    /** @return array<string, mixed> */
    private function words(array $row): array
    {
        return ['model' => $row['model'] ?? null, 'cloth_words' => $row['cloth_words'] ?? null, 'swatch' => ! empty($row['swatch']), 'figures' => (array) ($row['figures'] ?? []), 'sit' => $row['sit'] ?? null] + (filled($row['price'] ?? null) ? ['price_paisa' => Money::toPaisa((string) $row['price'])] : []);
    }

    /** @return array<string, mixed> */
    private function terms(array $v): array
    {
        return ['trial_on' => $v['trial_on'] ?? null, 'due_on' => $v['due_on'] ?? null, 'urgent' => ! empty($v['urgent']), 'urgent_paisa' => filled($v['urgent_sum'] ?? null) ? Money::toPaisa((string) $v['urgent_sum']) : 0, 'discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null, 'notes' => $v['notes'] ?? null, 'override_reason' => $v['override_reason'] ?? null,
            'own_price' => Access::allows('commerce.tailoring.order.manage'), 'own_figures' => Access::allowsAll(['commerce.tailoring.measure.view', 'commerce.tailoring.measure.manage'])];
    }

    public function attributes(): array
    {
        $words = (array) __('tailor_orders.fields');

        return $words + collect(['garment_id', 'for_whom', 'pieces', 'price', 'model', 'cloth', 'cloth_words', 'cloth_item_id', 'cloth_qty', 'cloth_rate', 'sit', 'figures.*'])->mapWithKeys(fn (string $f) => ['lines.*.'.$f => $words[$f === 'figures.*' ? 'figures' : $f]])->all();
    }
}
