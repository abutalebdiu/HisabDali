{{-- M64.03 Deliveries and vehicle hire of some days: in all, by site, by vehicle, by day. Needs $period, $f, $site, $formats. Written by hand (batch 38). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\SiteDeliveries\Support\DeliveryBook; use App\Support\Display; $keep = array_filter(['site' => $site?->id]); $days = ['period' => $period->preset] + ($period->preset === 'custom' ? ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString()] : []); $gain = $f['charge'] - $f['hire']; @endphp
<x-layouts.panel :title="__('site_deliveries.report.title')">
    <a href="{{ route('panel.site_deliveries.index') }}" class="btn-link !px-0">← {{ __('site_deliveries.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('site_deliveries.report.title') }}</h1>
    @include('site_credits::partials.period', ['to' => 'panel.site_deliveries.report'])
    @if ($site)<p class="mb-3 text-sm">{{ __('site_deliveries.of_site', ['name' => $site->name]) }}</p>@endif
    @include('livestock_books::partials.formats', ['url' => fn (string $x) => route('panel.site_deliveries.report', $days + $keep + ['export' => $x])])
    @if ($f['n'] === 0)
        <p class="card text-gray-600">{{ __('site_deliveries.report.none') }}</p>
    @else
        <dl class="card mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">@foreach (['n' => Display::number($f['n']), 'hire' => Money::show($f['hire']), 'charge' => Money::show($f['charge']), ($gain >= 0 ? 'gain' : 'loss') => Money::show(abs($gain))] as $k => $v)<div><dt class="text-sm text-gray-600">{{ __('site_deliveries.report.'.$k) }}</dt><dd class="text-lg font-semibold">{{ $v }}</dd></div>@endforeach</dl>
        @if ($f['direct'] > 0)<p class="mb-3 text-sm text-gray-600">{{ __('site_deliveries.report.direct', ['sum' => Money::show($f['direct'])]) }}</p>@endif
        @foreach (['sites' => 'by_site', 'vehicles' => 'by_vehicle'] as $by => $title)
            <h2 class="mb-2 text-lg font-semibold">{{ __('site_deliveries.report.'.$title) }}</h2>
            <div class="card mb-4 overflow-x-auto p-0"><table class="table"><thead><tr><th>{{ __('site_deliveries.columns.'.($by === 'sites' ? 'site' : 'vehicle')) }}</th><th class="text-right">{{ __('site_deliveries.report.n') }}</th><th class="text-right">{{ __('site_deliveries.columns.hire') }}</th><th class="text-right">{{ __('site_deliveries.columns.charge') }}</th></tr></thead><tbody>@foreach ($f[$by] as $r)<tr><td>{{ $r['name'] }}</td><td class="text-right">{{ Display::number($r['n']) }}</td><td class="text-right">{{ $r['hire'] ? Money::show($r['hire']) : '—' }}</td><td class="text-right">{{ $r['charge'] ? Money::show($r['charge']) : '—' }}</td></tr>@endforeach</tbody></table></div>
        @endforeach
        <h2 class="mb-2 text-lg font-semibold">{{ __('site_deliveries.report.by_day') }}</h2>
        <ul class="card divide-y divide-gray-100 !py-1 text-sm">@foreach ($f['rows'] as $d)<li><a href="{{ route('panel.site_deliveries.show', $d->id) }}" class="flex justify-between gap-3 py-2"><span><span class="font-medium">{{ Display::date($d->day) }} · {{ $d->site->name }}</span><span class="block text-gray-700">{{ DeliveryBook::goods($d) }}</span><span class="block text-xs text-gray-600">{{ $d->vehicleLabel() }}</span></span><span class="shrink-0 text-right">@if ($n = DeliveryBook::hireOf($d)){{ Money::show($n) }}@endif @if ($n = DeliveryBook::chargeOf($d))<span class="block text-xs text-gray-600">{{ __('site_deliveries.columns.charge') }} {{ Money::show($n) }}</span>@endif</span></a></li>@endforeach</ul>
        <p class="mt-2 text-xs text-gray-600">{{ __('site_deliveries.report.help') }}</p>
    @endif
</x-layouts.panel>
