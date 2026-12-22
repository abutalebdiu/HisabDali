{{-- M24.06 The front pages of the website and the shop (/admin/home_content). Needs $content, $isDraft, $changed, $categories, $faqs. Added by hand (batch 15). --}}
@php
    use App\Modules\HomeContent\Support\HomeContent; use App\Support\Access\Access; use App\Support\Display; use App\Support\Site\SampleCatalog as C;
    $may = Access::allows('admin.shop_front.update'); $notice = $content['notice'];
    $button = '!bg-indigo-600 hover:!bg-indigo-700';
    $picked = old('picks.categories', $errors->any() ? [] : $content['picks']['categories']);
@endphp
<x-layouts.admin :title="__('home_content.title')">
    <h1 class="text-xl font-semibold">{{ __('home_content.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('home_content.intro') }}</p>
    @if ($isDraft)<p class="mb-4 rounded-xl bg-indigo-50 px-4 py-3 text-sm text-indigo-900" role="status">{{ __('home_content.is_draft') }}</p>@endif
    <p class="mb-4 flex flex-wrap gap-4 text-sm">
        <a href="{{ route('admin.shop_banners.index') }}" class="text-indigo-700 hover:underline">{{ __('shop_banners.title') }}</a>
        <a href="{{ route('admin.home_faqs.index') }}" class="text-indigo-700 hover:underline">{{ __('home_faqs.title') }} ({{ Display::number($faqs) }})</a>
    </p>

    <form method="POST" action="{{ route('admin.home_content.update') }}" novalidate>
        @csrf
        @method('PUT')
        <fieldset @disabled(! $may) class="space-y-4">
            <section class="card grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><h2 class="font-semibold">{{ __('home_content.notice') }}</h2><p class="help">{{ __('home_content.notice_help') }}</p></div>
                <div class="sm:col-span-2"><x-form.checkbox name="notice[on]" :label="__('home_content.fields.notice_on')" :checked="$notice['on']" /></div>
                <x-form.text name="notice[bn]" :label="__('home_content.fields.notice_bn')" :value="$notice['bn']" maxlength="200" />
                <x-form.text name="notice[en]" :label="__('home_content.fields.notice_en')" :value="$notice['en']" maxlength="200" />
                <x-form.text name="notice[link]" :label="__('home_content.fields.notice_link')" :value="$notice['link']" :help="__('home_content.link_help')" maxlength="300" />
                <x-form.select name="notice[place]" :label="__('home_content.fields.notice_place')" :value="$notice['place']" :options="__('home_content.places')" required />
                <x-form.date name="notice[from]" :label="__('home_content.fields.notice_from')" :value="$notice['from']" />
                <x-form.date name="notice[to]" :label="__('home_content.fields.notice_to')" :value="$notice['to']" />
            </section>

            @foreach (HomeContent::PAGES as $page)
                <section class="card grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2"><h2 class="font-semibold">{{ __('home_content.pages.'.$page) }}</h2><p class="help">{{ __('home_content.words_help.'.$page) }}</p></div>
                    @foreach (['title_bn' => 120, 'title_en' => 120, 'text_bn' => 300, 'text_en' => 300] as $key => $max)
                        <x-form.text :name="$page.'['.$key.']'" :label="__('home_content.fields.'.$key)" :value="$content[$page][$key]" :maxlength="$max" />
                    @endforeach
                    <div class="sm:col-span-2">
                        <h3 class="text-sm font-medium">{{ __('home_content.sections_title') }}</h3>
                        <p class="help">{{ __('home_content.sections_help') }}</p>
                        <ul class="mt-2 divide-y divide-gray-100">
                            @foreach ($content[$page]['order'] as $section)
                                <li class="flex flex-wrap items-center gap-3 py-2">
                                    <span class="w-20"><input type="text" inputmode="numeric" name="{{ $page }}[at][{{ $section }}]" value="{{ old($page.'.at.'.$section, Display::digits((string) ($loop->iteration * 10))) }}" class="input" aria-label="{{ __('home_content.at', ['section' => __('home_content.sections.'.$page.'.'.$section)]) }}"></span>
                                    <label class="flex flex-1 items-center gap-2 text-sm"><input type="checkbox" name="{{ $page }}[on][{{ $section }}]" value="1" @checked($errors->any() ? old($page.'.on.'.$section) : ! in_array($section, $content[$page]['off'], true))> {{ __('home_content.sections.'.$page.'.'.$section) }}</label>
                                    @error($page.'.at.'.$section)<p class="error w-full">{{ $message }}</p>@enderror
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endforeach

            <section class="card space-y-4">
                <div><h2 class="font-semibold">{{ __('home_content.picks') }}</h2><p class="help">{{ __('home_content.picks_help') }}</p></div>
                <div>
                    <p class="label">{{ __('home_content.fields.categories') }}</p>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($categories as $category)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="picks[categories][]" value="{{ $category['slug'] }}" @checked(in_array($category['slug'], (array) $picked, true))> {{ $category['icon'] }} {{ C::t($category) }}</label>
                        @endforeach
                    </div>
                    @error('picks.categories.*')<p class="error">{{ $message }}</p>@enderror
                </div>
                <x-form.textarea name="picks[products]" :label="__('home_content.fields.products')" :value="implode(PHP_EOL, $content['picks']['products'])" :help="__('home_content.products_help', ['max' => Display::number((int) config('hisabdali.home_content.products'))])" />
                <x-form.textarea name="picks[sellers]" :label="__('home_content.fields.sellers')" :value="implode(PHP_EOL, $content['picks']['sellers'])" :help="__('home_content.sellers_help', ['max' => Display::number((int) config('hisabdali.home_content.sellers'))])" />
            </section>

            @if ($may)
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="btn-primary {{ $button }}">{{ __('home_content.publish') }}</button>
                    <button type="submit" name="look" value="site" class="btn-secondary">{{ __('home_content.look.site') }}</button>
                    <button type="submit" name="look" value="shop" class="btn-secondary">{{ __('home_content.look.shop') }}</button>
                </div>
            @endif
        </fieldset>
    </form>

    @if ($may && $changed)
        <form method="POST" action="{{ route('admin.home_content.reset') }}" class="mt-6" onsubmit="return confirm(this.dataset.ask)" data-ask="{{ __('home_content.reset_ask') }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn-danger">{{ __('home_content.reset') }}</button>
        </form>
    @endif
</x-layouts.admin>
