{{-- M55.03 Whose money? Needs $people, $may. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; @endphp
<x-layouts.panel :title="__('rent_bills.take.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_bills.take.who') }}</h1>
    @include('rent_bills::partials.nav', ['at' => 'receipts'])
    @if ($people->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('rent_bills.take.none') }} @if ($may['tenant_manage'])<a href="{{ route('panel.rent_tenants.create') }}" class="underline">{{ __('rent_bills.index.to_tenants') }}</a>@endif</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($people as $p)
            <li><a href="{{ route('panel.rent_bills.take', ['tenancy' => $p->tenancy->getKey()]) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><strong class="text-base text-emerald-800">{{ $p->tenancy->unit->fullLabel() }}</strong> {{ $p->tenancy->party?->name }}</span>@if ($p->due !== 0)<span @class(['shrink-0 tabular-nums', 'text-amber-800' => $p->due > 0, 'text-emerald-800' => $p->due < 0])>{{ __('rent_bills.take.'.($p->due > 0 ? 'owes' : 'ahead'), ['sum' => SheetList::sum(abs($p->due))]) }}</span>@endif</a></li>
        @endforeach</ul>@endif
</x-layouts.panel>
