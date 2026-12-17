<?php

namespace App\Modules\Pos\Requests;

use App\Http\Requests\FormRequest;

/**
 * M14.04 The staff who may sell at one outlet: ticked user ids. Members
 * who are not active staff of the business are dropped by
 * PosOutlets::setStaff. Written by hand (batch 9).
 */
class OutletStaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'users' => ['array', 'max:500'],
            'users.*' => ['uuid'],
        ];
    }

    /** @return list<string> */
    public function userIds(): array
    {
        return array_values(array_map('strval', (array) ($this->validated()['users'] ?? [])));
    }
}
