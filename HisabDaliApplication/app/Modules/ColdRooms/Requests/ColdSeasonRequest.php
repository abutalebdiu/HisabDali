<?php

namespace App\Modules\ColdRooms\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** Validation for M61.02 seasons (store, update), the rent of a sack (rate) and the rules of the storage (settings); which one is told by the route. Added by hand (batch 37). */
class ColdSeasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['sack_kilos', 'rent', 'notice_days'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'goods'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['starts_on', 'ends_on'] as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }
        if ($this->routeIs('*.settings')) {
            $this->merge(['rent_first' => $this->boolean('rent_first'), 'notice' => $this->boolean('notice')]);
        }
    }

    public function rules(): array
    {
        return match (true) {
            $this->routeIs('*.settings') => ['rent_first' => ['required', 'boolean'], 'notice' => ['required', 'boolean'], 'notice_days' => ['required', ...FieldRules::count(...ColdSettings::RANGE['notice_days'])]],
            $this->routeIs('*.rates.store') => [
                'goods' => ['required', ...FieldRules::shortText(80)], 'sack_kilos' => ['nullable', ...FieldRules::count(1, 1000)], 'rent' => ['required', ...FieldRules::moneyOrZero()],
                'party_id' => ['nullable', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())->where('status', 'active')],
            ],
            default => ['name' => ['required', ...FieldRules::shortText(80)], 'starts_on' => ['required', ...FieldRules::planDate()], 'ends_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:starts_on'], 'note' => ['nullable', ...FieldRules::shortText(300)]],
        };
    }

    public function messages(): array
    {
        return ['ends_on.after_or_equal' => __('cold_seasons.errors.ends_on')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('cold_seasons.fields'));
    }

    /** @return array{goods: string, sack_kilos: ?int, rent_paisa: int, party_id: ?string} */
    public function rate(): array
    {
        $v = $this->validated();

        return ['goods' => (string) $v['goods'], 'sack_kilos' => filled($v['sack_kilos'] ?? null) ? (int) $v['sack_kilos'] : null, 'rent_paisa' => Money::toPaisa((string) $v['rent']), 'party_id' => $v['party_id'] ?? null];
    }
}
