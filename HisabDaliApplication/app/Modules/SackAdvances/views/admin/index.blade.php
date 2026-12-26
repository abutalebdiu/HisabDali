{{-- M61.04 /admin/sack_advances: the switch of the platform, and the storages with the lenders whose licence was looked at. Needs what SackAdvancePermitController::index gives. Added by hand (batch 37). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $w = fn (string $k, array $v = []) => __('sack_advance_permits.'.$k, $v); @endphp
<x-layouts.admin :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-2 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <p class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('help.sources') }}</p>
    <section class="card mb-6 max-w-3xl text-sm"><h2 class="mb-2 text-base font-semibold">{{ $w('platform.title') }} @include('sack_advances::admin.mark', ['state' => $platform?->state($today) ?? 'none'])</h2>
        @if ($platform)@include('sack_advances::admin.paper', ['permit' => $platform])@else<p class="text-gray-700">{{ $w('platform.none') }}</p>@endif
        @if ($may)
            <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['given_by', 'number', 'issued_on', 'checked_by', 'words', 'permit'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w($platform ? 'platform.form_new' : 'platform.form') }}</summary>
                <form method="POST" action="{{ route('admin.sack_advances.platform') }}" class="mt-3 space-y-3" novalidate>@csrf @include('sack_advances::admin.fields', ['platform_form' => true])
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('platform.button') }}</button></form></details>
            @if ($platform)@include('sack_advances::admin.shut', ['permit' => $platform])@endif
        @endif
        @if ($past->isNotEmpty())<details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer">{{ $w('business.history') }}</summary><ul class="mt-2 divide-y divide-gray-100">@foreach ($past as $permit)<li class="py-2">@include('sack_advances::admin.paper')</li>@endforeach</ul></details>@endif
    </section>

    <h2 class="mb-2 text-lg font-semibold">{{ $w('list.title') }}</h2>
    <form method="GET" action="{{ route('admin.sack_advances.index') }}" class="mb-3 flex flex-wrap gap-2" role="search">@if ($filter !== 'all')<input type="hidden" name="show" value="{{ $filter }}">@endif<input type="search" name="q" value="{{ $words }}" class="input sm:w-64" placeholder="{{ $w('list.search') }}" aria-label="{{ $w('list.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
    <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach ($filters as $key)<a href="{{ route('admin.sack_advances.index', array_filter(['show' => $key === 'all' ? null : $key, 'q' => $words])) }}" @class(['underline', 'font-semibold no-underline' => $key === $filter])>{{ $w('list.filter.'.$key) }}</a>@endforeach</p>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ $w('list.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $row)
            @php $of = $papers[(string) $row->getKey()] ?? collect(); @endphp
            <li><a href="{{ route('admin.sack_advances.show', $row) }}" class="block px-4 py-3 hover:bg-gray-50"><span class="font-medium">{{ $row->name }}</span>
                @forelse ($of as $paper)
                    @php $state = $paper->state($today); $left = $state === 'open' && $paper->valid_until ? (int) CarbonImmutable::parse($today)->diffInDays($paper->valid_until->toDateString()) : null; @endphp
                    <span class="mt-1 flex items-start justify-between gap-3 text-gray-700"><span class="min-w-0">{{ $paper->lender?->name }} ({{ $paper->kindLabel() }}), {{ $paper->number }}</span><span class="shrink-0 text-right">@include('sack_advances::admin.mark')@if ($left !== null && $left <= 30)<span class="block text-xs text-amber-800">{{ $w('list.soon', ['n' => Display::number($left)]) }}</span>@endif</span></span>
                @empty <span class="block text-gray-600">{{ $w('list.no_paper') }}</span>@endforelse</a></li>@endforeach</ul>
        <div class="mt-3">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
