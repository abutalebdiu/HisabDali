{{-- M44.04 Air tickets (/panel/air_tickets): lists by day, travelling soon, still owed, given back. No buying price here. Needs $sales, $open, $filters, $airlines, $warnings. Added by hand (batch 27). --}}
@php use App\Modules\AirTickets\Support\TicketBook; use App\Modules\Ledger\Support\Money; use App\Support\Display; $keep = array_filter(['airline' => $filters['airline'], 'q' => $filters['q']]); @endphp
<x-layouts.panel :title="__('air_tickets.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('air_tickets.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('air_tickets.intro') }}</p></div>
        @allowed('service.travel.ticket.create')<a href="{{ route('panel.air_tickets.create') }}" class="btn-primary">+ {{ __('air_tickets.new') }}</a>@endallowed
    </div>
    @include('air_tickets::partials.nav', ['at' => 'tickets'])
    @include('air_tickets::partials.warnings')

    <nav class="mb-3 flex flex-wrap gap-2 text-sm">
        @foreach (TicketBook::SHOW as $key)
            <a href="{{ route('panel.air_tickets.index', ['show' => $key] + $keep) }}" @if ($filters['show'] === $key) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $filters['show'] === $key, 'border-gray-200 bg-white text-gray-700' => $filters['show'] !== $key])>{{ __('air_tickets.show.'.$key) }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('panel.air_tickets.index') }}" class="mb-3 flex flex-wrap items-end gap-2" role="search">
        <input type="hidden" name="show" value="{{ $filters['show'] }}">
        @if ($filters['show'] === 'day')<input type="date" name="day" value="{{ $filters['day'] }}" class="input !w-auto" aria-label="{{ __('air_tickets.fields.issued_on') }}">@endif
        <select name="airline" class="input !w-auto" aria-label="{{ __('air_tickets.fields.airline_id') }}"><option value="">{{ __('air_tickets.all_airlines') }}</option>@foreach ($airlines as $id => $name)<option value="{{ $id }}" @selected($filters['airline'] === (string) $id)>{{ $name }}</option>@endforeach</select>
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="60" class="input sm:max-w-xs" placeholder="{{ __('air_tickets.search') }}" aria-label="{{ __('air_tickets.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($filters['show'] === 'soon')<p class="mb-3 text-sm text-gray-600">{{ __('air_tickets.soon_help', ['n' => Display::number(TicketBook::soonDays())]) }}</p>@endif
    @if ($filters['show'] === 'unpaid')<p class="mb-3 text-sm text-gray-600">{{ __('air_tickets.unpaid_help') }}</p>@endif

    @if ($sales->isEmpty())<p class="card text-gray-600">{{ __('air_tickets.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($sales as $sale)
                @php $standing = $sale->tickets->reject->isVoid(); $first = $standing->first() ?? $sale->tickets->first(); $owed = $open[(string) $sale->getKey()] ?? 0; @endphp
                <li><a href="{{ route('panel.air_tickets.show', $sale) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $sale->tickets->count() > 1 ? __('air_tickets.people', ['name' => $first->name, 'n' => Display::number($sale->tickets->count())]) : $first->name }}</span>
                        <span class="block text-sm text-gray-700">{{ $sale->way() }} · {{ $sale->airline->name }}</span>
                        <span class="block text-xs text-gray-600">{{ $first->departs_on ? __('air_tickets.leaves', ['date' => Display::date($first->departs_on)]) : __('air_tickets.no_day') }}@if ($first->returns_on), {{ __('air_tickets.comes_back', ['date' => Display::date($first->returns_on)]) }}@endif @if ($sale->pnr) · PNR {{ $sale->pnr }}@endif</span>
                        <span class="block text-xs text-gray-600">{{ $sale->party?->name ?? __('air_tickets.walk_in') }} · {{ __('air_tickets.sold_on', ['date' => Display::date($sale->issued_on)]) }}</span></span>
                    <span class="shrink-0 text-right text-sm"><span class="block font-medium tabular-nums">{{ Money::show((int) $standing->sum('price_paisa')) }}</span>
                        @if ($owed > 0)<span class="block text-xs text-amber-800">{{ __('air_tickets.due', ['sum' => Money::show($owed)]) }}</span>@endif
                        @foreach ($sale->tickets->reject(fn ($t) => $t->state === 'issued')->unique('state') as $ticket)<span class="mt-1 block">@include('air_tickets::partials.state')</span>@endforeach</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $sales->links() }}</div>
    @endif
</x-layouts.panel>
