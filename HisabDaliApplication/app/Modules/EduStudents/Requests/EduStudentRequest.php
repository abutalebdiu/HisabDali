<?php

namespace App\Modules\EduStudents\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\EduSettings;
use App\Modules\EduStudents\Support\Houses;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M73.01, M74.02 Every form about one student. The steps (route name after
 * the last dot but "save") take only the fields they have: store, update,
 * move, join, part, leave, back, guardian, consents, wipe. No field asks for
 * a birth date, picture, religion, health or address, and none takes free
 * words. The list of students started from "php artisan hisab:crud
 * edu_students"; this request is by hand (batch 43).
 */
class EduStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    public function step(): string
    {
        $parts = explode('.', (string) $this->route()?->getName());

        return end($parts) === 'save' ? $parts[count($parts) - 2] : end($parts);
    }

    private function house(): string
    {
        return (string) $this->route()?->defaults['house'];
    }

    private function school(): bool
    {
        return $this->house() === Houses::SCHOOL;
    }

    protected function numericFields(): array
    {
        return ['roll', 'year', 'rolls.*', 'on', 'day'];
    }

    protected function mobileFields(): array
    {
        return ['guardian_mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'guardian_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(People::cleanName(...), $this->only(['name', 'guardian_name'])));
    }

    public function rules(): array
    {
        $name = ['required', ...FieldRules::personName()];
        $day = ['required', ...FieldRules::businessDate()];
        $ahead = ['required', ...FieldRules::planDate()];
        $yes = ['nullable', 'boolean'];
        $roll = ['nullable', ...FieldRules::count(1, (int) EduSettings::get('roll_max'))];
        $year = $this->school() ? ['nullable', ...FieldRules::count(2000, 2100)] : ['exclude'];
        $relation = ['required', Rule::in($this->school() ? array_diff(EduStudent::RELATIONS, ['self']) : EduStudent::RELATIONS)];
        $guardian = ['party_id' => ['nullable', 'uuid'], 'guardian_name' => [$this->filled('party_id') || $this->input('relation') === 'self' ? 'nullable' : 'required', ...FieldRules::personName()], 'guardian_mobile' => ['nullable', ...FieldRules::mobile()], 'same' => $yes, 'again' => $yes, 'relation' => $relation, 'adult' => $yes];
        $consent = ['consent_how' => ['required', Rule::in(EduConsent::HOWS)], 'consent_sms' => $yes];

        return match ($this->step()) {
            'store' => ['name' => $name, 'on' => $ahead, 'year' => $year, 'roll' => $roll, 'over' => $yes, 'form_key' => ['required', 'uuid']] + $this->groups() + $guardian + $consent,
            'update' => ['name' => $name, 'relation' => $relation, 'adult' => $yes, 'on' => $ahead, 'year' => $year, 'rolls' => ['nullable', 'array'], 'rolls.*' => $roll],
            'move' => ['from' => ['required', 'uuid'], 'group' => ['required', 'uuid'], 'day' => $day, 'year' => $year, 'roll' => $roll, 'over' => $yes],
            'join' => ['group' => ['required', 'uuid'], 'day' => $ahead, 'roll' => $roll, 'over' => $yes],
            'part' => ['group' => ['required', 'uuid'], 'day' => $day],
            'leave' => ['day' => $day, 'why' => ['required', Rule::in(EduStudent::LEFT)]],
            'back' => ['how' => ['required', Rule::in(['mistake', 'anew'])]] + ($this->input('how') === 'anew' ? ['on' => $ahead, 'year' => $year, 'roll' => $roll, 'over' => $yes] + $this->groups() : []) + ['consent_how' => ['nullable', Rule::in(EduConsent::HOWS)], 'consent_sms' => $yes],
            'guardian' => $guardian + $consent,
            'consents' => ['kind' => ['required', Rule::in(EduConsent::KINDS)], 'given' => ['required', 'boolean'], 'day' => $day, 'how' => ['required', Rule::in($this->boolean('given') ? EduConsent::HOWS : EduConsent::BACK_HOWS)], 'sure' => $this->input('kind') === EduConsent::DATA && ! $this->boolean('given') ? ['accepted'] : ['nullable']],
            'wipe' => ['why' => ['required', Rule::in(['asked', 'old'])], 'sure' => ['accepted']],
            default => abort(404),
        };
    }

    /** One class of a school, one or more batches of a coaching centre. @return array<string, mixed> */
    private function groups(): array
    {
        return $this->school() ? ['group' => ['required', 'uuid']] : ['groups' => ['required', 'array', 'min:1', 'max:'.EduSettings::get('join_max')], 'groups.*' => ['uuid'], 'rolls' => ['nullable', 'array'], 'rolls.*' => ['nullable', ...FieldRules::count(1, (int) EduSettings::get('roll_max'))]];
    }

    public function attributes(): array
    {
        return (array) __('edu_students.fields') + ['rolls.*' => __('edu_students.fields.roll'), 'groups.*' => __('edu_students.fields.groups')];
    }

    public function messages(): array
    {
        return ['consent_how.required' => __('edu_students.errors.consent'), 'sure.accepted' => __('edu_students.errors.sure'), 'groups.required' => __('edu_students.errors.groups'), 'group.required' => __('edu_students.errors.groups'), 'party_id.uuid' => __('edu_students.errors.party')];
    }

    /** As Support\Students takes it. @return array<string, mixed> */
    public function facts(): array
    {
        $v = $this->validated();
        $int = fn (mixed $n) => filled($n) ? (int) $n : null;

        return [
            'roll' => $int($v['roll'] ?? null), 'year' => $int($v['year'] ?? null), 'rolls' => array_change_key_case(array_map($int, (array) ($v['rolls'] ?? []))),
            'groups' => isset($v['group']) ? [(string) $v['group']] : (array) ($v['groups'] ?? []),
            'same' => (bool) ($v['same'] ?? false), 'again' => (bool) ($v['again'] ?? false), 'adult' => (bool) ($v['adult'] ?? false), 'over' => (bool) ($v['over'] ?? false),
            'consent' => filled($v['consent_how'] ?? null) ? ['how' => (string) $v['consent_how'], 'sms' => (bool) ($v['consent_sms'] ?? false)] : [],
        ] + $v;
    }
}
