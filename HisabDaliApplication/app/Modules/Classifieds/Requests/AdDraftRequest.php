<?php

namespace App\Modules\Classifieds\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AccountSecurity\Support\Mobile;
use App\Modules\AdWriter\Support\AdWriterSettings;
use App\Modules\Classifieds\Models\Ad;
use App\Modules\Classifieds\Models\AdBrand;
use App\Modules\Classifieds\Models\AdCategory;
use App\Modules\Classifieds\Models\AdField;
use App\Modules\Classifieds\Support\AdCheck;
use App\Modules\Classifieds\Support\AdException;
use App\Modules\Classifieds\Support\AdPhotos;
use App\Modules\Classifieds\Support\Ads;
use App\Modules\Classifieds\Support\AdSettings;
use App\Modules\Classifieds\Support\AdTree;
use App\Support\FieldRules;
use App\Support\Site\Locations;
use App\Support\Site\UnionPick;
use App\Support\Site\Upazilas;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * M80.02, M80.03 The whole form of a draft. A draft may be half done, so
 * nothing is required here, only what was typed must make sense; what is
 * still missing is said by AdCheck when the poster wants to send it. The
 * pictures are kept even when a word beside them is wrong: a browser does not
 * send them twice. Added by hand (batch 19).
 */
class AdDraftRequest extends FormRequest
{
    /** Buttons that need a picture's id after a colon. */
    private const PHOTO_ACTS = ['photo_first', 'photo_up', 'photo_down', 'photo_remove'];

    private const ACTS = ['save', 'category', 'upload', 'code', 'code_check', 'look', 'ai_write', 'ai_drop', 'ai_title', 'ai_description', 'ai_price'];

    private ?Ad $ad = null;

    private ?AdCategory $category = null;

    /** @var Collection<int, AdField>|null */
    private ?Collection $fields = null;

    /** @var list<string>|null */
    private ?array $photoProblems = null;

    public function authorize(): bool
    {
        return true;
    }

    /** The poster's own ad, or 404 before anything is read. */
    public function ad(): Ad
    {
        return $this->ad ??= Ads::mine($this->user(), (string) $this->route('ad'));
    }

    protected function numericFields(): array
    {
        return ['price', 'code', ...$this->fields()->whereIn('type', ['number', 'year'])->map(fn (AdField $f) => 'details.'.$f->key)->values()->all()];
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['title', 'description', 'area', 'name', 'ai_words', 'brand_name', 'model_name', ...$this->fields()->where('type', 'text')->map(fn (AdField $f) => 'details.'.$f->key)->values()->all()];
    }

    protected function prepareForValidation(): void
    {
        abort_unless($this->ad()->isDraft(), 409, __('classifieds.errors.not_draft'));

        // A suggested category is a button of its own.
        if (preg_match('/^category:([0-9a-f\-]{36})$/', (string) $this->act(), $m) === 1) {
            $this->merge(['category' => $m[1], 'do' => 'category']);
        }

        parent::prepareForValidation();
        $this->merge(['negotiable' => $this->boolean('negotiable'), 'exchange' => $this->boolean('exchange'), 'whatsapp' => $this->boolean('whatsapp')]);

        $moved = (string) $this->text('category') !== (string) $this->ad()->ad_category_id;
        $details = array_intersect_key(is_array($this->input('details')) ? $this->input('details') : [], array_flip($this->fields()->pluck('key')->all()));

        if ($moved) {
            // What was typed for the category before is kept only where the new one asks the same.
            $details = array_filter($details, fn ($v, $k) => is_string($v) && AdCheck::fits($this->fields()->firstWhere('key', $k), $v), ARRAY_FILTER_USE_BOTH);
            $category = $this->category();
            $brand = $category === null ? null : AdTree::brands($category)->find((string) $this->text('brand'));
            $this->merge([
                'condition' => isset(AdTree::conditions($category ?? new AdCategory)[(string) $this->text('condition')]) ? $this->text('condition') : null,
                'price_type' => $category !== null && in_array($this->text('price_type'), AdTree::priceTypes($category), true) ? $this->text('price_type') : null,
                'brand' => $brand?->getKey(), 'model' => $brand?->models->find((string) $this->text('model'))?->getKey(),
            ]);
        }

        // An upazila of another district is one that was not picked again; so is a union of another upazila.
        $upazila = Upazilas::valid($this->text('district'), $this->text('upazila')) ? Upazilas::current($this->text('district'), $this->text('upazila')) : null;
        $this->merge(['details' => $details, 'upazila' => $upazila, 'union_name' => UnionPick::read($this->text('district'), $upazila, $this->input('union_name'))]);
    }

