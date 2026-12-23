<?php

namespace App\Modules\RentalHandovers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\RentalHandovers\Models\RentalHandover;
use App\Modules\RentalHandovers\Models\RentalHandoverPhoto;
use App\Modules\RentalHandovers\Support\HandoverSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/** M39.02 A vehicle is given to the customer or taken back. The pictures are looked at one by one by HandoverPhotos, so that a bad one does not stop the rest. Added by hand (batch 24). */
class HandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['km', 'fuel'];
    }

    protected function textFields(): array
    {
        return ['things.*.note', 'marks', 'note', 'giver', 'taker', 'confirmed_name'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Some browsers send the seconds too.
        $this->merge(['at' => is_string($this->input('at')) ? substr(str_replace(' ', 'T', trim((string) BanglaInput::digits($this->input('at')))), 0, 16) : $this->input('at'),
            'no_meter' => $this->boolean('no_meter'), 'papers_ok' => $this->boolean('papers_ok'), 'keep_photos' => $this->boolean('keep_photos'), 'confirmed' => $this->boolean('confirmed')]);
    }

    public function rules(): array
    {
        return [
            'at' => ['required', 'date_format:Y-m-d\TH:i'],
            'no_meter' => ['boolean'],
            'km' => ['exclude_if:no_meter,true', 'required', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) HandoverSettings::get('km_max')],
            'fuel' => ['nullable', ...FieldRules::count(0, 8)],
            'things' => ['nullable', 'array', 'max:40'],
            'things.*' => ['array:state,note'],
            'things.*.state' => ['nullable', ...FieldRules::oneOf(RentalHandover::STATES)],
            'things.*.note' => ['nullable', ...FieldRules::shortText(120)],
            'marks' => ['nullable', ...FieldRules::longText(500)],
            'note' => ['nullable', ...FieldRules::longText(500)],
            'giver' => ['required', ...FieldRules::shortText(100)],
            'taker' => ['required', ...FieldRules::shortText(100)],
            'confirmed' => ['boolean'],
            'confirmed_name' => ['nullable', 'required_if:confirmed,true', ...FieldRules::shortText(100)],
            'papers_ok' => ['boolean'],
            'keep_photos' => ['boolean'],
            'key' => ['required', 'uuid'],
            'photos' => ['nullable', 'array'],
        ];
    }

    /** @return array<string, mixed> as Handovers::write() takes it */
    public function details(): array
    {
        $v = fn (string $key) => blank($x = $this->validated($key)) ? null : $x;

        return [
            'at' => CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $v('at'), 'Asia/Dhaka'), 'km' => $v('km') === null ? null : (float) $v('km'), 'no_meter' => (bool) $this->validated('no_meter'), 'fuel' => $v('fuel') === null ? null : (int) $v('fuel'),
            'things' => (array) ($v('things') ?? []), 'marks' => $v('marks'), 'note' => $v('note'), 'giver' => (string) $v('giver'), 'taker' => (string) $v('taker'),
            // The name counts only with its tick.
            'confirmed_name' => $this->validated('confirmed') ? $v('confirmed_name') : null,
            'papers_ok' => (bool) $this->validated('papers_ok'), 'keep_photos' => (bool) $this->validated('keep_photos'), 'key' => strtolower((string) $v('key')),
        ];
    }

    /** @return list<array{place: string, file: UploadedFile}> in the order of the form */
    public function pictures(): array
    {
        return self::sorted((array) $this->file('photos', []));
    }

    /** @param array<string, mixed> $sent place => one file or several @return list<array{place: string, file: UploadedFile}> */
    public static function sorted(array $sent): array
    {
        $out = [];

        foreach (RentalHandoverPhoto::PLACES as $place) {
            $files = $sent[$place] ?? [];

            foreach (is_array($files) ? $files : [$files] as $file) {
                if ($file instanceof UploadedFile) {
                    $out[] = ['place' => $place, 'file' => $file];
                }
            }
        }

        return $out;
    }

    public function attributes(): array
    {
        return (array) __('rental_handovers.fields') + ['things.*.note' => __('rental_handovers.fields.thing_note'), 'things.*.state' => __('rental_handovers.fields.things')];
    }

    public function messages(): array
    {
        return ['km.required' => __('rental_handovers.errors.km_missing'), 'confirmed_name.required_if' => __('rental_handovers.errors.confirmed_name')];
    }
}
