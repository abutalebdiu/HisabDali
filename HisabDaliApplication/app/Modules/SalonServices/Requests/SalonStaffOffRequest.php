<?php

namespace App\Modules\SalonServices\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\SalonServices\Support\SalonSettings;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/** M42.01 Days off of a staff member; to_on empty = one day. Added by hand (batch 26). */
class SalonStaffOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        $today = Carbon::now('Asia/Dhaka');

        return [
            'from_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays((int) SalonSettings::get('off_ahead'))->toDateString()],
            'to_on' => ['nullable', ...FieldRules::planDate(), 'after_or_equal:from_on'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $most = (int) SalonSettings::get('off_days');

            if ($validator->errors()->isEmpty() && Carbon::parse($this->input('from_on'))->diffInDays(Carbon::parse($this->last())) >= $most) {
                $validator->errors()->add('to_on', __('salon_services.errors.off_long', ['n' => Display::number($most)]));
            }
        }];
    }

    public function last(): string
    {
        return (string) ($this->input('to_on') ?: $this->input('from_on'));
    }

    public function attributes(): array
    {
        return (array) __('salon_services.fields');
    }
}
