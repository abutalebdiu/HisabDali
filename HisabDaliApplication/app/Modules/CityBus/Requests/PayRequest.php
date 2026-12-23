<?php

namespace App\Modules\CityBus\Requests;

use App\Support\FieldRules;

/** M40.03 Money given to another owner of a bus. Added by hand (batch 26). */
class PayRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['amount'];
    }

    protected function textFields(): array
    {
        return ['pay_note'];
    }

    public function rules(): array
    {
        return ['key' => ['required', 'uuid'], 'amount' => ['required', ...FieldRules::money()], 'account_id' => ['required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'pay_note' => ['nullable', ...FieldRules::shortText(200)]];
    }

    /** @return array{amount: int, account_id: string, day: string, note: ?string, key: string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['amount' => $this->paisa('amount'), 'account_id' => $v['account_id'], 'day' => $v['day'], 'note' => $v['pay_note'] ?? null, 'key' => $v['key']];
    }
}
