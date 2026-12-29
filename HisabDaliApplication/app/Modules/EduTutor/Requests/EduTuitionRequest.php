<?php

namespace App\Modules\EduTutor\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CommunityPeople\Support\People;
use App\Modules\EduFees\Support\Charges;
use App\Modules\EduFees\Support\FeeSettings;
use App\Modules\EduStudents\Models\EduConsent;
use App\Modules\EduStudents\Models\EduStudent;
use App\Modules\EduStudents\Support\Houses;
use App\Modules\EduTutor\Support\Tuitions;
use App\Modules\Ledger\Support\Money;
use App\Modules\Operations\Support\ScheduleRules;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * M75.01, M75.02 The forms of a place: a new one with its first student, one
 * more student, its name and fee date, another fee, a month without lessons,
 * the end. Started from "php artisan hisab:crud tutor_tuitions"; the rules
 * are by hand (batch 44).
 */
class EduTuitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['fee', 'first_sum', 'due_day', 'on', 'day', 'from', 'until', 'first_month', 'month', 'own.*'];
    }

    protected function mobileFields(): array
    {
        return ['guardian_mobile'];
    }

    protected function textFields(): array
    {
        return ['place', 'name', 'guardian_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(array_map(People::cleanName(...), $this->only(['name', 'guardian_name'])));
    }

    public function rules(): array
    {
        $max = 'max:'.FeeSettings::get('money_max');
        $sum = [...FieldRules::money(), $max];
        $zero = ['nullable', ...FieldRules::moneyOrZero(), $max];
        $yes = ['nullable', 'boolean'];
        $place = ['place' => ['required', ...FieldRules::shortText(60)], 'due_day' => ['required', ...FieldRules::count(1, 28)], 'pays' => ['required', Rule::in(Tuitions::PAYS)]];
        $student = [
            'name' => ['required', ...FieldRules::personName()], 'on' => ['required', ...FieldRules::planDate()], 'relation' => ['required', Rule::in(EduStudent::RELATIONS)], 'adult' => $yes,
            'party_id' => ['nullable', 'uuid'], 'guardian_name' => [$this->filled('party_id') || $this->input('relation') === 'self' ? 'nullable' : 'required', ...FieldRules::personName()], 'guardian_mobile' => ['nullable', ...FieldRules::mobile()], 'same' => $yes, 'again' => $yes,
            'consent_how' => ['required', Rule::in(EduConsent::HOWS)], 'consent_sms' => $yes, 'form_key' => ['required', 'uuid'],
            'first_month' => ['required', Rule::in(array_keys(self::firstMonths()))], 'first_sum' => $zero,
        ];

        return match ($this->step()) {
            'store' => $place + ['weekdays' => ['required', 'array', 'max:7'], 'weekdays.*' => ['string', Rule::in(ScheduleRules::WEEKDAYS)], 'from' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i'], 'busy' => $yes, 'fee' => ['required', ...$sum]] + $student,
            'student' => ['fee' => ['nullable', ...$sum]] + $student,
            'update' => $place + ['remind' => $yes],
            'fee' => ['fee' => ['required', ...$sum], 'month' => ['required', Rule::in(array_keys(self::feeMonths()))], 'own' => ['nullable', 'array', 'max:100'], 'own.*' => $zero],
            'pause' => ['month' => ['required', Rule::in(array_keys(self::firstMonths()))], 'back' => $yes],
            'end' => ['day' => ['required', ...FieldRules::businessDate()]],
            default => abort(404),
        };
    }

    /** "store" of panel.tutor_tuitions.store, "fee" of panel.tutor_tuitions.fee.save. */
    private function step(): string
    {
        return explode('.', (string) $this->route()?->getName())[2] ?? '';
    }

    /** The month that is over, this one, the next one: YYYY-MM => its name. @return array<string, string> */
    public static function firstMonths(): array
    {
        $now = CarbonImmutable::parse(Charges::thisMonth());

        return collect([$now->subMonth(), $now, $now->addMonth()])->mapWithKeys(fn (CarbonImmutable $m) => [$m->format('Y-m') => \App\Modules\FlatCharges\Support\Rates::month($m->toDateString())])->all();
    }

    /** From which month another fee can hold. @return array<string, string> */
    public static function feeMonths(): array
    {
        return array_slice(self::firstMonths(), 1, null, true);
    }

    public function attributes(): array
    {
        $f = (array) __('tutor_tuitions.fields');

        $s = (array) Houses::say(Houses::TUTOR, 'edu_students.fields');

        // "name" is the name of the student here; that of the place is "place".
        return ['name' => $s['name']] + $f + $s + ['own.*' => $f['own'], 'weekdays.*' => $f['weekdays']];
    }

    public function messages(): array
    {
        return ['consent_how.required' => Houses::say(Houses::TUTOR, 'edu_students.errors.consent'), 'weekdays.required' => __('coaching_batches.errors.weekdays')];
    }

    /** As Support\Tuitions takes a place and a student: sums in paisa, months as their first day. @return array<string, mixed> */
    public function facts(): array
    {
        $v = $this->validated();
        $flags = [];

        foreach (['same', 'again', 'adult', 'busy'] as $k) {
            $flags[$k] = (bool) ($v[$k] ?? false);
        }

        return $flags + ['fee' => $this->paisa($v['fee'] ?? null), 'first_sum' => $this->paisa($v['first_sum'] ?? null), 'first_month' => $v['first_month'].'-01', 'consent' => ['how' => (string) $v['consent_how'], 'sms' => (bool) ($v['consent_sms'] ?? false)]] + $v;
    }

    /** What each pays for himself; an empty box = as the place. @return array<string, ?int> */
    public function own(): array
    {
        return array_map($this->paisa(...), array_change_key_case((array) ($this->validated('own') ?? [])));
    }

    public function paisa(mixed $taka): ?int
    {
        return blank($taka) ? null : Money::toPaisa((string) $taka);
    }
}
