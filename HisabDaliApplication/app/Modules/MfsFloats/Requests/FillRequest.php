<?php

namespace App\Modules\MfsFloats\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Vouchers\Controllers\TransferController;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M65.01 Filling a float, giving back, or moving from one place to another: the common transfer in a small form. Added by hand (batch 39). */
class FillRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['amount'];
    }

    public function rules(): array
    {
        $ids = TransferController::paymentAccounts()->pluck('id')->map(strval(...))->all();

        return [
            'from' => ['required', Rule::in($ids)],
            'to' => ['required', Rule::in($ids), 'different:from'],
            'amount' => ['required', ...FieldRules::money()],
            'form_key' => ['required', 'uuid'],
            'sure' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['to.different' => __('mfs_floats.errors.same_place')];
    }

    public function attributes(): array
    {
        return ['from' => __('mfs_floats.fill.from'), 'to' => __('mfs_floats.fill.to'), 'amount' => __('mfs_floats.fill.amount')];
    }
}
