<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Models\HatchBrood;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Support\FieldRules;

/** M85.05 A group of brood fish. From "php artisan hisab:crud hatch_broods", then changed: numbers of males and females, the pond, the weight. Added by hand (batch 47). */
class HatchBroodRequest extends FormRequest
{
    use ReadsHatch;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['females', 'males', 'avg_kg'];
    }

    protected function textFields(): array
    {
        return ['species', 'place', 'origin_note', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['since']);
    }

    public function rules(): array
    {
        // How many there are and since when is written once; after that it is a line of the group.
        $new = fn (array $rules) => $this->isMethod('POST') ? $rules : ['exclude'];
        $heads = ['nullable', ...FieldRules::count(0, (int) HatchSettings::get('brood_max'))];

        return [
            'form_key' => $new(['required', 'uuid']),
            'species' => ['required', ...FieldRules::shortText(80)],
            'origin' => ['required', ...FieldRules::oneOf(HatchBrood::ORIGINS)],
            'origin_note' => ['nullable', ...FieldRules::shortText(120)],
            'since' => $new(['required', ...FieldRules::businessDate()]),
            'females' => $new($heads),
            'males' => $new($heads),
            'avg_kg' => ['nullable', ...FieldRules::quantity(), 'max:99999'],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ] + $this->placeRules();
    }

    /** @return array<string, mixed> as Broods::create() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return isset($v['form_key']) ? ['form_key' => $this->key($v)] + $v : $v;
    }
}
