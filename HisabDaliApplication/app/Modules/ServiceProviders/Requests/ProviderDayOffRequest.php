<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M81.04 A day off; without a slot the whole day. Added by hand (batch 22). */
class ProviderDayOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (is_string($this->input('day'))) {
            $this->merge(['day' => trim((string) BanglaInput::digits($this->input('day')))]);
        }
    }

    public function rules(): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka');

        return [
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->addDays((int) ProviderRules::get('off_ahead'))->toDateString()],
            'slots' => ['nullable', 'array'],
            'slots.*' => FieldRules::oneOf(Slots::all()),
            'note' => ['nullable', ...FieldRules::shortText(150)],
        ];
    }

    /** Null = the whole day, also when every slot is ticked. @return list<string>|null */
    public function slots(): ?array
    {
        $slots = array_values(array_unique((array) ($this->validated('slots') ?? [])));

        return $slots === [] || array_diff(Slots::all(), $slots) === [] ? null : $slots;
    }

    public function messages(): array
    {
        $window = __('service_providers.errors.day_window', ['days' => Display::number(ProviderRules::get('off_ahead'))]);

        return ['day.date_format' => $window, 'day.after_or_equal' => $window, 'day.before_or_equal' => $window];
    }

    public function attributes(): array
    {
        return ['day' => __('service_providers.fields.day'), 'slots.*' => __('service_providers.fields.slots'), 'note' => __('service_providers.fields.note')];
    }
}
