<?php

namespace App\Modules\Featured\Requests;

use App\Http\Requests\FormRequest;
use App\Models\ProductCategory;
use App\Modules\Featured\Models\FeaturedListing;
use App\Modules\Featured\Support\FeaturedSettings;
use App\Modules\Ledger\Support\Money;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M21.03 The rules of products in front. Selling cannot be switched on without a price. Added by hand (batch 18). */
class FeaturedSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...array_keys(FeaturedSettings::RANGES), ...$this->prices()];
    }

    /** @return list<string> */
    private function prices(): array
    {
        return array_map(fn (string $place) => 'price_'.$place, FeaturedListing::PLACES);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (FeaturedSettings::SWITCHES as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return array_map(fn (array $range) => ['required', ...FieldRules::count(...$range)], FeaturedSettings::RANGES)
            + array_fill_keys(FeaturedSettings::SWITCHES, ['required', 'boolean'])
            + array_fill_keys($this->prices(), ['nullable', 'numeric', 'decimal:0,2', 'min:1', 'max:100000'])
            + ['never' => ['nullable', 'array', 'max:500'], 'never.*' => ['uuid', Rule::exists(ProductCategory::class, 'id')]];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->boolean('sell') && array_filter(array_map(fn (string $k) => $this->input($k), $this->prices())) === []) {
                $validator->errors()->add('sell', __('featured.errors.no_price'));
            }

            if ($this->boolean('sell') && ! $this->boolean('on')) {
                $validator->errors()->add('sell', __('featured.errors.sell_needs_on'));
            }

            if ($validator->errors()->isEmpty() && (int) $this->input('days_min') > (int) $this->input('days_max')) {
                $validator->errors()->add('days_max', __('featured.errors.days_order'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $data = $this->validated();
        $values = ['never' => array_values(array_unique(array_map(strval(...), (array) ($data['never'] ?? []))))];

        foreach (array_keys(FeaturedSettings::RANGES) as $key) {
            $values[$key] = (int) $data[$key];
        }

        foreach (FeaturedSettings::SWITCHES as $key) {
            $values[$key] = (bool) $data[$key];
        }

        foreach ($this->prices() as $key) {
            $values[$key] = filled($data[$key] ?? null) ? Money::toPaisa((string) $data[$key]) : null;
        }

        return $values;
    }

    public function attributes(): array
    {
        return __('featured.settings.fields');
    }
}
