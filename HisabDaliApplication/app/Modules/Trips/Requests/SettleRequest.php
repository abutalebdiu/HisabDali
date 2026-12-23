<?php

namespace App\Modules\Trips\Requests;

use App\Support\FieldRules;

/** M39.04 What became of the money for the road: spent, brought back. Added by hand (batch 24). */
class SettleRequest extends TripForm
{
    protected function numericFields(): array
    {
        return ['costs.*.amount', 'returned'];
    }

    protected function textFields(): array
    {
        return ['costs.*.note'];
    }

    public function rules(): array
    {
        return self::costRules() + ['day' => ['required', ...FieldRules::businessDate()], 'returned' => ['nullable', ...FieldRules::moneyOrZero()], 'settle_account_id' => ['nullable', 'uuid'], 'key' => ['required', 'uuid']];
    }

    /** @return array{day: string, returned: int, account_id: ?string, key: string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['day' => $v['day'], 'returned' => self::paisa($v['returned'] ?? null), 'account_id' => $v['settle_account_id'] ?? null, 'key' => $v['key']];
    }
}
