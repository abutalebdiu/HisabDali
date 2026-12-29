{{-- M78.02 Bills of visits: done and not billed, billed, owed. Needs $tab, $visits, $money, $owed, $waits. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('vet_visits.bills.title')">
    @include('vet_visits::partials.nav', ['at' => 'bills'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('vet_visits.bills.title') }}</h1>
    <div class="mb-4 flex flex-wrap gap-2 text-sm">@foreach (['waiting', 'billed', 'owed'] as $one)<a href="{{ route('panel.vet_visits.bills', $one === 'waiting' ? [] : ['tab' => $one]) }}" @if ($tab === $one) aria-current="page" @endif @class(['rounded-lg border px-4 py-2', 'border-gray-800 bg-gray-800 text-white' => $tab === $one, 'border-gray-200 bg-white' => $tab !== $one])>{{ __('vet_visits.bills.tabs.'.$one) }}@if ($one === 'waiting' && $waits > 0) ({{ Display::number($waits) }})@endif</a>@endforeach</div>
    @if ($owed)<p class="mb-3 font-semibold">{{ __('vet_visits.bills.sum', ['sum' => Money::show($owed)]) }}</p>@endif
    @if ($visits->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('vet_visits.bills.none.'.$tab) }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($visits as $visit)@include('vet_visits::partials.row', ['showDay' => true])@endforeach</ul><div class="mt-4">{{ $visits->links() }}</div>@endif
</x-layouts.panel>
