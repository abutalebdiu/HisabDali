<?php

namespace App\Modules\ColdLots\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ColdRooms\Support\ColdSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** Validation for M61.02 sacks: coming in (store), words of a lot (update), carried to another room (move), counted (count), taken back (destroy); which one is told by the route. Added by hand (batch 37). */
class ColdLotRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['sacks', 'sack_kilos', 'kilos', 'rent'];
    }

    protected function textFields(): array
    {
        return ['party_name', 'goods', 'variety', 'place', 'mark', 'note', 'word', 'reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['in_on', 'moved_on', 'counted_on'] as $day) {
            $this->merge([$day => is_string($this->input($day)) ? trim((string) BanglaInput::digits($this->input($day))) : $this->input($day)]);
        }

        $this->merge(['over' => $this->boolean('over')]);
    }

    public function rules(): array
    {
        $mine = fn (string $table) => Rule::exists($table, 'id')->where('business_id', CurrentBusiness::id());
        $sacks = ['required', ...FieldRules::count(1, (int) ColdSettings::get('sacks_max'))];
        $day = ['required', ...FieldRules::businessDate(), 'after_or_equal:'.now('Asia/Dhaka')->subDays((int) ColdSettings::get('back_days'))->toDateString()];
        $words = ['variety' => ['nullable', ...FieldRules::shortText(80)], 'mark' => ['nullable', ...FieldRules::shortText(120)], 'note' => ['nullable', ...FieldRules::shortText(300)],
            // The rent of a sack is set by whoever may set rates; for others the rate of the season counts.
            'rent' => Access::allows('agri.rice_mill.storage.manage') ? ['nullable', ...FieldRules::moneyOrZero()] : ['exclude']];
        $new = Access::allows('core.party.party.create');

        return match (true) {
            $this->routeIs('*.update') => $words,
            $this->routeIs('*.destroy') => ['reason' => ['required', 'min:3', ...FieldRules::shortText(200)]],
            $this->routeIs('*.move') => ['from_room_id' => ['required', 'uuid'], 'to_room_id' => ['required', 'uuid', $mine('cold_rooms')], 'sacks' => $sacks, 'place' => ['nullable', ...FieldRules::shortText(120)], 'over' => ['boolean'], 'moved_on' => $day, 'note' => ['nullable', ...FieldRules::shortText(200)]],
            $this->routeIs('*.count') => ['room_id' => ['required', 'uuid', $mine('cold_rooms')], 'kind' => ['required', ...FieldRules::oneOf(['less', 'spoilt', 'found'])], 'sacks' => $sacks, 'word' => ['required', 'min:3', ...FieldRules::shortText(200)], 'counted_on' => $day],
            default => $words + [
                'form_key' => ['required', 'uuid'], 'season_id' => ['required', 'uuid', $mine('cold_seasons')],
                'party_id' => [$new ? 'required_without:party_name' : 'required', 'nullable', 'uuid', $mine('parties')->where('status', 'active')], 'party_name' => $new ? ['nullable', 'min:2', ...FieldRules::shortText(100)] : ['exclude'],
                'goods' => ['required', ...FieldRules::shortText(80)], 'sacks' => $sacks, 'sack_kilos' => ['nullable', ...FieldRules::quantity(), 'max:1000'], 'kilos' => ['nullable', ...FieldRules::quantity(), 'max:99999999'],
                'room_id' => ['required', 'uuid', $mine('cold_rooms')], 'place' => ['nullable', ...FieldRules::shortText(120)], 'over' => ['boolean'], 'in_on' => $day,
            ],
        };
    }

    public function messages(): array
    {
        return ['party_id.required_without' => __('cold_lots.errors.party'), 'party_id.required' => __('cold_lots.errors.party')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('cold_lots.fields'));
    }

    /** @return array<string, mixed> as LotDesk takes it */
    public function details(): array
    {
        $v = $this->validated();

        return array_diff_key($v, ['rent' => 1]) + (array_key_exists('rent', $v) ? ['rent_paisa' => filled($v['rent']) ? Money::toPaisa((string) $v['rent']) : null] : []);
    }
}
