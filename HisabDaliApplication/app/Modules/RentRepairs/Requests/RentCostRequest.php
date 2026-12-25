<?php

namespace App\Modules\RentRepairs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeMoney\Support\HomeMoneySettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentRepairs\Support\Costs;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M55.06 A cost of a repair or of a house. Whether house, heading and account are of this landlord is asked by Support\Costs. Added by hand (batch 34). */
class RentCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // permission on the route
    }

    protected function numericFields(): array
    {
        return ['sum'];
    }

    protected function textFields(): array
    {
        return ['who', 'words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            // A cost of a repair has its place and kind from the repair.
            'repair' => ['nullable', 'uuid'],
            'kind' => ['required_without:repair', 'nullable', ...FieldRules::oneOf(array_keys(Costs::KINDS))],
            'place' => ['required_without:repair', 'nullable', 'uuid'],
            'heading_id' => ['nullable', 'required_if:kind,other', 'uuid'],
            'sum' => ['required', ...FieldRules::money(), 'max:'.RentSettings::get('rent_max')],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', 'uuid'],
            'who' => ['nullable', ...FieldRules::shortText(80)],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'photo' => self::photoRules(),
        ];
    }

    /** @return list<string> */
    public static function photoRules(): array
    {
        return ['nullable', 'file', 'mimes:'.implode(',', (array) HomeMoneySettings::get('photo_mimes')), 'max:'.(int) HomeMoneySettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'];
    }

    public function messages(): array
    {
        return ['photo.mimes' => __('rent_costs.errors.photo'), 'photo.dimensions' => __('rent_costs.errors.photo'), 'photo.max' => __('rent_costs.errors.photo'), 'photo.uploaded' => __('rent_costs.errors.photo')];
    }

    public function attributes(): array
    {
        return (array) __('rent_costs.fields');
    }

    /** @return array<string, mixed> for Support\Costs::write(), the sum in paisa */
    public function values(): array
    {
        $v = $this->safe()->except(['photo', 'sum', 'repair']);

        return ['paisa' => Money::toPaisa((string) $this->validated('sum'))] + $v;
    }

    public function photo(): ?UploadedFile
    {
        return $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null;
    }
}
