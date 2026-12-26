<?php

namespace App\Modules\Livestock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Livestock\Models\LivestockUnit;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M30.02 An animal, a group or a pond, new or changed. Added by hand (batch 25). */
class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['age_months', 'water_area', 'depth_ft', 'heads', 'age_days'];
    }

    protected function textFields(): array
    {
        return ['name', 'tag', 'breed', 'colour', 'notes'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['born_on', 'got_on', 'lease_to'] as $day) {
            is_string($this->input($day)) && $this->merge([$day => trim((string) BanglaInput::digits($this->input($day)))]);
        }
    }

    /** The form of what is written: of an existing unit its own. */
    public function form(): string
    {
        $unit = $this->route('unit');

        return $unit instanceof LivestockUnit ? $unit->form : (string) $this->input('form');
    }

    public function rules(): array
    {
        $new = ! $this->route('unit') instanceof LivestockUnit;
        $form = $this->form();
        $mine = Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id());
        $animal = $form === LivestockUnit::ANIMAL;

        $rules = [
            'name' => ['nullable', ...FieldRules::shortText(100)],
            'notes' => ['nullable', ...FieldRules::longText(500)],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) LivestockSettings::get('photo_kb')],
            'breed' => $form === LivestockUnit::POND ? ['exclude'] : ['nullable', ...FieldRules::shortText(80)],
        ];

        if ($new) {
            $rules += [
                'form_key' => ['required', 'uuid'],
                'form' => ['required', ...FieldRules::oneOf(LivestockSettings::forms())],
                'kind' => ['required', ...FieldRules::oneOf(LivestockSettings::kinds($form))],
                'asset_id' => ['nullable', 'uuid'],
                'got' => ['required', ...FieldRules::oneOf(Heads::IN)],
                'got_on' => ['required', ...FieldRules::businessDate()],
                'heads' => $form === LivestockUnit::GROUP ? ['nullable', ...FieldRules::count(1, (int) LivestockSettings::get('heads_max'))] : ['exclude'],
                'age_days' => $form === LivestockUnit::GROUP ? ['nullable', ...FieldRules::count(0, 5000)] : ['exclude'],
            ];
        }
        if ($animal) {
            $rules += [
                'tag' => ['nullable', ...FieldRules::shortText(40)],
                'sex' => ['required', ...FieldRules::oneOf(['female', 'male'])],
                'colour' => ['nullable', ...FieldRules::shortText(60)],
                'born_on' => ['nullable', ...FieldRules::businessDate()],
                'age_months' => ['nullable', ...FieldRules::count(0, 480)],
                'mother_unit_id' => ['nullable', 'uuid'],
            ];
        }
        if ($form === LivestockUnit::POND) {
            $rules += [
                'ownership' => ['required', ...FieldRules::oneOf(['own', 'lease'])],
                'owner_party_id' => ['nullable', 'required_if:ownership,lease', 'uuid', $mine],
                'lease_to' => ['nullable', ...FieldRules::planDate()],
                'water_area' => ['nullable', 'required_without:asset_id', 'numeric', 'decimal:0,2', 'min:0.5', 'max:10000'],
                'depth_ft' => ['nullable', 'numeric', 'decimal:0,1', 'min:1', 'max:30'],
            ];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (blank($this->input('name')) && blank($this->input('tag')) && blank($this->input('asset_id'))) {
                $validator->errors()->add('name', __('livestock.errors.name'));
            }
        }];
    }

    /** @return array<string, mixed> as Units takes it; the picture is added by the controller */
    public function details(): array
    {
        $v = $this->validated();
        unset($v['photo']);
        $v['name'] = filled($v['name'] ?? null) ? $v['name'] : ($v['tag'] ?? null);

        if ($this->form() === LivestockUnit::ANIMAL) {
            $about = blank($v['born_on'] ?? null) && filled($v['age_months'] ?? null);
            $unit = $this->route('unit');

            if ($about) {
                $v['born_on'] = CarbonImmutable::parse(LivestockSettings::today())->subMonthsNoOverflow((int) $v['age_months'])->toDateString();
            }

            // A guessed day stays a guess until another day is typed.
            $v['born_about'] = $about || ($unit instanceof LivestockUnit && $unit->born_about && $unit->born_on?->toDateString() === ($v['born_on'] ?? null));
        }

        return $v;
    }

    public function attributes(): array
    {
        return (array) __('livestock.fields');
    }
}
