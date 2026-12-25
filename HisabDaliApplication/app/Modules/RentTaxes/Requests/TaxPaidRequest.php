<?php

namespace App\Modules\RentTaxes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Properties\Support\RentSettings;
use App\Modules\RentRepairs\Requests\RentCostRequest;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;

/** M55.06 "দিয়েছি": a part of a tax is paid. Added by hand (batch 34). */
class TaxPaidRequest extends FormRequest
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
        return ['receipt_no', 'words'];
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'sum' => ['required', ...FieldRules::money(), 'max:'.RentSettings::get('rent_max')],
            'day' => ['required', ...FieldRules::businessDate()],
            'account_id' => ['required', 'uuid'],
            'receipt_no' => ['nullable', ...FieldRules::shortText(60)],
            'words' => ['nullable', ...FieldRules::shortText(300)],
            'photo' => RentCostRequest::photoRules(),
        ];
    }

    public function messages(): array
    {
        return ['photo.mimes' => __('rent_taxes.errors.photo'), 'photo.dimensions' => __('rent_taxes.errors.photo'), 'photo.max' => __('rent_taxes.errors.photo'), 'photo.uploaded' => __('rent_taxes.errors.photo')];
    }

    public function attributes(): array
    {
        return (array) __('rent_taxes.fields');
    }

    /** @return array<string, mixed> for Support\Taxes::pay(), the sum in paisa */
    public function values(): array
    {
        return ['paisa' => Money::toPaisa((string) $this->validated('sum'))] + $this->safe()->except(['photo', 'sum']);
    }

    public function photo(): ?UploadedFile
    {
        return $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null;
    }
}
