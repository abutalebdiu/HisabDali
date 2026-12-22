<?php

namespace App\Modules\SellerOrders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Delivery\Support\DoorCodes;
use App\Modules\Ledger\Support\Money;
use App\Modules\SellerOrders\Models\SellerOrder;
use App\Modules\Stock\Support\Num;
use App\Support\FieldRules;

/**
 * M15.08 The buyer has the goods and paid: which cash or bank account the
 * money went into. Since batch 14 also what they really took and at what
 * price (M17.08) and their code (M19.02, M19.03). Added by hand (batch 12).
 */
class OrderPickupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['proof_code', 'took.*', 'rates.*', 'spoiled.*'];
    }

    protected function textFields(): array
    {
        return ['proof_why'];
    }

    /** What may be picked for the money. @return list<string> */
    protected function accounts(): array
    {
        return array_map(strval(...), array_keys(MoneyAccounts::options()));
    }

    public function rules(): array
    {
        $qty = ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999'];

        return [
            'account_id' => [$this->order()->isOnline() ? 'nullable' : 'required', ...FieldRules::oneOf($this->accounts())],
            'took' => ['nullable', 'array', 'max:50'],
            'took.*' => $qty,
            'rates' => ['nullable', 'array', 'max:50'],
            'rates.*' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'],
            'spoiled' => ['nullable', 'array', 'max:50'],
            'spoiled.*' => $qty,
        ] + DoorCodes::rules($this->order());
    }

    protected function order(): SellerOrder
    {
        return $this->route('sellerOrder');
    }

    /** For SellerOrders::delivered() and pickedUp(); an empty field is as ordered. @return array<string, mixed> */
    public function door(): array
    {
        $typed = fn (string $key) => array_filter((array) $this->validated($key), filled(...));

        return [
            'took' => array_map(fn ($v) => Num::parse((string) $v, Num::QTY), $typed('took')),
            'rates' => array_map(fn ($v) => Money::toPaisa((string) $v), $typed('rates')),
            'spoiled' => array_map(fn ($v) => Num::parse((string) $v, Num::QTY), $typed('spoiled')),
            'proof' => DoorCodes::proofFrom($this->validated()),
        ];
    }

    public function attributes(): array
    {
        return ['account_id' => __('seller_order.account'), 'took.*' => __('seller_order.real.took'), 'rates.*' => __('seller_order.real.rate'), 'spoiled.*' => __('seller_order.spoiled')] + DoorCodes::attributes();
    }
}