    public function rules(): array
    {
        $category = $this->category();
        $brands = $category === null ? new \Illuminate\Database\Eloquent\Collection : AdTree::brands($category, $this->ad()->ad_brand_id, $this->ad()->ad_model_id);
        $details = [];

        foreach ($this->fields() as $field) {
            $details['details.'.$field->key] = ['nullable', 'string', function (string $name, mixed $value, callable $fail) use ($field) {
                if (is_string($value) && $value !== '' && ! AdCheck::fits($field, $value)) {
                    $fail(__('classifieds.need.field_wrong', ['field' => $field->label()]));
                }
            }];
        }

        return [
            'do' => ['nullable', 'string'],
            'title' => ['nullable', ...FieldRules::shortText((int) AdSettings::get('title')[1])],
            'category' => ['nullable', 'string', function (string $name, mixed $value, callable $fail) {
                // One that was closed meanwhile may stay in the draft; it is said before sending.
                if (filled($value) && $this->category() === null) {
                    $fail(__('classifieds.need.category_closed'));
                }
            }],
            'condition' => ['nullable', ...FieldRules::oneOf($category === null ? [] : array_map(strval(...), array_keys(AdTree::conditions($category))))],
            'price' => ['nullable', 'integer', 'min:1', 'max:'.(int) AdSettings::get('max_price')],
            'price_type' => ['nullable', ...FieldRules::oneOf($category === null ? Ad::PRICE_TYPES : AdTree::priceTypes($category))],
            'negotiable' => ['boolean'], 'exchange' => ['boolean'], 'whatsapp' => ['boolean'],
            'brand' => ['nullable', ...FieldRules::oneOf($brands->modelKeys())],
            'model' => ['nullable', ...FieldRules::oneOf($brands->flatMap(fn (AdBrand $b) => $b->models->modelKeys())->all())],
            'brand_name' => ['nullable', ...FieldRules::shortText(60)],
            'model_name' => ['nullable', ...FieldRules::shortText(80)],
            'details' => ['array'],
            'description' => ['nullable', ...FieldRules::longText((int) AdSettings::get('description')[1])],
            'business' => ['nullable', ...FieldRules::oneOf(AdCheck::businesses($this->user())->keys()->all())],
            'district' => ['nullable', ...FieldRules::oneOf(array_keys(Locations::districts()))],
            'upazila' => ['nullable', 'string'],
            'union_name' => ['nullable', 'string'],
            'area' => ['nullable', ...FieldRules::shortText(60)],
            'name' => ['nullable', ...FieldRules::personName()],
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'contact' => ['nullable', ...FieldRules::oneOf(Ad::CONTACTS)],
            'code' => ['nullable', 'digits:6'],
            // M80.17 (batch 48).
            'ai_words' => ['nullable', 'string', 'max:'.(int) AdWriterSettings::get('words_max')],
            'ai_payer' => ['nullable', 'string', 'max:40'],
            'ai_key' => ['nullable', 'uuid'],
            'ai_seen' => ['nullable', 'array', 'max:40'],
            'ai_seen.*' => ['string', 'max:60'],
        ] + $details;
    }

