<?php

namespace App\Modules\VetVisits\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Items\Models\Item;
use App\Modules\VetVisits\Models\VetVisit;
use App\Modules\VetVisits\Support\VetSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** Validation for M78.02: a visit (store, update), why it is taken back (cancel), who treats (settings.save); which one is told by the route. Added by hand (batch 45). */
class VetVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['km', 'milk_days', 'meat_days', 'egg_days', 'weights.*', 'temperatures.*', 'medicines.*.days'];
    }

    protected function textFields(): array
    {
        return ['vet_name', 'vet_reg', 'says', 'found', 'treatment', 'cancel_why', 'paper_words', 'medicines.*.name', 'medicines.*.how_much', 'medicines.*.how_often'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(fn ($v) => is_string($v) ? trim((string) BanglaInput::digits($v)) : $v, array_filter($this->only(['day', 'come_on']), fn ($v) => $v !== null)));
    }

    public function rules(): array
    {
        if ($this->routeIs('*.cancel')) {
            return ['cancel_why' => ['nullable', ...FieldRules::shortText(200)]];
        }

        $vet = ['vet_name' => ['nullable', ...FieldRules::shortText(80)], 'vet_reg' => ['nullable', ...FieldRules::shortText(40)]];

        if ($this->routeIs('*.settings.save')) {
            return $vet + ['paper_words' => ['nullable', ...FieldRules::longText(300)]];
        }

        $long = ['nullable', ...FieldRules::longText((int) VetSettings::get('text_max'))];
        $hold = ['nullable', ...FieldRules::count(0, (int) VetSettings::get('withhold_max'))];

        return $vet + [
            'form_key' => [$this->isMethod('POST') ? 'required' : 'nullable', 'uuid'],
            'day' => ['required', ...FieldRules::planDate()],
            'place' => ['required', ...FieldRules::oneOf(VetVisit::PLACES)],
            'km' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:'.VetSettings::get('km_max')],
            'animals' => ['required', 'array', 'max:'.VetSettings::get('animals_max')],
            'animals.*' => ['string', 'uuid'],
            'weights' => ['nullable', 'array'],
            'weights.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:5000'],
            'temperatures' => ['nullable', 'array'],
            'temperatures.*' => ['nullable', 'numeric', 'decimal:0,1', 'min:50', 'max:120'],
            'says' => $long, 'found' => $long, 'treatment' => $long,
            'medicines' => ['nullable', 'array', 'max:'.VetSettings::get('medicines_max')],
            'medicines.*' => ['array'],
            'medicines.*.name' => ['nullable', ...FieldRules::shortText(120)],
            'medicines.*.how_much' => ['nullable', ...FieldRules::shortText(80)],
            'medicines.*.how_often' => ['nullable', ...FieldRules::shortText(80)],
            'medicines.*.days' => ['nullable', ...FieldRules::count(0, (int) VetSettings::get('medicine_days_max'))],
            'milk_days' => $hold, 'meat_days' => $hold, 'egg_days' => $hold,
            'come_on' => ['nullable', ...FieldRules::planDate()],
        ];
    }

    /** As Visits::save() takes it: a name that is a good of the clinic points at it. @return array<string, mixed> */
    public function values(): array
    {
        $v = $this->validated();
        $names = array_values(array_filter(array_map(fn ($m) => $m['name'] ?? null, (array) ($v['medicines'] ?? []))));
        $items = $names === [] ? [] : Item::query()->where('status', Item::ACTIVE)->where('item_type', '!=', 'service')->whereIn('name', $names)->pluck('id', 'name')->all();
        $v['medicines'] = array_map(fn (array $m) => $m + ['item_id' => $items[$m['name'] ?? ''] ?? null], array_values((array) ($v['medicines'] ?? [])));

        return $v + ['booked' => $this->input('then') === 'book', 'done' => in_array($this->input('then'), ['done', 'bill'], true)];
    }

    public function attributes(): array
    {
        $words = array_map(strval(...), (array) __('vet_visits.fields'));

        return $words + ['weights.*' => $words['weight'], 'temperatures.*' => $words['temperature'], 'medicines.*.name' => $words['medicine'], 'medicines.*.how_much' => $words['how_much'], 'medicines.*.how_often' => $words['how_often'], 'medicines.*.days' => $words['days'], 'animals.*' => $words['animals']];
    }
}
