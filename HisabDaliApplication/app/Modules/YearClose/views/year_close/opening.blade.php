{{-- M13.20 The balances the next year starts with. Needs $year, $next, $close, $carry, $parties. Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    use Illuminate\Support\Carbon;
    $first = Display::date(Carbon::parse($next['starts_on']));
@endphp
<x-layouts.panel :title="__('year_close.opening.title')">
    <a href="{{ route('panel.year_close.show', $year['starts_on']) }}" class="btn-link !px-0 text-sm">← {{ __('year_close.year', ['year' => Display::digits($year['name'])]) }}</a>
    <div class="mb-1 mt-1 flex flex-wrap items-start justify-between gap-2">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('year_close.opening.title') }}</h1>
        <a href="{{ route('panel.year_close.opening', [$year['starts_on'], 'print' => 1]) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('year_close.opening.print') }}</a>
    </div>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('year_close.opening.intro', ['date' => $first, 'year' => Display::digits($next['name'])]) }}</p>
    @unless ($close)<p class="card mb-4 border-amber-300 text-sm text-amber-900">{{ __('year_close.opening.not_closed', ['year' => Display::digits($year['name'])]) }}</p>@endunless

    @if (collect($carry['groups'])->every(fn ($g) => $g === []))
        <p class="card text-gray-600">{{ __('year_close.opening.none') }}</p>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ([['money', 'asset', 'assets', 'debit'], ['liability', 'equity', 'sources', 'credit']] as [$one, $two, $sum, $side])
                <section class="card">
                    @foreach ([$one, $two] as $group)
                        @if ($carry['groups'][$group] !== [])
                            <h2 class="mt-2 text-sm font-semibold first:mt-0">{{ __('year_close.opening.'.$group) }}</h2>
                            <ul class="text-sm">@foreach ($carry['groups'][$group] as $a)<li class="flex justify-between gap-3 border-t border-gray-100 py-1"><span class="min-w-0">{{ $a['name'] }}</span><span class="whitespace-nowrap">{{ Money::signed($a['amount']) }}</span></li>@endforeach</ul>
                        @endif
                    @endforeach
                    <p class="mt-2 flex justify-between gap-3 border-t border-gray-300 pt-2 text-sm font-semibold"><span>{{ __('year_close.opening.'.$sum) }}</span><span class="whitespace-nowrap">{{ Money::signed($carry[$side]) }}</span></p>
                </section>
            @endforeach
        </div>
    @endif

    @if ($parties !== [])
        <section class="card mt-4" aria-labelledby="people-title">
            <h2 id="people-title" class="font-semibold">{{ __('year_close.opening.by_person') }}</h2>
            <ul class="text-sm">
                @foreach ($parties as $p)
                    <li class="flex flex-wrap justify-between gap-x-3 border-t border-gray-100 py-1.5 first:border-t-0"><span>{{ $p['name'] }} <span class="text-xs text-gray-500">({{ __('year_close.opening.people', ['count' => Display::number($p['people'])]) }})</span></span>
                        <span class="whitespace-nowrap">@if ($p['owed'] > 0){{ __('year_close.opening.owed') }} {{ Money::show($p['owed']) }}@endif @if ($p['owed'] > 0 && $p['owe'] > 0) · @endif @if ($p['owe'] > 0){{ __('year_close.opening.owe') }} {{ Money::show($p['owe']) }}@endif</span></li>
                @endforeach
            </ul>
            @allowed('core.ledger.dues.view')<a class="btn-link !px-0 text-sm" href="{{ route('panel.dues.index', ['as_of' => $year['ends_on']]) }}">{{ __('year_close.opening.dues') }}</a>@endallowed
        </section>
    @endif
</x-layouts.panel>
