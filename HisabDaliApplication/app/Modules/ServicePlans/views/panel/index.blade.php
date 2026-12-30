{{-- M81.16 Yearly contracts of a provider (/panel/service_contracts). Needs $rows, $tab, $counts, $owed. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $p = fn (string $key, array $fill = []) => __('service_contracts.panel.'.$key, $fill); @endphp
<x-layouts.panel :title="__('service_contracts.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('service_contracts.title') }}</h1>
    <p class="mt-1 mb-3 text-sm text-gray-600">{{ $p('intro') }}@if ($owed > 0) <b class="text-amber-800">{{ $p('owed', ['sum' => Money::show($owed)]) }}</b>@endif</p>
    @include('service_plans::partials.nav', ['at' => 'contracts'])
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('service_contracts.title') }}">
        @foreach ($counts as $key => $count)<a href="{{ route('panel.service_contracts.index', ['show' => $key]) }}" @if ($key === $tab) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $key === $tab, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $key !== $tab])>{{ $p('tabs.'.$key) }} ({{ Display::number($count) }})</a>@endforeach
    </nav>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $p('none') }}</p>
    @else
        <ul class="space-y-3">@foreach ($rows as $c)@include('service_plans::partials.row', ['url' => route('panel.service_contracts.show', $c->number)])@endforeach</ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
