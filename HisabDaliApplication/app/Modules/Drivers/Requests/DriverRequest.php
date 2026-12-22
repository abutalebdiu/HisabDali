<?php

namespace App\Modules\Drivers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Drivers\Models\Driver;
use App\Modules\Drivers\Models\DriverPaper;
use App\Modules\Drivers\Support\Drivers;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\UploadedFile;

/** M37.02 Adding or changing a driver, the guarantors and pictures with it. Added by hand (batch 21). */
class DriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['nid', 'guarantors.*.nid'];
    }

    protected function mobileFields(): array
    {
        return ['mobile', 'emergency_mobile', 'guarantors.*.mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'father_name', 'address', 'emergency_name', 'emergency_relation', 'note', 'guarantors.*.name', 'guarantors.*.relation'];
    }

    protected function prepareForValidation(): void
    {
        // Dashes and spaces in a typed number are only for reading.
        $bare = fn ($v) => is_string($v) ? str_replace(['-', '.', ' '], '', $v) : $v;
        $rows = array_slice(array_values(array_filter((array) $this->input('guarantors'), 'is_array')), 0, (int) Drivers::setting('guarantors'));
        $this->merge([
            'nid' => $bare($this->input('nid')),
            'licence' => is_string($this->input('licence')) ? mb_strtoupper(preg_replace('/\s+/u', '', (string) BanglaInput::digits($this->input('licence')))) : $this->input('licence'),
            'guarantors' => array_map(fn (array $row) => ['nid' => $bare($row['nid'] ?? null), 'remove' => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOL), 'remove_nid' => filter_var($row['remove_nid'] ?? false, FILTER_VALIDATE_BOOL)] + $row, $rows),
        ]);
        parent::prepareForValidation();
        $this->merge(['same_person' => $this->boolean('same_person'), 'agreed' => $this->boolean('agreed'), 'remove_nid' => $this->boolean('remove_nid'), 'remove_licence' => $this->boolean('remove_licence')]);
    }

    public function rules(): array
    {
        $nid = 'regex:/^(?:'.implode('|', array_map(fn ($n) => '\d{'.(int) $n.'}', (array) Drivers::setting('nid_lengths'))).')$/';
        [$least, $most] = (array) Drivers::setting('licence_length');
        $picture = ['nullable', 'file', 'image', 'mimes:'.implode(',', (array) Drivers::setting('photo_mimes')), 'max:'.(int) Drivers::setting('photo_kb')];

        return [
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'same_person' => ['boolean'],
            'joined_on' => ['required', ...FieldRules::businessDate()],
            'father_name' => ['nullable', ...FieldRules::personName()],
            'address' => ['nullable', ...FieldRules::shortText(250)],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'after:1930-01-01', 'before_or_equal:'.CarbonImmutable::parse(Drivers::today())->subYears((int) Drivers::setting('least_age'))->toDateString()],
            'nid' => ['nullable', 'string', $nid],
            'remove_nid' => ['boolean'],
            'licence' => ['nullable', 'string', 'regex:/^[A-Z0-9\/\-]{'.(int) $least.','.(int) $most.'}$/'],
            'remove_licence' => ['boolean'],
            'licence_class' => ['nullable', ...FieldRules::oneOf(Driver::LICENCE_CLASSES)],
            'licence_pro' => ['nullable', ...FieldRules::oneOf(['0', '1'])],
            'licence_ends_on' => ['nullable', ...FieldRules::planDate()],
            'emergency_name' => ['nullable', 'required_with:emergency_mobile', ...FieldRules::personName()],
            'emergency_relation' => ['nullable', ...FieldRules::shortText(40)],
            'emergency_mobile' => ['nullable', 'required_with:emergency_name', ...FieldRules::mobile()],
            'agreed' => ['boolean'],
            'note' => ['nullable', ...FieldRules::shortText(500)],
            ...array_fill_keys(DriverPaper::OWN, $picture),
            'guarantors' => ['array'],
            'guarantors.*.id' => ['nullable', 'uuid'],
            'guarantors.*.remove' => ['boolean'],
            'guarantors.*.remove_nid' => ['boolean'],
            'guarantors.*.name' => ['nullable', 'required_with:guarantors.*.mobile,guarantors.*.nid,guarantors.*.relation,guarantors.*.paper,guarantors.*.id', ...FieldRules::personName()],
            'guarantors.*.mobile' => ['nullable', 'required_with:guarantors.*.name', ...FieldRules::mobile()],
            'guarantors.*.relation' => ['nullable', ...FieldRules::shortText(40)],
            'guarantors.*.nid' => ['nullable', 'string', $nid],
            'guarantors.*.paper' => $picture,
        ];
    }

    /**
     * As Drivers::create() and change() take it: a number left empty stays as it was, unless it is to be taken away.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $data = collect(['name', 'mobile', 'joined_on', 'father_name', 'address', 'birth_date', 'licence_class', 'licence_ends_on', 'emergency_name', 'emergency_relation', 'emergency_mobile', 'note'])
            ->mapWithKeys(fn (string $key) => [$key => $this->validated($key) ?: null])->all();
        $data['licence_pro'] = filled($this->validated('licence_pro')) ? (bool) $this->validated('licence_pro') : null;
        $data['agreed'] = (bool) $this->validated('agreed');

        foreach (['nid', 'licence'] as $field) {
            if (filled($this->validated($field))) {
                $data[$field] = $this->validated($field);
            } elseif ($this->validated('remove_'.$field)) {
                $data[$field] = null;
            }
        }

        $data['guarantors'] = array_map(function (array $row) {
            $given = collect(['id', 'name', 'mobile', 'relation'])->mapWithKeys(fn ($key) => [$key => ($row[$key] ?? null) ?: null])->all() + ['remove' => (bool) ($row['remove'] ?? false)];

            if (filled($row['nid'] ?? null)) {
                $given['nid'] = $row['nid'];
            } elseif ($row['remove_nid'] ?? false) {
                $given['nid'] = null;
            }

            return $given;
        }, (array) $this->validated('guarantors'));

        return $data;
    }

    /** @return array<string, mixed> kind => picture, guarantors => [row => picture] */
    public function pictures(): array
    {
        $files = array_filter(collect(DriverPaper::OWN)->mapWithKeys(fn (string $kind) => [$kind => $this->file($kind)])->all());
        $files['guarantors'] = array_filter(array_map(fn ($row) => ($row['paper'] ?? null) instanceof UploadedFile ? $row['paper'] : null, (array) $this->validated('guarantors')));

        return $files;
    }

    /** What may be kept to fill the form again: no NID, no licence number, no file. @return array<string, mixed> */
    public function safeInput(): array
    {
        $input = $this->except(['nid', 'licence', ...DriverPaper::OWN]);
        $input['guarantors'] = array_map(fn ($row) => is_array($row) ? array_diff_key($row, ['nid' => 1, 'paper' => 1]) : $row, (array) ($input['guarantors'] ?? []));

        return $input;
    }

    protected function failedValidation(Validator $validator): void
    {
        // The page is shown again from the session; whole numbers do not go there.
        request()->replace($this->safeInput());
        parent::failedValidation($validator);
    }

    public function messages(): array
    {
        $nid = __('drivers.errors.nid', ['lengths' => Display::digits(implode(', ', (array) Drivers::setting('nid_lengths')))]);

        return [
            'nid.regex' => $nid, 'guarantors.*.nid.regex' => $nid, 'licence.regex' => __('drivers.errors.licence'), 'guarantors.*.mobile.required_with' => __('drivers.errors.guarantor_mobile'),
            'birth_date.before_or_equal' => __('drivers.errors.too_young', ['age' => Display::number(Drivers::setting('least_age'))]),
        ];
    }

    public function attributes(): array
    {
        $fields = (array) __('drivers.fields');

        return $fields + (array) __('drivers.papers') + collect(['name', 'mobile', 'relation', 'nid', 'paper'])->mapWithKeys(fn ($f) => ['guarantors.*.'.$f => $fields[$f]])->all();
    }
}
