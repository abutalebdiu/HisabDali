<?php

namespace App\Http\Requests\Site;

use App\Http\Requests\FormRequest;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use App\Support\Site\SampleServices;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Book a service (PG-P33, M81.04, M81.05; field rules in SRS Part 8 §8.4).
 * The buyer picks the provider; the price shown now is the price kept.
 * Bangla and English digits are both accepted in the quantity and the
 * mobile number. Kept for the admins by App\Modules\SiteMessages (batch 20).
 */
class BookingRequest extends FormRequest
{
    /** How far ahead a booking can be made (days, admin setting). */
    public const DAYS_AHEAD = 30;

    public const PAYMENTS = ['cash', 'bkash', 'nagad'];

    public function authorize(): bool
    {
        return true;
    }

    /** The date is listed too, so a typed "২০২৬-১২-১৫" reads as 2026-12-15. */
    protected function numericFields(): array
    {
        return ['quantity', 'date'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['area', 'address', 'problem', 'name'];
    }

    public function rules(): array
    {
        $service = SampleServices::find((string) $this->route('slug'));
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $last = Carbon::now('Asia/Dhaka')->addDays(self::DAYS_AHEAD)->toDateString();

        return [
            'option' => ['required', ...FieldRules::oneOf($service ? array_column($service['options'], 'key') : [])],
            'quantity' => ['required', ...FieldRules::count(1, 10)],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'area' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'address' => ['required', 'string', 'min:10', 'max:300'],
            'date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}", "before_or_equal:{$last}"],
            'slot' => ['required', ...FieldRules::oneOf(SampleServices::SLOTS)],
            'problem' => ['nullable', ...FieldRules::longText(500)],
            'provider' => ['required', ...FieldRules::oneOf(array_keys(SampleServices::providers()))],
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
            'payment' => ['required', ...FieldRules::oneOf(self::PAYMENTS)],
        ];
    }

    /** The chosen provider must offer this service in the buyer's district (M81.03, M81.05). */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $provider = SampleServices::provider((string) $this->input('provider'));
            $service = (string) $this->route('slug');
            if ($provider && (! isset($provider['prices'][$service]) || $provider['district'] !== $this->input('district'))) {
                $v->errors()->add('provider', __('market.book.errors.provider_area'));
            }
        });
    }

    public function attributes(): array
    {
        return __('market.book.fields');
    }
}
