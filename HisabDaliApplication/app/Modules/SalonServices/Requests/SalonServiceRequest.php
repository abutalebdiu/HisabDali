<?php

namespace App\Modules\SalonServices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Support\FieldRules;

/** M42.01 A service of the salon, or a package of several. Names in use and the services of a package are checked by Services::save. Added by hand (batch 26). */
class SalonServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['minutes', 'price', 'sort'];
    }

    protected function textFields(): array
    {
        return ['name_bn', 'name_en', 'note'];
    }

    public function rules(): array
    {
        return [
            'name_bn' => ['required', ...FieldRules::shortText(120)],
            'name_en' => ['nullable', ...FieldRules::shortText(120)],
            'kind' => ['required', ...FieldRules::oneOf((array) SalonSettings::get('kinds'))],
            'for_whom' => ['required', ...FieldRules::oneOf((array) SalonSettings::get('for_whom'))],
            'minutes' => ['required', ...FieldRules::count(...SalonSettings::get('minutes'))],
            'price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:9999999.99'],
            'price_from' => ['nullable', 'boolean'],
            'note' => ['nullable', ...FieldRules::shortText(200)],
            'sort' => ['nullable', ...FieldRules::count(0, 9999)],
            'is_package' => ['nullable', 'boolean'],
            'parts' => ['nullable', 'array', 'max:100'],
            'parts.*' => ['uuid'],
        ];
    }

    /** As Services::save() takes it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();

        return [
            'name_bn' => $data['name_bn'], 'name_en' => $data['name_en'] ?? null, 'kind' => $data['kind'], 'for_whom' => $data['for_whom'], 'minutes' => (int) $data['minutes'],
            'price_paisa' => ($data['price'] ?? null) === null ? null : Money::toPaisa((string) $data['price']),
            'price_from' => (bool) ($data['price_from'] ?? false), 'note' => $data['note'] ?? null, 'sort' => (int) ($data['sort'] ?? 0),
            'is_package' => (bool) ($data['is_package'] ?? false), 'parts' => $data['parts'] ?? [],
        ];
    }

    public function attributes(): array
    {
        return (array) __('salon_services.fields');
    }
}
