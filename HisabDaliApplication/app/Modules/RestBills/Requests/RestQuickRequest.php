<?php

namespace App\Modules\RestBills\Requests;

use App\Modules\RestOrders\Models\RestOrder;
use App\Modules\RestOrders\Requests\OrderRequest;
use App\Modules\Sales\Support\SalesBook;
use App\Support\Access\CurrentBusiness;

/** M82.05 The form of a new parcel or delivery (OrderRequest) with the money in the same press. Added by hand (batch 46). */
class RestQuickRequest extends OrderRequest
{
    protected function numericFields(): array
    {
        return [...parent::numericFields(), 'payments.*.amount'];
    }

    public function rules(): array
    {
        return ['kind' => ['required', 'string', 'in:'.RestOrder::PARCEL.','.RestOrder::DELIVERY], 'table_id' => ['exclude']] + parent::rules() + RestBillRequest::payRules();
    }

    public function attributes(): array
    {
        return RestBillRequest::payNames() + parent::attributes();
    }

    /** What Bills::make needs, without an order. @return array<string, mixed> */
    public function details(): array
    {
        $v = $this->validated();
        $pay = RestBillRequest::pay($v);
        // Nothing said about the money: all of it in cash.
        $pay['payments'] === [] && $pay = ['payments' => [['account_id' => (string) SalesBook::cashAccountId(CurrentBusiness::get()), 'amount' => null]], 'auto_pay' => true] + $pay;
        $who = array_intersect_key($v, array_flip(['party_id', 'customer_name', 'customer_mobile']));

        return ['form_key' => $v['form_key'], 'order' => array_intersect_key($v, array_flip(['kind', 'guests', 'goes_to', 'note'])) + $who + ['rows' => $this->food(), 'waiter_id' => $v['waiter_id'] ?? null]] + $pay;
    }
}
