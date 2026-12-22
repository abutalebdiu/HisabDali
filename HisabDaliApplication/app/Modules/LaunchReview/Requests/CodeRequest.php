<?php

namespace App\Modules\LaunchReview\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\LaunchReview\Support\LaunchSettings;
use App\Modules\LaunchReview\Support\ShopDoor;
use App\Support\FieldRules;

/** M26.05 What only a super admin does with a fresh authenticator code: sign, end a review, open or close the shop, the settings. Added by hand (batch 18). */
class CodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['code', ...array_keys(LaunchSettings::EDITABLE)];
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        $rules = ['code' => ['required', 'string', 'max:20']];

        if ($this->routeIs('admin.launch_review.sign')) {
            return $rules + ['agree' => ['accepted']];
        }

        $rules['reason'] = ['required', ...FieldRules::shortText(300), 'min:5'];

        if ($this->routeIs('admin.launch_review.shop')) {
            $rules['state'] = ['required', ...FieldRules::oneOf([ShopDoor::TRIAL, ShopDoor::CLOSED, ShopDoor::OPEN])];
        }

        if ($this->routeIs('admin.launch_review.settings.save')) {
            foreach (LaunchSettings::RANGES as $key => $range) {
                $rules[$key] = ['required', ...FieldRules::count(...$range)];
            }
        }

        return $rules;
    }

    public function attributes(): array
    {
        return ['code' => __('system_health.restore.code')] + (array) __('launch_review.fields');
    }
}
