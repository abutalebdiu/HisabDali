<?php

namespace App\Modules\BigListings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BigListings\Models\BigBrand;
use App\Modules\BigListings\Models\BigKind;
use App\Modules\BigListings\Models\BigListing;
use App\Modules\BigListings\Support\BigListings;
use App\Modules\BigListings\Support\BigSettings;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListing;
use App\Modules\Sellers\Models\SellerStore;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** M15.14 The form of a vehicle or big machine. What belongs to another choice (a last day without the paper, a price with "ask") is dropped in BigListings. Added by hand (batch 17). */
class BigListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    private function big(): ?BigListing
    {
        $listing = $this->route('onlineListing');

        return $listing instanceof OnlineListing && $listing->isBig() ? $listing->big : null;
    }

    protected function numericFields(): array
    {
        return ['made_year', 'km', 'cc', 'price', 'view_from', 'view_to', 'fitness_until', 'tax_until'];
    }

    protected function mobileFields(): array
    {
        return ['call_mobile'];
    }

    protected function textFields(): array
    {
        return ['name', 'name_en', 'description', 'brand_text', 'model', 'registration_no', 'view_place'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        // The first of the list stands for "every day" in no box ticked.
        $this->merge(['view_days' => array_values(array_filter((array) $this->input('view_days', []), 'is_string'))]);
    }

    public function rules(): array
    {
        $big = $this->big();
        $ids = fn (array $options) => Rule::in(array_map('strval', array_keys($options)));
        $paper = ['required', ...FieldRules::oneOf(BigListing::PAPER)];

        return [
            'name' => ['required', 'min:2', ...FieldRules::shortText(140)],
            'name_en' => ['nullable', ...FieldRules::shortText(140)],
            'category_id' => ['required', $ids(BigListings::categoryOptions())],
            'description' => ['nullable', ...FieldRules::longText(5000)],
            'big_kind_id' => ['required', $ids(BigKind::options($big?->big_kind_id))],
            'big_brand_id' => ['nullable', $ids(BigBrand::options($big?->big_brand_id))],
            'brand_text' => ['nullable', ...FieldRules::shortText(60)],
            'model' => ['nullable', ...FieldRules::shortText(80)],
            'made_year' => ['nullable', ...FieldRules::count((int) BigSettings::get('year_from'), (int) now('Asia/Dhaka')->format('Y') + 1)],
            'km' => ['nullable', ...FieldRules::count(0, 5000000)],
            'fuel' => ['nullable', ...FieldRules::oneOf(BigListing::FUELS)],
            'gear' => ['nullable', ...FieldRules::oneOf(BigListing::GEARS)],
            'cc' => ['nullable', ...FieldRules::count(1, 100000)],
            'past' => ['nullable', ...FieldRules::oneOf(BigListing::PASTS)],
            'condition' => ['required', ...FieldRules::oneOf(BigListing::CONDITIONS)],
            'registration' => $paper,
            'registration_no' => ['nullable', 'min:4', ...FieldRules::shortText(40)],
            'fitness' => $paper,
            'fitness_until' => ['nullable', ...FieldRules::planDate()],
            'tax_token' => $paper,
            'tax_until' => ['nullable', ...FieldRules::planDate()],
            'price_kind' => ['required', ...FieldRules::oneOf(BigListing::PRICES)],
            'price' => ['nullable', 'required_unless:price_kind,'.BigListing::ASK, ...FieldRules::money()],
            'item_id' => ['nullable', 'uuid'],
            'call_mobile' => ['required', ...FieldRules::mobile()],
            'view_days' => ['array'],
            'view_days.*' => ['string', Rule::in(SellerStore::DAYS)],
            'view_from' => ['required', 'date_format:H:i'],
            'view_to' => ['required', 'date_format:H:i'],
            'view_place' => ['nullable', ...FieldRules::shortText(200)],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && (string) $this->input('view_to') <= (string) $this->input('view_from')) {
                $validator->errors()->add('view_to', __('big_listings.errors.hours'));
            }
        }];
    }

    /** @return array<string, mixed> */
    public function words(): array
    {
        return $this->safe()->only(['name', 'name_en', 'category_id', 'description']);
    }

    /** @return array<string, mixed> */
    public function facts(): array
    {
        $data = $this->validated();

        return ['price_paisa' => filled($data['price'] ?? null) ? Money::toPaisa((string) $data['price']) : null]
            + $this->safe()->except(['name', 'name_en', 'category_id', 'description', 'price', 'registration_no']);
    }

    public function registrationNumber(): ?string
    {
        return filled($this->validated('registration_no')) ? (string) $this->validated('registration_no') : null;
    }

    public function messages(): array
    {
        return ['price.required_unless' => __('big_listings.missing.price')];
    }

    public function attributes(): array
    {
        return __('big_listings.fields');
    }
}
