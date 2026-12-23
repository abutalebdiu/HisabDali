<?php

namespace App\Modules\Appointments\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Appointments\Support\VisitWords;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M42.02 A visit: booked, changed, or somebody who walked in (then without day and time). Added by hand (batch 26). */
class VisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['weeks', 'times'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $typed = self::clock($this->input('other_time'));

        $this->merge([
            'day' => BanglaInput::digits($this->input('day')),
            // A typed time goes before one that was picked.
            'time' => filled($typed) ? $typed : self::clock($this->input('time')),
            'lines' => self::picked($this->input('lines')),
            'outside' => $this->boolean('outside'), 'same_person' => $this->boolean('same_person'),
        ]);
    }

    public function rules(): array
    {
        $timed = ! $this->routeIs('panel.appointments.walk_in') && ! ($this->route('appointment')?->state !== 'planned' && $this->route('appointment') !== null);

        return [
            'day' => [$timed ? 'required' : 'nullable', 'date_format:Y-m-d'], 'time' => [$timed ? 'required' : 'nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'lines' => ['required', 'array', 'min:1', 'max:'.VisitWords::limit('lines_max')], 'lines.*.service_id' => ['required', 'uuid'], 'lines.*.staff_id' => ['nullable', 'uuid'],
            'outside' => ['boolean'], 'same_person' => ['boolean'], 'party_id' => ['nullable', 'uuid'],
            'name' => ['nullable', ...FieldRules::personName()], 'mobile' => ['nullable', ...FieldRules::mobile()], 'note' => ['nullable', ...FieldRules::longText(250)],
            'weeks' => ['nullable', ...FieldRules::count(0, VisitWords::limit('weeks_max'))], 'times' => ['nullable', ...FieldRules::count(1, VisitWords::limit('repeat_max'))],
            'key' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, mixed> as Visits::book, walkIn and change */
    public function values(): array
    {
        $v = $this->validated();

        return [
            'day' => $v['day'] ?? null, 'time' => $v['time'] ?? null, 'outside' => (bool) $v['outside'],
            'lines' => array_map(fn (array $l) => ['service_id' => $l['service_id'], 'staff_id' => $l['staff_id'] ?? null], array_values($v['lines'])),
            'party_id' => $v['party_id'] ?? null, 'name' => $v['name'] ?? null, 'mobile' => $v['mobile'] ?? null, 'same_person' => (bool) $v['same_person'], 'note' => $v['note'] ?? null,
            'weeks' => (int) ($v['weeks'] ?? 0), 'times' => (int) ($v['times'] ?? 1), 'key' => $v['key'] ?? null,
        ];
    }

    public function attributes(): array
    {
        return (array) __('appointments.fields') + ['lines.*.service_id' => __('appointments.fields.service'), 'lines.*.staff_id' => __('appointments.fields.staff')];
    }

    public function messages(): array
    {
        return ['lines.required' => __('appointments.errors.no_service'), 'time.required' => __('appointments.errors.no_time'), 'time.regex' => __('appointments.errors.time')];
    }

    /** Rows in which a service was picked. @return list<array{service_id: string, staff_id: ?string}> */
    public static function picked(mixed $lines): array
    {
        $rows = array_filter(is_array($lines) ? $lines : [], fn ($l) => is_array($l) && is_string($l['service_id'] ?? null) && $l['service_id'] !== '');

        return array_values(array_map(fn (array $l) => ['service_id' => $l['service_id'], 'staff_id' => is_string($l['staff_id'] ?? null) && $l['staff_id'] !== '' ? $l['staff_id'] : null], $rows));
    }

    /** "৯:৩০" to "09:30". */
    private static function clock(mixed $typed): ?string
    {
        $time = is_string($typed) ? trim((string) BanglaInput::digits($typed)) : '';

        return $time === '' ? null : (preg_match('/^\d:\d{2}$/', $time) === 1 ? '0'.$time : $time);
    }
}