    /** The pressed button: one of ACTS, or photo_*:<id>. */
    public function act(): string
    {
        $act = $this->text('do') ?? 'save';

        return in_array($act, self::ACTS, true) || preg_match('/^(category|'.implode('|', self::PHOTO_ACTS).'):[0-9a-f\-]{36}$/', $act) === 1 ? $act : 'save';
    }

    /** @return array{0: string, 1: string}|null first, up, down or remove, and the picture */
    public function photoAct(): ?array
    {
        return str_starts_with($this->act(), 'photo_') ? explode(':', substr($this->act(), 6), 2) : null;
    }

    /** M80.17: fields filled by the AI that the person ticked as read. @return list<string> */
    public function seen(): array
    {
        return array_values((array) $this->validated('ai_seen'));
    }

    /** Keeps the pictures that came with the form, once. @return list<string> what was wrong with some, ready to show */
    public function takePhotos(): array
    {
        if ($this->photoProblems !== null) {
            return $this->photoProblems;
        }

        $files = array_values(array_filter((array) $this->file('photos'), fn ($f) => $f instanceof UploadedFile));

        try {
            return $this->photoProblems = $files === [] ? [] : AdPhotos::add($this->ad(), $files);
        } catch (AdException $e) {
            return $this->photoProblems = [$e->userMessage()];
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        foreach ($this->takePhotos() as $problem) {
            $validator->errors()->add('photos', $problem);
        }

        parent::failedValidation($validator);
    }

    protected function getRedirectUrl(): string
    {
        return route('ads.edit', $this->route('ad'));
    }

    /** @return array<string, mixed> as Ads::save() takes it */
    public function columns(): array
    {
        $v = $this->validated();
        $filled = fn (string $key) => ($v[$key] ?? '') === '' ? null : $v[$key];
        $mode = $filled('contact') ?? 'phone_chat';

        return [
            'title' => (string) $filled('title'), 'ad_category_id' => $this->category()?->getKey(), 'condition' => $filled('condition'),
            'price_paisa' => $filled('price') === null ? null : (int) $v['price'] * 100, 'price_type' => $filled('price_type') ?? '',
            'negotiable' => (bool) $v['negotiable'], 'exchange' => (bool) $v['exchange'],
            'ad_brand_id' => $filled('brand'), 'ad_model_id' => $filled('model'), 'brand_name' => $filled('brand_name'), 'model_name' => $filled('model_name'),
            'details' => array_filter((array) ($v['details'] ?? []), fn ($x) => $x !== null && $x !== ''),
            'description' => $filled('description'), 'business_id' => $filled('business'),
            'district' => $filled('district'), 'upazila' => $filled('upazila'), 'union_name' => $filled('union_name'), 'area' => $filled('area'),
            'contact_name' => $filled('name'), 'contact_mode' => $mode, 'whatsapp' => $mode === 'phone_chat' && (bool) $v['whatsapp'],
            // Left empty it is the account's own number again.
            'contact_mobile' => Mobile::normalize($filled('mobile') ?? $this->user()->mobile),
        ];
    }

    public function messages(): array
    {
        return ['price.integer' => __('classifieds.errors.price'), 'code.digits' => __('classifieds.errors.code')];
    }

    public function attributes(): array
    {
        return __('classifieds.fields') + $this->fields()->mapWithKeys(fn (AdField $f) => ['details.'.$f->key => $f->label()])->all();
    }

    // -------------------------------------------------------------- inside

    /** Only a string counts; an array sent by hand is nothing. */
    private function text(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function category(): ?AdCategory
    {
        $id = $this->text('category');

        if ($this->category?->getKey() === $id) {
            return $this->category;
        }

        $this->fields = null;
        $picked = AdTree::pick($id);

        // The one it has already may be closed by now; it stays until the poster picks another.
        return $this->category = $picked ?? ($id !== null && $id === (string) $this->ad()->ad_category_id ? $this->ad()->category : null);
    }

    /** @return Collection<int, AdField> */
    private function fields(): Collection
    {
        $category = $this->category();

        return $category === null ? collect() : $this->fields ??= AdTree::fields($category);
    }
}
