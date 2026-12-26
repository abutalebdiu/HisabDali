<?php

namespace App\Modules\CarePlans\Requests;

use App\Modules\Cashbook\Support\MoneyAccounts;
use App\Modules\Ledger\Support\Money;
use App\Modules\Livestock\Requests\RecordRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M57.03, M58.04 Where feed or medicine came from and what it cost, the same
 * on all forms of a farm: nothing, out of the own store, or bought now (paid
 * or owed). Who may not see items or write expenses is not offered them
 * (RecordRequest::sources). Added by hand (batch 35).
 */
trait CostFields
{
    /** @return array<string, mixed> */
    protected function costRules(bool $qtyNeeded = false): array
    {
        $source = $this->input('source');
        $bought = $source === 'bought';
        $stock = $source === 'stock';
        $qty = [...FieldRules::quantity(), 'gt:0', 'max:9999999'];

        return [
            'source' => ['required', ...FieldRules::oneOf(RecordRequest::sources())],
            'item_id' => $stock ? ['required', 'uuid'] : ['exclude'],
            'stock_location_id' => $stock ? ['required', 'uuid'] : ['exclude'],
            'qty' => [$stock || ($qtyNeeded && ! $bought) ? 'required' : 'nullable', ...$qty],
            'unit' => $stock ? ['exclude'] : ['nullable', ...FieldRules::oneOf(array_keys((array) __('livestock.units')))],
            'cost' => $bought ? ['required', ...FieldRules::money()] : ['exclude'],
            'pay' => $bought ? ['required', ...FieldRules::oneOf(['now', 'due'])] : ['exclude'],
            'payment_account_id' => $bought && $this->input('pay') !== 'due' ? ['required', ...FieldRules::oneOf(array_keys(MoneyAccounts::options()))] : ['exclude'],
            'party_id' => $bought ? ['nullable', 'required_if:pay,due', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())] : ['exclude'],
        ];
    }

    /** @param array<string, mixed> $v @return array<string, mixed> with cost_paisa, as Records::write() takes it */
    protected function costData(array $v): array
    {
        $v['cost_paisa'] = blank($v['cost'] ?? null) ? 0 : Money::toPaisa((string) $v['cost']);
        unset($v['cost']);

        return $v;
    }

    /** @return array<string, string> */
    protected function costWords(): array
    {
        return array_intersect_key((array) __('livestock.fields'), array_flip(['source', 'item_id', 'stock_location_id', 'qty', 'unit', 'cost', 'pay', 'payment_account_id', 'party_id', 'done_on', 'dose', 'by_whom', 'seen', 'note']));
    }
}
