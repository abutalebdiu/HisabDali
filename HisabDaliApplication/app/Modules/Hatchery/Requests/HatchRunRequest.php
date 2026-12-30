<?php

namespace App\Modules\Hatchery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Hatchery\Support\HatchSettings;
use App\Modules\Hatchery\Support\Lots;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M85.05 A round: which fish, the day, the brood fish, the injection in words; later the hours and the eggs. Added by hand (batch 47). */
class HatchRunRequest extends FormRequest
{
    use ReadsHatch;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['females', 'males', 'brood_kg', 'hours', 'eggs'];
    }

    protected function textFields(): array
    {
        return ['species', 'injection', 'by_whom', 'place', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->readDays(['day']);
    }

    public function rules(): array
    {
        $new = fn (array $rules) => $this->isMethod('POST') ? $rules : ['exclude'];
        $heads = ['nullable', ...FieldRules::count(0, (int) HatchSettings::get('brood_max'))];

        return [
            'form_key' => $new(['required', 'uuid']),
            'species' => $new(['nullable', 'required_without:hatch_brood_id', ...FieldRules::shortText(80)]),
            'day' => $new(['required', ...FieldRules::businessDate()]),
            'hatch_brood_id' => $new(['nullable', 'uuid', Rule::exists('hatch_broods', 'id')->where('business_id', CurrentBusiness::id())]),
            'females' => $new($heads),
            'males' => $new($heads),
            'brood_kg' => ['nullable', ...FieldRules::quantity(), 'max:9999999'],
            'injection' => ['nullable', ...FieldRules::shortText(200)],
            'by_whom' => ['nullable', ...FieldRules::shortText(100)],
            'hours' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) HatchSettings::get('hours_max')],
            'eggs' => ['nullable', ...FieldRules::quantity(), 'max:9999999'],
            'eggs_unit' => ['nullable', ...FieldRules::oneOf(['gram', 'kg'])],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ] + $this->placeRules();
    }

    /** @return array<string, mixed> as Rounds::open() takes it */
    public function details(): array
    {
        $v = $this->validated();

        return ['eggs_gram' => blank($v['eggs'] ?? null) ? null : Lots::base((string) $v['eggs'], ($v['eggs_unit'] ?? 'gram') === 'kg' ? 1000 : 1, 'eggs')] + (isset($v['form_key']) ? ['form_key' => $this->key($v)] : []) + $v;
    }
}
