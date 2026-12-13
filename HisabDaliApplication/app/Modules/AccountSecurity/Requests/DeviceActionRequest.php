<?php

namespace App\Modules\AccountSecurity\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\DeviceProtectionSettings;
use App\Support\FieldRules;

/**
 * M25.06 Lock, unlock or wipe a phone, and an owner's "cut this phone off"
 * (written by hand; the generated DeviceBusinessWipeRequest was for an add
 * form, and orders are never typed in). The reason is optional for the
 * person's own phones and the owner (0–200 characters); support admins must
 * give 10–200 characters (FR-M24.02-10 style). A whole wipe needs the
 * "I understand" tick, because unsent entries on that phone are lost.
 */
class DeviceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route and in the controller.
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        $admin = $this->routeIs('admin.*');
        [$min, $max] = (array) DeviceProtectionSettings::get($admin ? 'admin_reason' : 'reason') + [0, 200];
        $wipe = $this->routeIs('*.wipe');

        return [
            'reason' => [$admin ? 'required' : 'nullable', ...($min > 0 ? ['min:'.$min] : []), ...FieldRules::shortText((int) $max)],
            'understood' => $wipe ? ['accepted'] : ['nullable'],
        ];
    }

    public function attributes(): array
    {
        return [
            'reason' => __('device_protection.reason'),
            'understood' => __('device_protection.understood'),
        ];
    }
}
