{{-- M70.04 Other costs of production that were written here. Needs $costs, $sum, $period, $codes, $mayRecord, $me. Written by hand (batch 42). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('factory_costs.nav.costs')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('factory_costs.nav.costs') }}</h1>
    @include('factory_costs::partials.nav', ['at' => 'costs'])
    @if ($mayRecord)@include('factory_costs::partials.buttons')@endif
    @include('factory_costs::partials.period', ['url' => route('panel.factory_costs.costs')])
    @if ($costs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('factory_costs.none_costs') }}</p>@else
        <p class="mb-2 flex max-w-3xl justify-between text-lg font-semibold"><span>{{ __('factory_costs.total') }}</span><span class="tabular-nums">{{ Money::show($sum) }}</span></p>
        @include('factory_costs::partials.entries')<div class="mt-4 max-w-3xl">{{ $costs->links() }}</div>
    @endif
    <p class="mt-4 max-w-3xl text-sm text-gray-600">{{ __('factory_costs.wages') }}</p>
</x-layouts.panel>
