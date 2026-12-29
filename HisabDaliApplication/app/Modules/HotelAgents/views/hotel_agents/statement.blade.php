{{-- M69.05 The account of one agent day by day (/panel/hotel_agents/{agent}/statement). Needs what AgentMoneyController::statement gives. Added by hand (batch 41). --}}
<x-layouts.panel :title="__('hotel_agents.statement.title').' · '.$hotelAgent->label()">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.hotel_agents.show', $hotelAgent) }}" class="btn-link !px-0">← {{ $hotelAgent->label() }}</a></p>
    @include('reports::partials.frame', ['keep' => []])
    <h2 class="mb-2 text-lg font-semibold">{{ $hotelAgent->label() }}</h2>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('hotel_agents.statement.help') }}</p>
    @if ($statement['rows'] === [])<p class="mb-2 text-sm text-gray-600">{{ __('hotel_agents.statement.none') }}</p>@endif
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
