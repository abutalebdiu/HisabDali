<?php

namespace App\Modules\SalonPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M42.03 A package given up or a card cancelled: money back, set against dues, why. Added by hand (batch 26). */
class SalonGiveBackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['back', 'off_due'];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'back' => ['nullable', ...FieldRules::moneyOrZero()],
            'off_due' => ['nullable', ...FieldRules::moneyOrZero()],
            'account_id' => ['nullable', 'uuid', Rule::requiredIf(fn () => (float) $this->input('back') > 0), Rule::exists('accounts', 'id')->where('business_id', CurrentBusiness::id())->where('is_payment_account', true)->where('status', 'active')],
            'reason' => ['required', ...FieldRules::shortText(200)],
        ];
    }

    public function attributes(): array
    {
        return ['back' => __('salon_packages.back.money'), 'off_due' => __('salon_packages.back.off_due'), 'account_id' => __('salon_packages.back.account'), 'reason' => __('salon_packages.reason')];
    }
}
