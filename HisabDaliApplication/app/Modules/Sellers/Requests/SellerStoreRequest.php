<?php

namespace App\Modules\Sellers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sellers\Models\SellerStore;
use App\Modules\Sellers\Support\SellerSettings;
use App\Modules\Sellers\Support\SellerStores;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\UnionPick;
use App\Support\Site\Upazilas;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M15.03 The store page form (/panel/seller/store). Added by hand (batch
 * 10): the address of the page (Latin small letters, digits and hyphens,
 * unique, not a reserved word), opening days and hours (Bangla digits
 * accepted), the phone only when it is to be shown, a logo and a cover.
 */
class SellerStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may open this form is checked on the route (permission middleware).
        return true;
    }

    protected function mobileFields(): array
    {
        return ['phone'];
    }

    protected function textFields(): array
    {
        return ['name', 'about', 'address_line'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $this->merge([
            'slug' => mb_strtolower(trim((string) BanglaInput::digits((string) $this->input('slug')))),
            'opens_at' => BanglaInput::digits((string) $this->input('opens_at')) ?: null,
            'closes_at' => BanglaInput::digits((string) $this->input('closes_at')) ?: null,
            // An unticked box sends nothing; read it as false.
            'show_phone' => $this->boolean('show_phone'),
            'has_pickup' => $this->boolean('has_pickup'),
            'is_published' => $this->boolean('is_published'),
            'open_days' => array_values((array) $this->input('open_days', [])),
            // A union of another upazila is one that was not picked again (batch 50).
            'union_name' => UnionPick::read(is_string($d = $this->input('district')) ? $d : null, is_string($u = $this->input('upazila')) ? $u : null, $this->input('union_name')),
        ]);
    }

    public function rules(): array
    {
        $side = (int) SellerSettings::get('image_max_side');
        $image = ['nullable', 'file', 'mimes:'.implode(',', (array) SellerSettings::get('image_mimes')),
            'max:'.(int) SellerSettings::get('image_max_kb'), "dimensions:max_width={$side},max_height={$side}"];

        return [
            'name' => ['required', 'min:2', ...FieldRules::shortText(80)],
            'slug' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn((array) SellerSettings::get('reserved_slugs')),
                Rule::unique('seller_stores', 'slug')->where(fn ($q) => $q->where('business_id', '!=', CurrentBusiness::id()))],
            'about' => ['nullable', ...FieldRules::longText((int) SellerSettings::get('about_max'))],
            'show_phone' => ['required', 'boolean'],
            'phone' => ['nullable', 'required_if:show_phone,true', ...FieldRules::mobile()],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['required', 'string', Upazilas::rule($this->input('district'))],
            'union_name' => ['nullable', 'string'],
            'address_line' => ['nullable', ...FieldRules::shortText(200)],
            'open_days' => ['array'],
            'open_days.*' => ['string', Rule::in(SellerStore::DAYS)],
            'opens_at' => ['nullable', 'date_format:H:i', 'required_with:closes_at'],
            'closes_at' => ['nullable', 'date_format:H:i', 'required_with:opens_at'],
            'has_pickup' => ['required', 'boolean'],
            'is_published' => ['required', 'boolean'],
            'logo' => $image,
            'cover' => $image,
            'remove' => ['nullable', 'array'],
            'remove.*' => ['string', Rule::in(SellerStores::IMAGES)],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $from = $this->input('opens_at');
                if ($from !== null && $from === $this->input('closes_at') && ! $validator->errors()->has('opens_at')) {
                    $validator->errors()->add('closes_at', __('seller_store.errors.same_hours'));
                }
            },
        ];
    }

    /** Fields of the row. */
    public function storeData(): array
    {
        return $this->safe()->except(['logo', 'cover', 'remove']);
    }

    /** @return array<string, UploadedFile> */
    public function images(): array
    {
        return array_filter(['logo' => $this->file('logo'), 'cover' => $this->file('cover')], fn ($f) => $f instanceof UploadedFile);
    }

    /** @return list<string> */
    public function removals(): array
    {
        return array_values((array) ($this->validated('remove') ?? []));
    }

    public function attributes(): array
    {
        $names = [];
        foreach (['name', 'slug', 'about', 'show_phone', 'phone', 'district', 'upazila', 'union_name', 'address_line', 'open_days', 'opens_at', 'closes_at', 'has_pickup', 'is_published', 'logo', 'cover'] as $field) {
            $names[$field] = __('seller_store.fields.'.$field);
        }

        return $names;
    }

    public function messages(): array
    {
        return [
            'slug.regex' => __('seller_store.errors.slug'),
            'slug.not_in' => __('seller_store.errors.slug_taken'),
            'slug.unique' => __('seller_store.errors.slug_taken'),
            'phone.required_if' => __('seller_store.errors.phone'),
        ];
    }
}
