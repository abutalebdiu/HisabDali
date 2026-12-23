{{-- M80.12 The figures of all ads of the shop (/panel/ad_package/stats), by day and by ad, while the package has them. Needs $may, $days, $sums, $byDay, $byAd. Added by hand (batch 22). --}}
@php
    use App\Modules\AdPackages\Support\AdPackageStats; use App\Modules\Classifieds\Support\AdStats; use App\Support\Display; use Illuminate\Support\Carbon;
    $most = $may ? max(1, ...array_column($byDay, 'views')) : 1; $what = __('ad_boosts.mine.what');
@endphp
<x-layouts.panel :title="__('ad_package.stats.title')">
    <h1 class="mb-3 text-xl font-semibold">{{ __('ad_package.stats.title') }}</h1>
    @include('ad_packages::panel.nav', ['active' => 'stats'])
    @if (! $may)
        <p class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_package.stats.without') }} <a href="{{ route('panel.ad_package.index') }}" class="font-medium underline">{{ __('ad_package.see') }}</a></p>
    @else
        <nav class="mb-4 flex gap-2 text-sm" aria-label="{{ __('ad_package.stats.span') }}">
            @foreach (AdPackageStats::SPANS as $n)<a href="{{ route('panel.ad_package.stats', ['days' => $n]) }}" @if ($n === $days) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $n === $days, 'bg-white text-gray-700 ring-gray-300 hover:bg-gray-50' => $n !== $days])>{{ __('ad_package.stats.last', ['days' => Display::number($n)]) }}</a>@endforeach
        </nav>
        <dl class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach (AdStats::WHAT as $key)<div class="card !p-3"><dt class="text-xs text-gray-500">{{ $what[$key] }}</dt><dd class="text-xl font-semibold">{{ Display::number($sums[$key]) }}</dd></div>@endforeach
        </dl>
        <section class="card mb-4 overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('ad_package.stats.by_ad') }}</h2>
            @if ($byAd === [])<p class="text-sm text-gray-600">{{ __('ad_boosts.mine.no_days') }}</p>
            @else
                <table class="table">
                    <thead><tr><th>{{ __('ad_boosts.order.ad') }}</th>@foreach (AdStats::WHAT as $key)<th class="text-right">{{ $what[$key] }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($byAd as $row)
                            <tr><td class="min-w-40"><span class="break-words">{{ $row['ad']->shownTitle() }}</span><span class="block font-mono text-xs text-gray-500">{{ $row['ad']->number }}</span></td>@foreach (AdStats::WHAT as $key)<td class="text-right">{{ Display::number($row['sums'][$key]) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
        <section class="card overflow-x-auto">
            <h2 class="mb-2 font-semibold">{{ __('ad_package.stats.by_day') }}</h2>
            <table class="table">
                <thead><tr><th>{{ __('ad_boosts.mine.day') }}</th><th class="w-1/3"><span class="sr-only">{{ $what['views'] }}</span></th>@foreach (AdStats::WHAT as $key)<th class="text-right">{{ $what[$key] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($byDay as $day => $row)
                        <tr><td class="whitespace-nowrap">{{ Display::date(Carbon::parse($day)) }}</td><td><span class="block h-2 rounded bg-emerald-500" style="width: {{ round($row['views'] / $most * 100) }}%" aria-hidden="true"></span></td>@foreach (AdStats::WHAT as $key)<td class="text-right">{{ Display::number($row[$key]) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <p class="mt-3 text-xs text-gray-500">{{ __('ad_boosts.mine.figures_note') }}</p>
    @endif
</x-layouts.panel>
