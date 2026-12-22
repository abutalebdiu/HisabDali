<?php

namespace App\Modules\Commission\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Commission\Support\CommissionSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;

/** M18.09 One seller's own limit (empty = the general one, 0 = none) and time in which they are not stopped. Added by hand (batch 14). */
class SellerLimitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['due_limit'];
    }

    protected function textFields(): array
    {
        return ['limit_note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['extra_until' => BanglaInput::digits($this->input('extra_until'))]);
    }

    public function rules(): array
    {
        [$min, $max] = (array) CommissionSettings::get('reason');
        $today = Carbon::now('Asia/Dhaka');

        return [
            'due_limit' => ['nullable', ...FieldRules::count(0, 10000000)],
            'extra_until' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays((int) CommissionSettings::get('extra_days_max'))->toDateString()],
            'limit_note' => ['required', ...FieldRules::shortText($max), 'min:'.$min],
        ];
    }

    public function limitPaisa(): ?int
    {
        return filled($this->validated('due_limit')) ? (int) $this->validated('due_limit') * 100 : null;
    }

    public function attributes(): array
    {
        return __('seller_dues.limit.fields');
    }
}
