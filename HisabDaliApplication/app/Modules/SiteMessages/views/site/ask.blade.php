{{-- "Tell us what you need" on /services and where nobody works yet: for what nobody can be booked for (M81). Needs $kinds (MarketCategories::in('services')), $kind, $district, $upazila. Added by hand (batch 20). --}}
@php use App\Support\Site\SampleCatalog as C; use App\Modules\ServiceCatalog\Support\Slots; $me = auth()->user(); @endphp
<section id="ask" class="mt-8 rounded-2xl border border-teal-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="text-xl font-bold text-gray-900">{{ __('site_messages.ask.title') }}</h2>
    <p class="mt-1 text-sm text-gray-700">{{ __('site_messages.ask.intro') }}</p>
    @error('ask')<p class="mt-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('services.ask') }}" class="mt-4 grid gap-4 sm:grid-cols-2" novalidate>
        @csrf
        <x-form.select name="kind" :label="__('site_messages.ask.fields.kind')" :value="$kind ?? null" required :options="collect($kinds)->mapWithKeys(fn ($c) => [$c['slug'] => $c['icon'].' '.C::t($c)])->all()" />
        <x-form.textarea name="need" :label="__('site_messages.ask.fields.need')" required rows="3" maxlength="500" :help="__('site_messages.ask.need_help')" />
        <div>
            <label for="ask_district" class="label">{{ __('site_messages.ask.fields.district') }} <span class="text-red-600">*</span></label>
            @include('site.partials.location-select', ['id' => 'ask_district', 'name' => 'district', 'selected' => old('district', $district), 'required' => true, 'placeholder' => __('market.post.choose'), 'class' => 'input h-12'.($errors->has('district') ? ' input-error' : '')])
            @error('district')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="ask_area" class="label">{{ __('site_messages.ask.fields.area') }} <span class="text-red-600">*</span></label>
            @include('site.partials.upazila-select', ['id' => 'ask_area', 'name' => 'area', 'districtId' => 'ask_district', 'required' => true, 'selected' => old('area', $upazila), 'class' => 'input h-12'.($errors->has('area') ? ' input-error' : '')])
            @error('area')<p class="error">{{ $message }}</p>@enderror
        </div>
        <x-form.text type="date" name="date" :label="__('site_messages.ask.fields.date')" />
        <x-form.select name="slot" :label="__('site_messages.ask.fields.slot')" :options="collect(Slots::all())->mapWithKeys(fn ($s) => [$s => Slots::label($s)])->all()" />
        <x-form.text name="name" :label="__('site_messages.ask.fields.name')" required maxlength="100" :value="$me?->name" />
        <x-form.mobile name="mobile" :label="__('site_messages.ask.fields.mobile')" required :value="$me?->localMobile()" />
        <div class="sm:col-span-2">
            <button type="submit" class="inline-flex h-12 items-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700">{{ __('site_messages.ask.send') }}</button>
        </div>
    </form>
</section>
