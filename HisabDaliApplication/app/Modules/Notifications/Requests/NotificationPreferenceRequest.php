<?php

namespace App\Modules\Notifications\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Notifications\Support\NotifySettings;
use Illuminate\Validation\Validator;

/**
 * M22.03 Push choices (PG-A65 tab "সেটিংস", PUT /me/notification-preferences).
 * Added by hand. business_id empty = all businesses; it must be one of the
 * person's active businesses. groups.<group> is a yes/no per switchable
 * group; a change to the security group is refused with MSG-M22.03-08
 * (FR-M22.03-08), and so is any other channel than push.
 */
class NotificationPreferenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'business_id' => ['nullable', 'uuid'],
            'groups' => ['nullable', 'array'],
            'groups.*' => ['nullable', 'boolean'],
            'channel' => ['nullable', 'in:push'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $groups = array_keys((array) $this->input('groups', []));

                foreach ($groups as $group) {
                    if (in_array($group, (array) NotifySettings::get('locked_groups'), true)) {
                        $validator->errors()->add('groups.'.$group, __('notifications.msg.security_locked'));
                    } elseif (! in_array($group, NotifySettings::groups(), true)) {
                        $validator->errors()->add('groups', __('notifications.msg.unknown_group'));
                    }
                }

                $business = $this->input('business_id');
                if (is_string($business) && $business !== '' && ! $this->user()->activeMemberships()->where('business_id', $business)->exists()) {
                    $validator->errors()->add('business_id', __('notifications.msg.not_your_business'));
                }
            },
        ];
    }

    /** groups with real booleans. @return array{business_id: ?string, groups: array<string, bool>} */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $groups = [];

        foreach ((array) ($data['groups'] ?? []) as $group => $value) {
            $groups[$group] = in_array($value, [true, 1, '1', 'true'], true);
        }

        $out = ['business_id' => ($data['business_id'] ?? null) ?: null, 'groups' => $groups];

        return $key === null ? $out : data_get($out, $key, $default);
    }

    public function attributes(): array
    {
        return [
            'business_id' => __('notifications.prefs.scope'),
            'groups' => __('notifications.prefs.groups'),
        ];
    }
}
