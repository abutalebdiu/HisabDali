{{-- M55.03 Chips of the houses when there are several. Needs $houses, $house, $route, $with. Added by hand (batch 34). --}}
@if (count($houses) > 1)
    <p class="mb-3 flex gap-2 overflow-x-auto pb-1 text-sm">@foreach (['' => __('rent_charges.all_houses')] + $houses as $id => $name)<a href="{{ route($route, array_filter(['house' => $id] + ($with ?? []))) }}" @class(['shrink-0 rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => (string) $house === (string) $id, 'border-gray-200' => (string) $house !== (string) $id])>{{ $name }}</a>@endforeach</p>
@endif
