{{-- M29.02 The settings of the price pages (/admin/price_board). Needs $settings. Added by hand (batch 25). --}}
@php use App\Modules\PriceBoard\Support\BoardSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.market_price.update'); $words = __('price_board.admin.fields'); @endphp
<x-layouts.admin :title="__('price_board.admin.title')">
    @include('market_prices::partials.nav', ['active' => 'board'])
    <h1 class="text-xl font-semibold">{{ __('price_board.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('price_board.admin.intro') }}@unless ($may) {{ __('price_board.admin.only') }}@endunless</p>
    <form method="POST" action="{{ route('admin.price_board.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        @foreach (BoardSettings::DEFAULTS as $key => $start)
            @if (in_array($key, BoardSettings::SWITCHES, true))<x-form.checkbox :name="$key" :label="$words[$key]" :checked="(bool) $settings[$key]" :disabled="! $may" />
            @else<x-form.number :name="$key" :label="$words[$key]" :value="$settings[$key]" :decimals="0" :help="__('price_board.admin.start', ['value' => Display::number($start)])" :disabled="! $may" required />@endif
        @endforeach
        @if ($may)<div class="sm:col-span-2"><button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button></div>@endif
    </form>
</x-layouts.admin>
