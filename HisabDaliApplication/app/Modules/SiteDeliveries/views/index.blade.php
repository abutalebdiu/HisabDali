{{-- M64.03 Deliveries of the day, those to come, all. Needs $deliveries, $show, $site, $today, $any, $mayManage, $trips. Written by hand (batch 38). --}}
@php use App\Modules\SiteDeliveries\Support\DeliveryBook; use App\Support\Access\Access; use App\Support\Display; $keep = array_filter(['site' => $site?->id]); @endphp
<x-layouts.panel :title="__('site_deliveries.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('site_deliveries.title') }}</h1>
        @if ($mayManage)<span class="flex flex-wrap gap-2"><a href="{{ route('panel.site_deliveries.create') }}" class="btn-primary">{{ __('site_deliveries.buttons.send') }}</a>@if (Access::allows('core.purchase.purchase.create') && Access::allows('core.sales.sale.create'))<a href="{{ route('panel.site_deliveries.straight', $keep) }}" class="btn-secondary">{{ __('site_deliveries.buttons.straight') }}</a>@endif</span>@endif
    </div>
    @include('build_goods::partials.nav', ['at' => 'deliveries'])
    @if ($site)<p class="mb-3 text-sm">{{ __('site_deliveries.of_site', ['name' => $site->party?->name.' · '.$site->name]) }} <a href="{{ route('panel.site_deliveries.index', ['show' => $show]) }}" class="btn-link">{{ __('ui.clear') }}</a></p>@endif
    @if (! $any)
        <p class="card max-w-2xl text-gray-600">{{ __('site_deliveries.none') }}</p>
    @else
        <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">@foreach (DeliveryBook::SHOWS as $s)<a href="{{ route('panel.site_deliveries.index', $keep + ['show' => $s]) }}" @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $show === $s, 'border-gray-200 bg-white text-gray-600' => $show !== $s])>{{ __('site_deliveries.shows.'.$s) }}</a>@endforeach <a href="{{ route('panel.site_deliveries.report') }}" class="btn-link">{{ __('site_deliveries.buttons.report') }}</a></div>
        @if ($deliveries->isEmpty())<p class="card text-gray-600">{{ __('site_deliveries.none_here') }}</p>@endif
        <ul class="space-y-3">
            @foreach ($deliveries as $d)
                @php $late = $d->isRunning() && $d->day->toDateString() < $today; @endphp
                <li class="card"><a href="{{ route('panel.site_deliveries.show', $d->id) }}" class="block">
                    <span class="flex flex-wrap items-start justify-between gap-2"><span class="font-semibold">{{ $d->site->name }}<span class="block text-sm font-normal text-gray-600">{{ $d->site->party?->name }}</span></span><span class="text-right text-sm"><span @class(['rounded-full px-2 py-0.5', 'bg-emerald-50 text-emerald-800' => $d->state === 'arrived', 'bg-amber-50 text-amber-900' => $d->state === 'on_way', 'bg-gray-100 text-gray-700' => in_array($d->state, ['planned', 'cancelled'])])>{{ __('site_deliveries.states.'.$d->state) }}</span><span @class(['mt-1 block', 'font-medium text-red-700' => $late])>{{ Display::date($d->day) }}@if ($late) · {{ __('site_deliveries.late') }}@endif</span></span></span>
                    <span class="mt-1 block text-sm">{{ DeliveryBook::goods($d) }}</span>
                    <span class="block text-xs text-gray-600">{{ implode(' · ', array_filter([$d->isStraight() ? __('site_deliveries.sources.straight') : null, $d->vehicleLabel(), $d->driverLabel()])) }}</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $deliveries->links() }}</div>
    @endif
    @if ($trips)@allowed('transport.trip.trip.view')<p class="mt-4 text-sm"><a href="{{ route('panel.trips.index') }}" class="btn-link !px-0">{{ __('site_deliveries.trips') }}</a></p>@endallowed @endif
</x-layouts.panel>
