{{-- M48.02 Subscriptions: who gives how much and until when it has come. Needs $rows, $show, $words, $counts, $missing (paisa). Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\MosqueDonations\Support\Subscriptions; use App\Support\Display; $w = fn (string $k, array $v = []) => __('mosque_donations.subs.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p></div>
        <div class="flex flex-wrap gap-2">@allowed('community.mosque.donation.record')<a href="{{ route('panel.mosque_donations.subscriptions.sheet') }}" class="btn-primary">{{ __('mosque_donations.actions.sheet') }}</a>@endallowed @allowed('community.mosque.donation.manage')<a href="{{ route('panel.mosque_donations.subscriptions.create') }}" class="btn-secondary">+ {{ __('mosque_donations.actions.sub') }}</a>@endallowed</div></div>
    @include('mosque_donations::partials.nav', ['at' => 'subscriptions'])
    @if ($counts['all'] + $counts['ended'] === 0)<p class="card text-gray-600">{{ $w('none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.mosque_donations.subscriptions.index') }}" class="mb-3 flex gap-2" role="search"><input type="hidden" name="show" value="{{ $show }}"><input type="search" name="q" value="{{ $words }}" class="input sm:max-w-md" placeholder="{{ $w('search') }}" aria-label="{{ $w('search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button></form>
        <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">@foreach ($counts as $tab => $n)<a href="{{ route('panel.mosque_donations.subscriptions.index', array_filter(['show' => $tab, 'q' => $words])) }}" @class(['underline', 'font-semibold no-underline' => $show === $tab])>{{ $w('tabs.'.$tab) }} ({{ Display::number($n) }})</a>@endforeach</p>
        @if ($missing > 0)<p class="mb-3 text-sm text-gray-700">{{ $w('missing_sum', ['sum' => Money::show($missing)]) }}</p>@endif
        @if ($rows->isEmpty())<p class="card text-gray-600">{{ $words !== '' ? __('ui.no_match') : $w('none_here') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $row)
                <li><a href="{{ route('panel.mosque_donations.subscriptions.show', $row['party']) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block text-base font-medium text-emerald-800">{{ $row['party']->name }}</span><span class="block text-gray-600">{{ Subscriptions::rate($row['now'] ?? $row['plans']->last()) }}@if ($row['party']->village) · {{ $row['party']->village }}@endif</span></span>
                    <span class="shrink-0 text-right text-gray-700"><span class="block">{{ Subscriptions::until($row) }}</span>@if ($row['state']['owed'] > 0)<span class="block text-amber-800">{{ $w('not_come', ['sum' => Money::show($row['state']['owed'])]) }}</span>@elseif ($row['state']['ahead'] > 0)<span class="block text-emerald-800">{{ $w('ahead', ['sum' => Money::show($row['state']['ahead'])]) }}</span>@endif</span></a></li>
            @endforeach</ul>
            <div class="mt-3">{{ $rows->links() }}</div>
        @endif
        <p class="mt-3 text-sm"><a href="{{ route('panel.mosque_donations.subscriptions.paper', array_filter(['q' => $words])) }}" target="_blank" rel="noopener" class="underline">{{ $w('paper') }}</a></p>
    @endif
</x-layouts.panel>
