{{--
    M15.03 The store page form (/panel/seller/store). Added by hand (batch
    10). The page can be prepared before the seller is verified, but only a
    verified seller can switch it on.
--}}
@php
    use App\Modules\Sellers\Models\SellerStore;
    use App\Modules\Sellers\Support\SellerSettings;
    use App\Support\Access\Access;
    use App\Support\Display;

    $canSave = Access::allows('commerce.seller.store.update');
    $url = $store->exists ? route('shop.store', $store->slug) : null;
    $maxMb = Display::number((string) round(SellerSettings::get('image_max_kb') / 1024));
@endphp

<x-layouts.panel :title="__('seller_store.title')">
    <a href="{{ route('panel.seller.show') }}" class="btn-link !px-0">← {{ __('sellers.center.title') }}</a>
    <h1 class="mt-2 text-xl sm:text-2xl font-semibold">{{ __('seller_store.title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('seller_store.intro') }}</p>

    @if ($public)
        <p class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ __('seller_store.state_on') }} <a href="{{ $url }}" target="_blank" rel="noopener" class="font-medium underline break-all">{{ $url }}</a></p>
    @elseif ($why !== null)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('sellers.not_publish.'.$why) }}</p>
    @endif

    <form method="POST" action="{{ route('panel.seller_store.update') }}" enctype="multipart/form-data" class="space-y-4" novalidate>
        @csrf
        @method('PUT')

        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.text name="name" :label="__('seller_store.fields.name')" :value="$store->name" maxlength="80" required />
            <x-form.text name="slug" :label="__('seller_store.fields.slug')" :value="$store->slug" maxlength="60" autocapitalize="none" spellcheck="false" required
                         :help="__('seller_store.help.slug', ['base' => url('shop/stores')])" />
            <x-form.textarea name="about" :label="__('seller_store.fields.about')" :value="$store->about" :maxlength="(int) SellerSettings::get('about_max')" :help="__('seller_store.help.about')" />
            @foreach (['logo', 'cover'] as $image)
                <div>
                    <label for="{{ $image }}" class="label">{{ __('seller_store.fields.'.$image) }}</label>
                    @if ($store->{$image.'_path'})
                        <img src="{{ route('panel.seller_store.image', $image) }}" alt="" class="mb-2 h-20 rounded-lg border border-gray-200 object-cover">
                        <label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" name="remove[]" value="{{ $image }}" class="h-4 w-4 rounded border-gray-300"> {{ __('seller_store.remove') }}</label>
                    @endif
                    <input id="{{ $image }}" type="file" name="{{ $image }}" accept="image/jpeg,image/png,image/webp"
                           @class(['input file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-1.5 file:text-emerald-700', 'input-error' => $errors->has($image)])>
                    <p class="help">{{ __('seller_store.help.'.$image, ['max' => $maxMb]) }}</p>
                    @error($image)<p class="error">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">{{ __('seller_store.where') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="district" class="label">{{ __('seller_store.fields.district') }} <span class="text-red-600">*</span></label>
                    @include('site.partials.location-select', ['id' => 'district', 'name' => 'district', 'selected' => old('district', $store->district), 'placeholder' => __('ui.select_one'), 'class' => 'input', 'required' => true])
                    @error('district')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="upazila" class="label">{{ __('seller_store.fields.upazila') }} <span class="text-red-600">*</span></label>
                    @include('site.partials.upazila-select', ['id' => 'upazila', 'name' => 'upazila', 'districtId' => 'district', 'selected' => old('upazila', $store->upazila), 'class' => 'input'])
                    @error('upazila')<p class="error">{{ $message }}</p>@enderror
                </div>
                @include('site.partials.union-select', ['id' => 'union_name', 'name' => 'union_name', 'label' => __('seller_store.fields.union_name'), 'districtId' => 'district', 'upazilaId' => 'upazila',
                    'district' => old('district', $store->district), 'upazila' => old('upazila', $store->upazila), 'selected' => old('union_name', $store->union_name), 'help' => __('seller_store.help.union_name')])
                <x-form.text name="address_line" :label="__('seller_store.fields.address_line')" :value="$store->address_line" maxlength="200" :help="__('seller_store.help.address_line')" />
                <x-form.mobile name="phone" :label="__('seller_store.fields.phone')" :value="$store->phone" />
            </div>
            <div class="grid sm:grid-cols-2">
                <x-form.checkbox name="show_phone" :label="__('seller_store.fields.show_phone')" :checked="$store->show_phone" :help="__('seller_store.help.show_phone')" />
                <x-form.checkbox name="has_pickup" :label="__('seller_store.fields.has_pickup')" :checked="$store->has_pickup" :help="__('seller_store.help.has_pickup')" />
            </div>
        </section>

        <section class="card">
            <h2 class="mb-3 font-semibold">{{ __('seller_store.when') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.checkboxes name="open_days" :label="__('seller_store.fields.open_days')" :value="$store->open_days" :options="__('seller_store.days')" />
                <x-form.text type="time" name="opens_at" :label="__('seller_store.fields.opens_at')" :value="$store->opens_at" />
                <x-form.text type="time" name="closes_at" :label="__('seller_store.fields.closes_at')" :value="$store->closes_at" :help="__('seller_store.help.closes_at')" />
            </div>
        </section>

        <section class="card">
            <x-form.checkbox name="is_published" :label="__('seller_store.fields.is_published')" :checked="$store->is_published" :help="__('seller_store.help.is_published')" />
        </section>

        @if ($canSave)
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        @endif
    </form>
</x-layouts.panel>
