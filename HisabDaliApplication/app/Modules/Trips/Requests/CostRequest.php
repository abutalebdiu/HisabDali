<?php

namespace App\Modules\Trips\Requests;

use App\Support\FieldRules;

/** M39.04 Costs of the road: paid from an account, or owed to somebody. Added by hand (batch 24). */
class CostRequest extends TripForm
{
    protected function numericFields(): array
    {
        return ['costs.*.amount'];
    }

    protected function mobileFields(): array
    {
        return ['cost_mobile'];
    }

    protected function textFields(): array
    {
        return ['costs.*.note', 'cost_name'];
    }

    public function rules(): array
    {
        return self::costRules() + [
            'day' => ['required', ...FieldRules::businessDate()], 'key' => ['required', 'uuid'],
            // "due": paid later, to the one named here.
            'cost_account_id' => ['required', 'string', 'regex:/^(due|[0-9a-fA-F]{8}(-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12})$/'],
            'cost_party_id' => ['nullable', 'uuid'], 'cost_name' => ['nullable', 'min:2', ...FieldRules::shortText(100)], 'cost_mobile' => ['nullable', ...FieldRules::mobile()],
        ];
    }

    /** @return array{day: string, account_id: ?string, party: array<string, ?string>, key: string} */
    public function values(): array
    {
        $v = $this->validated();

        return ['day' => $v['day'], 'account_id' => $v['cost_account_id'] === 'due' ? null : $v['cost_account_id'], 'party' => ['party_id' => $v['cost_party_id'] ?? null, 'name' => $v['cost_name'] ?? null, 'mobile' => $v['cost_mobile'] ?? null], 'key' => $v['key']];
    }
}
