<?php

namespace App\Modules\SiteMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceCatalog\Support\Slots;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\MarketCategories;
use App\Support\Site\Upazilas;
use Illuminate\Support\Carbon;

/** The short form on /services: what somebody needs done, and where. Bangla and English digits both. Added by hand (batch 20). */
class ServiceAskRequest extends FormRequest
{
    public const DAYS_AHEAD = 30;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['date'];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        // Not the area (batch 22): cleaning changes how "য়" and "ড়" are kept, and then 84 upazilas of the list were refused.
        return ['need', 'name'];
    }

    public function rules(): array
    {
        $today = Carbon::now('Asia/Dhaka');

        return [
            'kind' => ['required', ...FieldRules::oneOf(array_column(MarketCategories::in('services'), 'slug'))],
            'need' => ['required', 'string', 'min:10', 'max:500'],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'area' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before_or_equal:'.$today->copy()->addDays(self::DAYS_AHEAD)->toDateString()],
            'slot' => ['nullable', ...FieldRules::oneOf(Slots::all())],
            'name' => ['required', ...FieldRules::personName()],
            'mobile' => ['required', ...FieldRules::mobile()],
        ];
    }

    public function attributes(): array
    {
        return __('site_messages.ask.fields');
    }
}
