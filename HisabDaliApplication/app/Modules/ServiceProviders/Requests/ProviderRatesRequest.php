<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Modules\ServiceProviders\Support\ProviderRules;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M81.02 The list of labour and parts, all lines in one form; a line without a name goes away. Added by hand (batch 22). */
class ProviderRatesRequest extends FormRequest
{
    use ChecksPublicWords;

    private ?Provider $provider = null;

    public function authorize(): bool
    {
        abort_if($this->provider() === null, 404);

        return true;
    }

    protected function numericFields(): array
    {
        return ['rates.*.price'];
    }

    protected function textFields(): array
    {
        return ['rates.*.name', 'rates.*.unit'];
    }

    public function rules(): array
    {
        return [
            'rates' => ['nullable', 'array', 'max:500'],
            'rates.*' => ['array'],
            'rates.*.id' => ['nullable', 'uuid'],
            'rates.*.kind' => ['required', ...FieldRules::oneOf(ServiceRate::KINDS)],
            'rates.*.name' => ['nullable', ...FieldRules::shortText(100)],
            'rates.*.unit' => ['nullable', ...FieldRules::shortText(30)],
            'rates.*.price' => ['nullable', ...FieldRules::money()],
            'rates.*.category' => ['nullable', 'uuid', Rule::in(Catalog::categories()->modelKeys())],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $filled = 0;

            foreach ((array) $this->input('rates') as $i => $row) {
                [$name, $price] = is_array($row) ? [$row['name'] ?? null, $row['price'] ?? null] : [null, null];
                $filled += filled($name) ? 1 : 0;

                if (filled($name) && blank($price)) {
                    $validator->errors()->add('rates.'.$i.'.price', __('service_providers.errors.rate_price'));
                } elseif (blank($name) && filled($price) && blank($row['id'] ?? null)) {
                    $validator->errors()->add('rates.'.$i.'.name', __('service_providers.errors.rate_name'));
                }

                $this->checkWords($validator, ['rates.'.$i.'.name' => true, 'rates.'.$i.'.unit' => true]);
            }

            if ($filled > (int) ProviderRules::get('rates_max')) {
                $validator->errors()->add('rates', __('service_providers.errors.too_many_rates', ['most' => Display::number(ProviderRules::get('rates_max'))]));
            }
        }];
    }

    public function provider(): ?Provider
    {
        return $this->provider ??= Providers::of(CurrentBusiness::get());
    }

    /** @return list<array{id: ?string, kind: string, name: string, unit: ?string, price_paisa: int, category_id: ?string}> */
    public function rows(): array
    {
        return array_values(array_map(fn (array $r) => ['id' => $r['id'] ?? null, 'kind' => $r['kind'], 'name' => $r['name'], 'unit' => ($r['unit'] ?? null) ?: null, 'price_paisa' => Money::toPaisa((string) $r['price']), 'category_id' => ($r['category'] ?? null) ?: null],
            array_filter((array) $this->validated('rates'), fn ($r) => filled($r['name'] ?? null))));
    }

    public function attributes(): array
    {
        return collect((array) __('service_providers.prices.rate'))->mapWithKeys(fn ($label, $key) => ['rates.*.'.$key => $label])->all();
    }
}
