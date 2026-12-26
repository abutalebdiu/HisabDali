{{-- M60.02 The list of collection days: late, this week, later, without a day. Needs $days (FarmerBook::days), $any, $mayManage, $mayTake, $formats. Written by hand (batch 36): it is a list of dues by day, not of a table. --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('farmer_credits.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('farmer_credits.title') }}</h1>
        <div class="flex flex-wrap gap-2">
            @if ($any)<a href="{{ route('panel.farmer_credits.people') }}" class="btn-secondary">{{ __('farmer_credits.people') }}</a>@endif
            @if ($mayManage)<a href="{{ route('panel.farmer_credits.create') }}" class="btn-primary">+ {{ __('ui.add_new', ['item' => __('farmer_credits.singular')]) }}</a>@endif
        </div>
    </div>
    @includeIf('feed_goods::partials.nav', ['at' => 'credits'])
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('farmer_credits.none') }}</p>
    @elseif ($days['total'] === 0)
        <p class="card max-w-2xl text-gray-600">{{ __('farmer_credits.nothing_open') }}</p>
    @else
        <dl class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
            @foreach ($days['sums'] as $when => $sum)<div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('farmer_credits.whens.'.$when) }}</dt><dd @class(['font-semibold', 'text-red-700' => $when === 'late' && $sum > 0])>{{ Money::show($sum) }}</dd></div>@endforeach
            <div class="card !p-3"><dt class="text-xs text-gray-600">{{ __('farmer_credits.all_open') }}</dt><dd class="font-semibold">{{ Money::show($days['total']) }}</dd></div>
        </dl>
        @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.farmer_credits.index', ['export' => $f])])
        @foreach ($days['rows'] as $when => $rows)
            @if ($rows !== [])
                <h2 class="mb-2 mt-4 text-lg font-semibold">{{ __('farmer_credits.whens.'.$when) }}</h2>
                <ul class="card divide-y divide-gray-100 !py-1">
                    @foreach ($rows as $r)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <a href="{{ route('panel.farmer_credits.show', $r['farm']->party_id) }}" class="min-w-0"><span class="font-medium">{{ $r['farm']->party->name }}</span>
                                <span class="block text-sm text-gray-600">{{ $r['batch']?->name ?? __('farmer_credits.other') }}</span>
                                @if ($r['day'])<span @class(['block text-sm', 'text-red-700' => $when === 'late', 'text-gray-600' => $when !== 'late'])>{{ __('farmer_credits.batch.day_short', ['day' => Display::date($r['batch']->collect_on)]) }}@if ($r['moved'] > 0) · {{ __('farmer_credits.batch.moved_n', ['n' => Display::number($r['moved'])]) }}@endif</span>@endif</a>
                            <span class="flex items-center gap-3"><span class="font-semibold">{{ Money::show($r['left']) }}</span>
                                @if ($mayTake)<a href="{{ route('panel.collections.create', ['party' => $r['farm']->party_id]) }}" class="btn-secondary !px-3 !py-1.5">{{ __('farmer_credits.buttons.take') }}</a>@endif</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endforeach
        <p class="mt-3 text-xs text-gray-600">{{ __('farmer_credits.help.oldest_first') }}</p>
    @endif
</x-layouts.panel>
