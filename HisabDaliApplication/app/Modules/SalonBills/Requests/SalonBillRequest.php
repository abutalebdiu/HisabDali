<?php

namespace App\Modules\SalonBills\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonBills\Support\BillForm;
use App\Modules\SalonPackages\Requests\Concerns\PaysNow;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * M42.03 The bill of a salon as the page sends it. services.*.what is the id
 * of a service, or "p:" and the id of a line of the customer's package; empty
 * rows are left out. Every price and right is checked again by Bills. Added
 * by hand (batch 26).
 */
class SalonBillRequest extends FormRequest
{
    use PaysNow;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['services.*.price', 'services.*.discount_value', 'goods.*.qty', 'goods.*.price', 'goods.*.discount_value', 'bill_discount_value', 'payments.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['new_mobile'];
    }

    protected function textFields(): array
    {
        return ['new_name', 'notes', 'override_reason'];
    }

    public function rules(): array
    {
        $off = ['nullable', ...FieldRules::moneyOrZero()];
        $type = ['nullable', ...FieldRules::oneOf(['amount', 'percent'])];

        return [
            'form_key' => ['required', 'uuid'],
            'appointment_id' => ['nullable', 'uuid'],
            'outlet_id' => ['nullable', 'uuid'],
            'party_id' => ['nullable', 'uuid'],
            'new_name' => ['nullable', ...FieldRules::shortText(100)],
            'new_mobile' => ['nullable', ...FieldRules::mobile()],
            'services' => ['nullable', 'array', 'max:'.BillForm::ROWS],
            'services.*.what' => ['nullable', 'string', 'regex:/^(p:)?[0-9a-f-]{36}$/i'],
            'services.*.staff_id' => ['nullable', 'uuid'],
            'services.*.line_id' => ['nullable', 'uuid'],
            'services.*.price' => $off, 'services.*.discount_type' => $type, 'services.*.discount_value' => $off,
            'goods' => ['nullable', 'array', 'max:'.BillForm::ROWS],
            'goods.*.item_id' => ['nullable', 'uuid'],
            'goods.*.staff_id' => ['nullable', 'uuid'],
            'goods.*.qty' => ['nullable', ...FieldRules::quantity()],
            'goods.*.price' => $off, 'goods.*.discount_type' => $type, 'goods.*.discount_value' => $off,
            'bill_discount_type' => $type, 'bill_discount_value' => $off,
            'use_card' => ['nullable', 'boolean'],
            'notes' => ['nullable', ...FieldRules::shortText(200)],
        ] + $this->payRules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            foreach (['services', 'goods'] as $list) {
                foreach ((array) $this->input($list, []) as $i => $row) {
                    if (is_array($row) && ($row['discount_type'] ?? null) === 'percent' && (float) ($row['discount_value'] ?? 0) > 100) {
                        $v->errors()->add("$list.$i.discount_value", __('salon_bills.errors.percent'));
                    }
                }
            }
            if ($this->input('bill_discount_type') === 'percent' && (float) $this->input('bill_discount_value') > 100) {
                $v->errors()->add('bill_discount_value', __('salon_bills.errors.percent'));
            }
        });
    }

    public function attributes(): array
    {
        $words = [];

        foreach (['services', 'goods'] as $list) {
            $words += ["$list.*.what" => __('salon_bills.service'), "$list.*.item_id" => __('salon_bills.item'), "$list.*.staff_id" => __('salon_bills.staff'), "$list.*.qty" => __('salon_bills.qty'), "$list.*.price" => __('salon_bills.price'), "$list.*.discount_value" => __('salon_bills.discount')];
        }

        return $words + ['new_name' => __('salon_bills.name'), 'new_mobile' => __('salon_bills.mobile'), 'bill_discount_value' => __('salon_bills.bill_discount'), 'notes' => __('salon_bills.notes_label')] + $this->payNames();
    }

    /** Only "what would it come to", nothing written. */
    public function looking(): bool
    {
        return $this->boolean('look');
    }

    /** @return array<string, mixed> for Bills::create */
    public function details(): array
    {
        $v = $this->validated();
        $services = array_values(array_filter(array_map(function (array $row) {
            $what = strtolower((string) ($row['what'] ?? ''));

            return $what === '' ? null : [Str::startsWith($what, 'p:') ? 'package_line_id' : 'service_id' => Str::after($what, 'p:')] + $row;
        }, array_filter((array) ($v['services'] ?? []), 'is_array'))));
        $named = blank($v['party_id'] ?? null) && blank($v['new_mobile'] ?? null);

        return [
            'form_key' => $v['form_key'], 'appointment_id' => $v['appointment_id'] ?? null, 'outlet_id' => $v['outlet_id'] ?? null, 'party_id' => $v['party_id'] ?? null,
            'new_name' => $v['new_name'] ?? null, 'new_mobile' => $v['new_mobile'] ?? null, 'customer_name' => $named ? ($v['new_name'] ?? null) : null,
            'services' => $services, 'goods' => array_values(array_filter((array) ($v['goods'] ?? []), fn ($r) => filled($r['item_id'] ?? null))),
            'bill_discount_type' => $v['bill_discount_type'] ?? 'amount', 'bill_discount_value' => $v['bill_discount_value'] ?? null,
            // The box is on the page only when the customer has a card.
            'use_card' => ! $this->has('card_box') || $this->boolean('use_card'), 'notes' => $v['notes'] ?? null,
        ] + $this->pay();
    }
}
