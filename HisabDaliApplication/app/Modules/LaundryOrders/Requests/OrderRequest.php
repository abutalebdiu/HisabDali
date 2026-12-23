<?php

namespace App\Modules\LaundryOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M43.01 An order as the page sends it. lines.*.what is "garment:work", or
 * ":work" for work by the kilo; a row that is written already has line_id
 * instead; empty rows are left out. Prices and rights are checked again by
 * Orders. Added by hand (batch 27).
 */
class OrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.pieces', 'lines.*.price', 'discount_value', 'paid'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'notes', 'lines.*.note'];
    }

    public function rules(): array
    {
        $uuid = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

        return [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['nullable', 'boolean'],
            'trip_id' => ['nullable', 'uuid'],
            'lines' => ['nullable', 'array', 'max:'.LaundrySettings::get('lines_max')],
            'lines.*' => ['array'],
            'lines.*.line_id' => ['nullable', 'uuid'],
            'lines.*.what' => ['nullable', 'string', 'regex:/^('.$uuid.')?:'.$uuid.'$/i'],
            'lines.*.qty' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:9999'],
            'lines.*.pieces' => ['nullable', ...FieldRules::count(0, (int) LaundrySettings::get('pieces_max'))],
            'lines.*.price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'lines.*.note' => ['nullable', ...FieldRules::shortText(200)],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'express' => ['nullable', 'boolean'],
            'express_seen' => ['nullable', 'integer', 'min:0'],
            'discount_type' => ['nullable', ...FieldRules::oneOf(['amount', 'percent'])],
            'discount_value' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'notes' => ['nullable', 'string', 'max:500'],
            'account_id' => ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'paid' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'bill_now' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.LaundrySettings::get('photos')],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->takesMoney() && ! Access::allows('service.laundry.bill.create')) {
                $validator->errors()->add('paid', __('laundry_orders.errors.money_right'));
            }
        }];
    }

    /** Only "show the total": nothing is written. */
    public function looking(): bool
    {
        return $this->boolean('look');
    }

    /** Only more rows. */
    public function wantsMore(): bool
    {
        return $this->boolean('more');
    }

    /** As Orders::create() and change() take it. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $lines = [];

        foreach ((array) ($v['lines'] ?? []) as $row) {
            [$garment, $work] = array_pad(explode(':', strtolower((string) ($row['what'] ?? '')), 2), 2, '');
            $more = ['qty' => (string) ($row['qty'] ?? ''), 'note' => $row['note'] ?? null] + (filled($row['pieces'] ?? null) ? ['pieces' => (int) $row['pieces']] : []) + (filled($row['price'] ?? null) ? ['price_paisa' => Money::toPaisa((string) $row['price'])] : []);

            if (filled($row['line_id'] ?? null)) {
                // Emptied: it goes.
                (float) $more['qty'] > 0 && $lines[] = ['line_id' => $row['line_id']] + $more;
            } elseif ($work !== '') {
                $lines[] = ['garment_id' => $garment ?: null, 'work_id' => $work] + $more;
            }
        }

        return [
            'key' => $v['form_key'] ?? null, 'party_id' => $v['party_id'] ?? null, 'name' => $v['name'] ?? null, 'mobile' => $v['mobile'] ?? null, 'same_person' => (bool) ($v['same_person'] ?? false), 'trip_id' => $v['trip_id'] ?? null,
            'lines' => $lines, 'own_price' => Access::allows('service.laundry.price.manage'), 'due_on' => $v['due_on'] ?? null, 'due_time' => $v['due_time'] ?? null,
            'express' => (bool) ($v['express'] ?? false), 'express_seen' => filled($v['express_seen'] ?? null) ? (int) $v['express_seen'] : null,
            'discount_type' => $v['discount_type'] ?? 'amount', 'discount_value' => $v['discount_value'] ?? null, 'notes' => $v['notes'] ?? null,
        ];
    }

    public function billNow(): bool
    {
        return $this->boolean('bill_now');
    }

    private function takesMoney(): bool
    {
        return $this->billNow() || (float) $this->input('paid') > 0;
    }

    /** Money taken now, as Bills takes it. @return list<array{account_id: ?string, amount: ?string}> */
    public function payments(): array
    {
        $account = $this->validated('account_id');
        $paid = $this->validated('paid');

        if ($account === null || (! $this->billNow() && (float) $paid <= 0)) {
            return [];
        }

        // With the bill an empty amount means all of it, 0 means nothing now.
        return blank($paid) || (float) $paid > 0 ? [['account_id' => $account, 'amount' => blank($paid) ? null : (string) $paid]] : [];
    }

    public function attributes(): array
    {
        $words = (array) __('laundry_orders.fields');

        return $words + ['lines.*.qty' => $words['qty'], 'lines.*.pieces' => $words['pieces'], 'lines.*.price' => $words['price'], 'lines.*.note' => $words['note'], 'lines.*.what' => __('laundry_orders.form.what'), 'photos.*' => $words['photos'], 'account_id' => __('laundry_orders.form.account')];
    }
}
