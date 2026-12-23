{{-- M44.04 Links between the pages of air tickets; what airlines take only with service.travel.ticket.cost. Needs $at. Added by hand (batch 27). --}}
@php
    $links = ['tickets' => 'panel.air_tickets.index'] + (\App\Support\Access\Access::allows('service.travel.ticket.cost') ? ['suppliers' => 'panel.air_tickets.suppliers', 'report' => 'panel.air_tickets.report'] : []) + ['airlines' => 'panel.airlines.index'];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm print:hidden" aria-label="{{ __('air_tickets.title') }}">
    @foreach ($links as $key => $route)
        <a href="{{ route($route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('air_tickets.nav.'.$key) }}</a>
    @endforeach
</nav>
