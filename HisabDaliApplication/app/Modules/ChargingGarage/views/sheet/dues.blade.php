{{-- M40.04 Who of the garage's customers owes, oldest first; money is taken on the page of collections. Needs $rows, $totals, $ahead (DuesBook rows), $formats. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\Receivables\Support\DuesBook; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $take = Access::allows('core.sales.collection.create'); $see = Access::allows('core.ledger.dues.view'); $who = Access::allows('core.party.party.view');
@endphp
<x-layouts.panel :title="__('charging.nav.dues')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('charging.nav.dues') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('charging.dues.intro') }}</p>
    @include('charging_garage::partials.nav', ['at' => 'dues'])
    <dl class="mb-3 grid grid-cols-2 gap-2 text-sm sm:grid-cols-4">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('charging.columns.owes') }}</dt><dd class="text-base font-semibold text-amber-800 sm:text-xl">{{ Money::show($totals['amount']) }}</dd></div>
        @foreach (DuesBook::BUCKETS as $b)<div class="card !p-3"><dt class="text-gray-600">{{ __('charging.columns.d_'.$b) }}</dt><dd class="font-semibold">{{ Money::show($totals['buckets'][$b]) }}</dd></div>@endforeach
    </dl>
    @if ($rows === [])<div class="card"><p class="text-sm text-gray-600">{{ __('charging.dues.none') }}</p></div>
    @else
        <ul class="card divide-y divide-gray-100 p-0 text-sm">
            @foreach ($rows as $r)
                <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 px-3 py-3 sm:px-4">
                    <div class="min-w-0"><p class="font-medium">@if ($who)<a href="{{ route('panel.parties.show', $r['party_id']) }}" class="hover:underline">{{ $r['party_name'] }}</a>@else{{ $r['party_name'] }}@endif</p>
                        <p class="text-xs text-gray-600">{{ __('charging.dues.since', ['day' => Display::date(Carbon::parse($r['oldest']))]) }}</p>
                        <p class="text-xs text-gray-500">{{ collect($r['buckets'])->filter()->map(fn ($p, $b) => __('charging.columns.d_'.$b).': '.Money::show($p))->implode(' · ') }}</p></div>
                    <div class="flex items-center gap-3"><span class="font-semibold text-amber-800">{{ Money::show($r['amount']) }}</span>
                        @if ($see)<a href="{{ route('panel.dues.show', $r['party_id']) }}" class="btn-link !px-0">{{ __('charging.dues.lines') }}</a>@endif
                        @if ($take)<a href="{{ route('panel.collections.create', ['party' => $r['party_id']]) }}" class="btn-primary !px-3 !py-1.5">{{ __('charging.dues.take') }}</a>@endif</div>
                </li>
            @endforeach
        </ul>
        @unless ($take)<p class="mt-2 text-xs text-gray-500">{{ __('charging.dues.no_right') }}</p>@endunless
        @include('charging_garage::partials.formats', ['url' => fn (string $f) => route('panel.charging.dues', ['export' => $f])])
    @endif
    @if ($ahead !== [])<section class="card mt-4 text-sm" aria-labelledby="ahead-title"><h2 id="ahead-title" class="font-semibold">{{ __('charging.dues.ahead') }}</h2><ul class="mt-1 space-y-1">@foreach ($ahead as $r)<li class="flex justify-between gap-3"><span>{{ $r['party_name'] }}</span><span class="font-medium">{{ Money::show($r['amount']) }}</span></li>@endforeach</ul></section>@endif
</x-layouts.panel>
