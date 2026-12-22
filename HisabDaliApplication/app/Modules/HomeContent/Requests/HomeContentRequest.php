<?php

namespace App\Modules\HomeContent\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\HomeContent\Support\HomeContent;
use App\Modules\Storefront\Support\Banners;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use App\Support\Site\ShopCategories;
use Illuminate\Validation\Validator;

/** M24.06 The front pages as the admin wants them. Links lead to this website or to an https address only. Added by hand (batch 15). */
class HomeContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['site.at.*', 'shop.at.*'];
    }

    protected function textFields(): array
    {
        return ['notice.bn', 'notice.en', 'notice.link', 'site.title_bn', 'site.title_en', 'site.text_bn', 'site.text_en', 'shop.title_bn', 'shop.title_en', 'shop.text_bn', 'shop.text_en', 'picks.products', 'picks.sellers'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $notice = (array) $this->input('notice', []);
        $this->merge(['notice' => ['on' => filter_var($notice['on'] ?? false, FILTER_VALIDATE_BOOL), 'from' => BanglaInput::digits($notice['from'] ?? null) ?: null, 'to' => BanglaInput::digits($notice['to'] ?? null) ?: null] + $notice]);
    }

    public function rules(): array
    {
        $rules = [
            'notice.on' => ['required', 'boolean'],
            'notice.bn' => ['nullable', ...FieldRules::shortText(200), 'required_if_accepted:notice.on'],
            'notice.en' => ['nullable', ...FieldRules::shortText(200), 'required_if_accepted:notice.on'],
            'notice.link' => ['nullable', ...FieldRules::shortText(300)],
            'notice.from' => ['nullable', ...FieldRules::planDate()],
            'notice.to' => ['nullable', ...FieldRules::planDate(), ...($this->filled('notice.from') ? ['after_or_equal:notice.from'] : [])],
            'notice.place' => ['required', ...FieldRules::oneOf(['both', ...HomeContent::PAGES])],
            'picks.categories' => ['nullable', 'array'],
            'picks.categories.*' => FieldRules::oneOf(array_column(ShopCategories::all(), 'slug')),
            'picks.products' => ['nullable', 'string', 'max:5000'],
            'picks.sellers' => ['nullable', 'string', 'max:5000'],
        ];

        foreach (HomeContent::PAGES as $page) {
            $rules += [
                $page.'.title_bn' => ['nullable', ...FieldRules::shortText(120)], $page.'.title_en' => ['nullable', ...FieldRules::shortText(120)],
                $page.'.text_bn' => ['nullable', ...FieldRules::shortText(300)], $page.'.text_en' => ['nullable', ...FieldRules::shortText(300)],
                $page.'.on' => ['nullable', 'array'],
            ];

            foreach (HomeContent::SECTIONS[$page] as $section) {
                $rules[$page.'.at.'.$section] = ['required', ...FieldRules::count(0, 999)];
            }
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();

            if ($this->filled('notice.link') && HomeContent::link($this->input('notice.link')) === null) {
                $errors->add('notice.link', __('home_content.errors.link'));
            }

            foreach (['products' => (int) config('hisabdali.home_content.products', 8), 'sellers' => (int) config('hisabdali.home_content.sellers', 6)] as $key => $max) {
                $lines = $this->lines($key);

                if (count($lines) > $max) {
                    $errors->add('picks.'.$key, __('home_content.errors.too_many', ['max' => \App\Support\Display::number($max)]));
                }

                foreach ($lines as $line) {
                    $slug = $this->slug($key, $line);

                    if ($slug === null || ($key === 'products' ? ! Banners::productExists($slug) : HomeContent::seller($slug) === null)) {
                        $errors->add('picks.'.$key, __('home_content.errors.'.$key, ['line' => mb_substr($line, 0, 60)]));
                        break;
                    }
                }
            }
        }];
    }

    /** In the shape HomeContent keeps. @return array<string, mixed> */
    public function content(): array
    {
        $data = $this->validated();
        $out = [
            'notice' => ['on' => (bool) $data['notice']['on'], 'link' => HomeContent::link($data['notice']['link'] ?? null)] + array_intersect_key($data['notice'], array_flip(['bn', 'en', 'from', 'to', 'place'])),
            'picks' => [
                'categories' => array_values((array) ($data['picks']['categories'] ?? [])),
                'products' => array_map(fn ($l) => $this->slug('products', $l), $this->lines('products')),
                'sellers' => array_map(fn ($l) => $this->slug('sellers', $l), $this->lines('sellers')),
            ],
        ];

        foreach (HomeContent::PAGES as $page) {
            $at = $data[$page]['at'];
            // Equal numbers keep the order the page was made in.
            $order = HomeContent::SECTIONS[$page];
            usort($order, fn ($a, $b) => (int) $at[$a] <=> (int) $at[$b]);
            $out[$page] = array_intersect_key($data[$page], array_flip(['title_bn', 'title_en', 'text_bn', 'text_en'])) + [
                'order' => $order,
                'off' => array_values(array_filter(HomeContent::SECTIONS[$page], fn ($s) => ! filter_var($this->input($page.'.on.'.$s), FILTER_VALIDATE_BOOL))),
            ];
        }

        return $out;
    }

    /** One address on each line. @return list<string> */
    private function lines(string $key): array
    {
        $typed = $this->input('picks.'.$key);

        return array_values(array_filter(array_map(trim(...), preg_split('/[\r\n]+/', is_string($typed) ? $typed : '') ?: []), filled(...)));
    }

    private function slug(string $key, string $line): ?string
    {
        return $key === 'products' ? Banners::slugFrom($line) : HomeContent::storeSlug($line);
    }

    public function attributes(): array
    {
        $names = [];

        foreach (['bn', 'en', 'link', 'from', 'to', 'place'] as $key) {
            $names['notice.'.$key] = __('home_content.fields.notice_'.$key);
        }

        foreach (HomeContent::PAGES as $page) {
            foreach (['title_bn', 'title_en', 'text_bn', 'text_en'] as $key) {
                $names[$page.'.'.$key] = __('home_content.fields.'.$key);
            }

            foreach (HomeContent::SECTIONS[$page] as $section) {
                $names[$page.'.at.'.$section] = __('home_content.sections.'.$page.'.'.$section);
            }
        }

        return $names + ['picks.categories' => __('home_content.fields.categories'), 'picks.products' => __('home_content.fields.products'), 'picks.sellers' => __('home_content.fields.sellers')];
    }

    public function messages(): array
    {
        return ['notice.bn.required_if_accepted' => __('home_content.errors.notice'), 'notice.en.required_if_accepted' => __('home_content.errors.notice')];
    }
}
