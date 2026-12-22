<?php

namespace App\Modules\AssetCare\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AssetCare\Models\AssetAssignment;
use App\Modules\AssetCare\Support\AssetCareSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M33.04 An asset is given, handed over or taken back. Added by hand (batch 21). */
class HolderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function givesBack(): bool
    {
        return $this->routeIs('*.back');
    }

    protected function numericFields(): array
    {
        return ['value'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Some browsers send the seconds too.
        $this->merge(['at' => is_string($this->input('at')) ? substr(str_replace(' ', 'T', trim((string) BanglaInput::digits($this->input('at')))), 0, 16) : $this->input('at'), 'duty_seen' => $this->boolean('duty_seen')]);
    }

    public function rules(): array
    {
        $first = Carbon::now('Asia/Dhaka')->subYears((int) AssetCareSettings::get('back_years'))->format('Y-m-d\TH:i');

        return [
            'asset_id' => $this->givesBack() ? ['exclude'] : ['required', 'uuid'],
            'person' => $this->givesBack() ? ['exclude'] : ['required', 'string', 'regex:/^(party|member):[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i'],
            'current' => $this->givesBack() ? ['exclude'] : ['nullable', 'uuid'],
            'at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:'.$first],
            'state' => ['nullable', ...FieldRules::oneOf(AssetAssignment::STATES)],
            'value' => ['nullable', 'numeric', 'decimal:0,1', 'min:0', 'max:'.(int) AssetCareSettings::get('value_max')],
            'note' => ['nullable', ...FieldRules::longText(300)],
            'duty_seen' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> as Holders::give() and takeBack() take it */
    public function details(): array
    {
        $v = fn (string $key) => ($x = $this->validated($key)) === '' ? null : $x;

        return [
            'person' => strtolower((string) $v('person')), 'current' => $v('current') === null ? null : strtolower((string) $v('current')), 'at' => Carbon::createFromFormat('Y-m-d\TH:i', (string) $v('at'), 'Asia/Dhaka'),
            'state' => $v('state'), 'value' => $v('value') === null ? null : (float) $v('value'), 'note' => $v('note'), 'duty_seen' => (bool) $v('duty_seen'),
        ];
    }

    public function messages(): array
    {
        return ['person.regex' => __('asset_care.errors.person')];
    }

    public function attributes(): array
    {
        return (array) __('asset_care.fields');
    }
}
