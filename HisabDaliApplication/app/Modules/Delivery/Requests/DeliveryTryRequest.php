<?php

namespace App\Modules\Delivery\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Delivery\Models\DeliveryTry;
use App\Modules\Delivery\Support\DeliverySettings;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M19.02 The buyer was not there: why, and when the seller comes again. Added by hand (batch 14). */
class DeliveryTryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['try_note'];
    }

    protected function numericFields(): array
    {
        return ['next_on'];
    }

    public function rules(): array
    {
        $today = Carbon::now('Asia/Dhaka');

        return [
            'try_reason' => ['required', ...FieldRules::oneOf(DeliveryTry::REASONS)],
            'try_note' => ['nullable', 'required_if:try_reason,other', ...FieldRules::shortText(300)],
            'next_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays((int) DeliverySettings::get('next_try_days'))->toDateString()],
        ];
    }

    public function attributes(): array
    {
        return (array) __('delivery.try.fields');
    }
}
