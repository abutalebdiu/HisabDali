{{-- M80.18 /admin/safe_deals: what waits, and all deals. Needs $deals, $counts, $tab, $search, $open, $missing. Added by hand (batch 48). --}}
@php use App\Modules\AdChats\Support\AdOffers; use App\Support\Display; $w = fn (string $k, array $v = []) => __('safe_deals_admin.'.$k, $v); $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); @endphp
<x-layouts.admin :title="$w('title')">
    @include('safe_deals::admin.nav', ['here' => 'index'])
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }} @include('safe_deals::partials.on', ['on' => $open])</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }} @if (in_array('opinion', $missing, true)){{ $w('missing.opinion') }}@endif</p>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ $w('title') }}">
        @foreach ($counts as $key => $n)<a href="{{ route('admin.safe_deals.index', ['show' => $key]) }}" @if ($tab === $key) aria-current="page" @endif @class(['rounded-full px-3 py-1 ring-1 ring-inset', 'bg-indigo-600 text-white ring-indigo-600' => $tab === $key, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $tab !== $key])>{{ $w('tabs.'.$key) }} ({{ Display::number($n) }})</a>@endforeach
    </nav>
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <form method="GET" action="{{ route('admin.safe_deals.index') }}" class="flex flex-wrap gap-2" role="search">
            <input type="search" name="q" value="{{ $search }}" placeholder="{{ $w('search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            @if ($search !== '')<a href="{{ route('admin.safe_deals.index') }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </form>
        <a href="{{ route('admin.safe_deals.file') }}" class="btn-secondary">{{ $w('csv') }}</a>
    </div>
    @if ($deals->isEmpty())<p class="card text-gray-600">{{ $search === '' ? $w('empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ $w('columns.number') }}</th><th>{{ $w('columns.ad') }}</th><th>{{ $w('columns.people') }}</th><th class="text-right">{{ $w('columns.price') }}</th><th>{{ $w('columns.state') }}</th></tr></thead>
            <tbody>@foreach ($deals as $deal)<tr>
                <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.safe_deals.show', $deal->number) }}" class="text-indigo-700 hover:underline">{{ $deal->number }}</a><span class="block text-xs text-gray-500">{{ $time($deal->created_at) }}</span></td>
                <td>{{ $deal->ad_title }}</td><td>{{ $deal->nameOf('seller') }} → {{ $deal->nameOf('buyer') }}</td><td class="whitespace-nowrap text-right">{{ AdOffers::taka($deal->price_paisa) }}</td>
                <td>{{ $deal->stateLabel() }}@if ($deal->payout && $deal->payout->state !== 'sent')<span class="block text-xs text-amber-900">{{ $w('payout.'.$deal->payout->state) }}</span>@endif</td></tr>@endforeach</tbody></table></div>
        <div class="mt-4">{{ $deals->links() }}</div>
    @endif
</x-layouts.admin>
