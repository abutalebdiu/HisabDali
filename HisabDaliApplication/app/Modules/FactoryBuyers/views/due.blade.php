{{-- M70.05 What is still to be delivered, by day; late days first and red. Needs $days (rows of BuyerBook::due by day), $today, $formats. Written by hand (batch 42). --}}
@php use App\Modules\CoreReports\Support\Fmt; @endphp
<x-layouts.panel :title="__('factory_buyers.nav.due')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('factory_buyers.nav.due') }}</h1>
    @include('factory_buyers::partials.nav', ['at' => 'due'])
    @include('livestock_books::partials.formats', ['url' => fn (string $f) => route('panel.factory_buyers.due', ['export' => $f])])
    @forelse ($days as $day => $rows)
        <h2 @class(['mb-2 text-lg font-semibold', 'text-red-700' => $rows[0]['late']])>{{ Fmt::date($day) }}@if ($rows[0]['late']) <span class="text-sm font-normal">{{ __('factory_buyers.late') }}</span>@elseif ($day === $today) <span class="text-sm font-normal text-gray-600">{{ __('factory_buyers.due.today') }}</span>@endif</h2>
        <ul class="card mb-4 max-w-2xl divide-y divide-gray-100 !py-1">@foreach ($rows as $r)<li class="py-3"><a href="{{ route('panel.factory_buyers.show', $r['order']->id) }}" class="font-medium underline decoration-gray-300">{{ $r['order']->buyer() }}</a> <span class="text-xs text-gray-600">{{ $r['order']->number() }}</span>
            <ul class="mt-1 text-sm">@foreach ($r['goods'] as $g)<li class="flex justify-between gap-3 py-0.5"><span>{{ $g['name'] }}: <strong>{{ Fmt::qty($g['left'], $g['unit']) }}</strong></span><span @class(['text-xs', 'text-emerald-800' => $g['store'] >= $g['left'], 'text-amber-800' => $g['store'] < $g['left']])>{{ $g['store'] >= $g['left'] ? __('factory_buyers.due.enough') : __('factory_buyers.due.some', ['n' => Fmt::qty($g['store'], $g['unit'])]) }}</span></li>@endforeach</ul></li>@endforeach</ul>
    @empty
        <p class="card max-w-2xl text-gray-600">{{ __('factory_buyers.due.none') }}</p>
    @endforelse
</x-layouts.panel>
