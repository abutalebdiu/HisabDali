<?php

namespace App\Modules\BigListings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BigListings\Support\BigSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M15.14 Coming to see a thing: the buyer's first wish (route shop.big.viewing),
 * the buyer's later steps, or the seller's. The day and time are looked at
 * against the seller's hours in ViewingTimes. Added by hand (batch 17).
 */
class ViewingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'note', 'answer'];
    }

    public function rules(): array
    {
        $time = ['date_format:H:i'];
        $day = ['date_format:Y-m-d'];

        return match (true) {
            $this->routeIs('shop.big.viewing') => [
                'day' => ['required', ...$day], 'time' => ['required', ...$time], 'name' => ['required', ...FieldRules::personName()], 'mobile' => ['required', ...FieldRules::mobile()],
                'note' => ['nullable', ...FieldRules::longText((int) BigSettings::get('note_max'))],
            ],
            $this->routeIs('panel.*') => [
                'step' => ['required', Rule::in(['accept', 'offer', 'refuse', 'call_off', 'done', 'missed'])],
                'answer' => ['nullable', 'required_if:step,refuse,call_off', ...FieldRules::shortText((int) BigSettings::get('answer_max'))],
                'day' => ['nullable', 'required_if:step,offer', ...$day], 'time' => ['nullable', 'required_if:step,offer', ...$time],
            ],
            default => [
                'step' => ['required', Rule::in(['accept', 'again', 'withdraw'])], 'key' => ['nullable', 'string', 'max:40'],
                'day' => ['nullable', 'required_if:step,again', ...$day], 'time' => ['nullable', 'required_if:step,again', ...$time],
            ],
        };
    }

    public function messages(): array
    {
        $needed = ['day.required_if' => __('listing_viewings.pick_day'), 'time.required_if' => __('listing_viewings.pick_time')];

        return $needed + ['answer.required_if' => __('big_listings.errors.reason')];
    }

    public function attributes(): array
    {
        return __('listing_viewings.fields');
    }
}
