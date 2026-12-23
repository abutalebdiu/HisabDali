<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Support\PriceLimits;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceOffer;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\Upazilas;
use Illuminate\Validation\Validator;

/** M81.02 Who the provider is for buyers. Added by hand (batch 22). */
class ProviderRequest extends FormRequest
{
    use ChecksPublicWords;

    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['experience_years', 'visit', 'at_once'];
    }

    protected function textFields(): array
    {
        return ['name', 'about'];
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'min:2', ...FieldRules::shortText(100)],
            'kind' => ['required', ...FieldRules::oneOf(Provider::KINDS)],
            'experience_years' => ['nullable', ...FieldRules::count(0, (int) ProviderRules::get('years_max'))],
            'about' => ['nullable', ...FieldRules::longText((int) ProviderRules::get('about_max'))],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', 'max:80', Upazilas::rule($this->input('district'))],
            'visit' => ['nullable', ...FieldRules::moneyOrZero()],
            'at_once' => ['required', ...FieldRules::count(1, (int) ProviderRules::get('at_once_max'))],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $this->checkWords($validator, ['name' => true, 'about' => false]);

            if ($validator->errors()->has('visit') || ($provider = Providers::of(CurrentBusiness::get())) === null) {
                return;
            }

            // The general charge counts for quoted services without a charge of their own.
            foreach ($provider->offers()->where('is_on', true)->whereNull('visit_paisa')->whereHas('item', fn ($q) => $q->where('price_type', 'visit_quote'))->with('item.category')->get() as $offer) {
                /** @var ServiceOffer $offer */
                $why = blank($this->input('visit')) ? __('service_providers.errors.visit_needed') : PriceLimits::refuse($offer->item, null, Money::toPaisa((string) $this->input('visit')), true);

                if ($why !== null) {
                    $validator->errors()->add('visit', $offer->item->label().': '.$why);

                    return;
                }
            }
        }];
    }

    /** @return array<string, mixed> as Providers::save() takes it */
    public function details(): array
    {
        $data = $this->validated();

        return [
            'name' => $data['name'], 'kind' => $data['kind'], 'experience_years' => filled($data['experience_years'] ?? null) ? (int) $data['experience_years'] : null, 'about' => $data['about'] ?? null ?: null,
            'district' => $data['district'], 'upazila' => $data['upazila'], 'visit_paisa' => filled($data['visit'] ?? null) ? Money::toPaisa((string) $data['visit']) : null, 'at_once' => (int) $data['at_once'],
        ];
    }

    public function attributes(): array
    {
        return (array) __('service_providers.fields');
    }
}
