{{-- M37.03 All duties as a list (/panel/vehicle_duties/list). Needs $duties, $past, $warnings. Added by hand (batch 21). --}}
<x-layouts.panel :title="__('vehicle_duties.title')">
    @include('drivers::duties._head', ['view' => 'list'])
    <p class="mb-3 text-sm"><a href="{{ route('panel.vehicle_duties.list', $past ? [] : ['past' => 1]) }}" class="btn-link !px-0">{{ $past ? __('vehicle_duties.hide_past') : __('vehicle_duties.show_past') }}</a></p>
    <section class="card max-w-3xl">
        @if ($duties->isEmpty())<p class="text-gray-600">{{ __('vehicle_duties.none') }}</p>@else @include('drivers::partials.duty_list', ['duties' => $duties, 'warnings' => $warnings, 'show' => 'both'])@endif
    </section>
    <div class="mt-4">{{ $duties->links() }}</div>
</x-layouts.panel>
