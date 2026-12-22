{{-- M15.14 The rules of vehicles and big machines (/admin/big_listings/settings). Needs $settings, $defaults, $fee. Added by hand (batch 17). --}}
@php use App\Modules\BigListings\Support\BigSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.big_listing.update'); @endphp
<x-layouts.admin :title="__('big_listings.settings.title')">
    @include('big_listings::partials.admin_nav', ['active' => 'settings'])
    <h1 class="text-xl font-semibold">{{ __('big_listings.settings.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('big_listings.settings.intro') }}
        {{ $fee === null ? __('big_listings.admin.fee_off') : __('big_listings.admin.fee_now', ['amount' => Money::show($fee['paisa']), 'days' => Display::number($fee['days'])]) }}
        @allowed('admin.settings.view')<a href="{{ route('admin.settings.shop') }}" class="text-indigo-700 hover:underline">{{ __('big_listings.admin.fee_change') }}</a>@endallowed</p>
    <form method="POST" action="{{ route('admin.big_listings.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (__('big_listings.settings.fields') as $key => $label)
            @if (in_array($key, BigSettings::SWITCHES, true))
                <x-form.checkbox :name="$key" :label="$label" :checked="(bool) $settings[$key]" :disabled="! $may" />
            @else
                <x-form.number :name="$key" :label="$label" :value="$settings[$key]" :decimals="0" :help="__('big_listings.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
            @endif
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('big_listings.settings.only') }}</p>@endif</div>
    </form>
</x-layouts.admin>
