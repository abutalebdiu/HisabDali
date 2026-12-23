<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceProviders\Models\ProviderPaper;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M81.10 A picture for HisabDali; a police clearance with its number and date, a trade licence with its number. Errors go to the bag of the kind, because the page has a form for each. Added by hand (batch 23). */
class ProviderPaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['number'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // Bangla digits are only for typing; letters stay.
        is_string($this->input('number')) && $this->merge(['number' => BanglaInput::digits($this->input('number'))]);
        $this->errorBag = (string) $this->route('kind');
        $this->redirect = route('panel.service_checks.index').'#'.(in_array($this->route('kind'), ProviderPaper::PHOTOS, true) ? 'photo' : $this->route('kind'));
    }

    public function rules(): array
    {
        $kind = (string) $this->route('kind');

        return [
            'picture' => ['required', 'file', 'image', 'mimes:'.implode(',', (array) ProviderRules::get('photo_mimes')), 'max:'.(int) ProviderRules::get('photo_kb')],
        ] + (in_array($kind, ProviderPaper::PHOTOS, true) ? [] : ['number' => ['required', 'min:3', ...FieldRules::shortText(60)]])
          + ($kind === ProviderPaper::POLICE ? ['issued_on' => ['required', 'date_format:Y-m-d', 'after:2015-01-01', 'before_or_equal:'.CarbonImmutable::now('Asia/Dhaka')->toDateString()]] : []);
    }

    public function attributes(): array
    {
        return (array) __('service_provider_checks.fields');
    }
}
