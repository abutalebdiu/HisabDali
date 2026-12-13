<?php

namespace App\Modules\AdminUsers\Requests;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;

/**
 * M24.02 Lock, unlock and sign out (PG-D04): every action needs a reason,
 * 10 to 250 characters (SRS M24.02 field "reason", FR-M24.02-10).
 * Written by hand: the generated UserRequest is for add / edit forms, and
 * admins never add or edit a person's account.
 */
class UserActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may do this is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'min:'.config('hisabdali.admin_users.reason_min', 10), ...FieldRules::shortText(config('hisabdali.admin_users.reason_max', 250))],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => __('users.reason')];
    }
}
