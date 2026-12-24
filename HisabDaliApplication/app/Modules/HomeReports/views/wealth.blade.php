{{-- M52.06 What a home has and owes on a day (/panel/home_reports/wealth?day=2026-06-30). Needs $w (Wealth::of), $day, $today, $entry, $business. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<x-layouts.panel :title="__('home_reports.nav.wealth')">
    @include('home_reports::partials.nav', ['at' => 'wealth', 'query' => ['day' => $day]])
    <form method="GET" action="{{ route('panel.home_reports.wealth') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <div><label for="day" class="label">{{ __('home_reports.day') }}</label><input type="date" id="day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
        <button type="submit" class="btn-secondary">{{ __('home_reports.show') }}</button>
        @if ($day !== $today)<a href="{{ route('panel.home_reports.wealth') }}" class="btn-link">{{ __('home_reports.today') }}</a>@endif
    </form>

    <section class="card mb-4 border-emerald-200 bg-emerald-50">
        <p class="text-sm text-gray-700">{{ __('home_reports.net') }} · {{ Display::date(Carbon::parse($day)) }}</p>
        <p class="text-2xl font-semibold tabular-nums">{{ Money::signed($w['net']) }}</p>
        @if ($w['net'] < 0)<p class="text-sm text-gray-700">{{ __('home_reports.net_minus') }}</p>@endif
    </section>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach (['have' => 'has', 'owe' => 'owes'] as $side => $total)
            <section class="card">
                <div class="flex items-baseline justify-between gap-3"><h2 class="font-semibold">{{ __('home_reports.sides.'.$side) }}</h2><span class="text-lg font-semibold tabular-nums">{{ Money::show($w[$total]) }}</span></div>
                @if (array_filter($w[$side]) === [])<p class="mt-2 text-sm text-gray-600">{{ __('home_reports.nothing') }}</p>@endif
                @foreach (array_filter($w[$side]) as $group => $lines)
                    <h3 class="mt-3 flex justify-between gap-3 text-sm font-medium text-gray-700"><span>{{ __('home_reports.groups.'.$group) }}</span><span class="tabular-nums">{{ Money::show(array_sum(array_column($lines, 'paisa'))) }}</span></h3>
                    <ul class="divide-y divide-gray-100 text-sm">@foreach ($lines as $l)<li class="flex justify-between gap-3 py-1.5"><span class="min-w-0 break-words">{{ $l['name'] }}</span><span class="shrink-0 tabular-nums">{{ Money::show($l['paisa']) }}</span></li>@endforeach</ul>
                @endforeach
            </section>
        @endforeach
    </div>
    <p class="help mt-4">{{ __('home_reports.wealth_help') }} {{ __('home_reports.private') }}</p>
</x-layouts.panel>
