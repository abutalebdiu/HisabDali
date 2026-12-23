{{-- M21.03 The rules of products in front (/admin/featured/settings). Needs $settings, $categories, $paid. Added by hand (batch 18). --}}
@php
    use App\Modules\Featured\Models\FeaturedListing; use App\Modules\Featured\Support\FeaturedSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('admin.featured.update');
    $never = \App\Support\TickBox::picked('never', $settings['never']);
@endphp
<x-layouts.admin :title="__('featured.settings.title')">
    @include('featured::admin.nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('featured.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('featured.settings.intro') }}@if ($paid > 0) <strong>{{ __('featured.settings.paid', ['count' => Display::number($paid)]) }}</strong>@endif</p>
    <form method="POST" action="{{ route('admin.featured.settings.save') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach (FeaturedSettings::SWITCHES as $key)
                <x-form.checkbox :name="$key" :label="__('featured.settings.fields.'.$key)" :help="__('featured.settings.help.'.$key)" :checked="(bool) $settings[$key]" :disabled="! $may" />
            @endforeach
            @foreach (FeaturedListing::PLACES as $place)
                <x-form.number :name="'price_'.$place" :label="__('featured.settings.fields.price_'.$place)" :value="$settings['price_'.$place] === null ? null : Money::toTaka((int) $settings['price_'.$place])" :help="__('featured.settings.help.price')" :disabled="! $may" />
                <x-form.number :name="'slots_'.$place" :label="__('featured.settings.fields.slots_'.$place)" :value="$settings['slots_'.$place]" :decimals="0" :disabled="! $may" required />
            @endforeach
            @foreach (['days_min', 'days_max', 'days_ahead', 'max_open'] as $key)
                <x-form.number :name="$key" :label="__('featured.settings.fields.'.$key)" :value="$settings[$key]" :decimals="0" :disabled="! $may" required />
            @endforeach
        </div>
        <fieldset>
            <legend class="label">{{ __('featured.settings.fields.never') }}</legend>
            <p class="help mb-2">{{ __('featured.settings.help.never') }}</p>
            {{ \App\Support\TickBox::mark('never') }}
            <div class="grid max-h-72 gap-1 overflow-y-auto rounded-lg border border-gray-200 p-3 text-sm sm:grid-cols-2">
                @foreach ($categories as $id => $name)
                    <label class="flex items-start gap-2"><input type="checkbox" name="never[]" value="{{ $id }}" class="mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600" @checked(in_array((string) $id, $never, true)) @disabled(! $may)> <span>{{ $name }}</span></label>
                @endforeach
            </div>
            @error('never.*')<p class="error">{{ $message }}</p>@enderror
        </fieldset>
        @if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('featured.settings.only') }}</p>@endif
    </form>
</x-layouts.admin>
