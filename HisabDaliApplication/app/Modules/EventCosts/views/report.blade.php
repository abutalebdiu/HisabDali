{{-- M68.04 Costs of events by month or event and by kind (/panel/event_costs/report). Needs what EventCostController::report gives. Added by hand (batch 40). --}}
@php use App\Modules\EventCosts\Support\EventCostReport; @endphp
<x-layouts.panel :title="__('event_costs.report.title')">
    <p class="mb-2 text-sm print:hidden"><a href="{{ route('panel.event_costs.index') }}" class="btn-link !px-0">← {{ __('event_costs.title') }}</a></p>
    @php ob_start(); @endphp
        <div><label for="r_by" class="label">{{ __('event_costs.report.by_word') }}</label><select id="r_by" name="by" class="input">@foreach (EventCostReport::BY as $key)<option value="{{ $key }}" @selected($by === $key)>{{ __('event_costs.report.by.'.$key) }}</option>@endforeach</select></div>
    @php $boxes = ob_get_clean(); @endphp
    @include('reports::partials.frame', ['filters' => $boxes, 'keep' => []])
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('event_costs.report.help') }}</p>
    @include('reports::partials.table', ['money' => true])
</x-layouts.panel>
