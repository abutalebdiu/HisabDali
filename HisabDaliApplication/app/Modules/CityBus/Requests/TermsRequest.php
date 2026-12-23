<?php

namespace App\Modules\CityBus\Requests;

use App\Modules\CityBus\Models\BusTerms;
use App\Modules\CityBus\Support\BusSettings;
use App\Support\FieldRules;

/** M40.03 Whose a bus is from a day on: the shares of the others, and the fee. Added by hand (batch 26). */
class TermsRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['owners.*.percent', 'fee_day', 'fee_percent'];
    }

    protected function mobileFields(): array
    {
        return ['owners.*.mobile'];
    }

    protected function textFields(): array
    {
        return ['owners.*.name', 'terms_note'];
    }

    public function rules(): array
    {
        return [
            'from_on' => ['required', ...FieldRules::planDate()], 'owners' => ['nullable', 'array', 'max:'.(int) BusSettings::get('owners_max')], 'owners.*.party_id' => ['nullable', 'uuid'], 'owners.*.name' => ['nullable', 'min:2', ...FieldRules::shortText(100)], 'owners.*.mobile' => ['nullable', ...FieldRules::mobile()],
            'owners.*.percent' => ['required_with:owners.*.party_id,owners.*.name,owners.*.mobile', 'nullable', ...FieldRules::percent()],
            'fee_kind' => ['required', ...FieldRules::oneOf(BusTerms::FEES)], 'fee_day' => ['required_if:fee_kind,day', 'nullable', ...FieldRules::moneyOrZero()], 'fee_percent' => ['required_if:fee_kind,percent', 'nullable', ...FieldRules::percent()], 'terms_note' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    /** @return array<string, mixed> for Owners::set() */
    public function values(): array
    {
        $v = $this->validated();
        $owners = [];

        foreach ((array) ($v['owners'] ?? []) as $at => $o) {
            // A row with a share and no name is asked about by TripPeople.
            if (self::hundredths($o['percent'] ?? null) > 0) {
                $owners[] = ['party_id' => $o['party_id'] ?? null, 'name' => $o['name'] ?? null, 'mobile' => $o['mobile'] ?? null, 'bp' => self::hundredths($o['percent']), 'at' => (int) $at];
            }
        }

        return ['from_on' => $v['from_on'], 'owners' => $owners, 'fee_kind' => $v['fee_kind'], 'fee_paisa' => $this->paisa('fee_day'), 'fee_bp' => $this->paisa('fee_percent'), 'note' => $v['terms_note'] ?? null];
    }
}
