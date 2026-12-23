{{-- M44.01 One group in a list. Needs $group (with package and operation), $count, $withPackage. Added by hand (batch 27). --}}
@php use App\Support\Display; $free = $count['left']; $live = ! $group->isOver() && $group->state !== 'travelling'; @endphp
<li>
    <a href="{{ route('panel.travel_packages.groups.show', $group) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
        <span class="min-w-0">
            <span class="block font-medium text-emerald-800">{{ $group->name }}</span>
            <span class="block text-sm text-gray-700">{{ $group->daysText() }}</span>
            <span class="block text-xs text-gray-600">{{ Display::digits($group->number()) }}@if ($withPackage) · {{ $group->package->kindLabel() }}@endif</span>
        </span>
        <span class="shrink-0 text-right text-sm">
            <span @class(['inline-block rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => $group->state === 'active', 'bg-sky-50 text-sky-800' => $group->state === 'travelling', 'bg-gray-100 text-gray-700' => ! in_array($group->state, ['active', 'travelling'], true)])>{{ $group->stateLabel() }}</span>
            @if ($live)<span @class(['mt-1 block', 'text-amber-800' => $free === 0])>{{ $free === 0 ? __('travel_packages.seats.full') : __('travel_packages.seats.short', ['left' => Display::number($free), 'total' => Display::number($count['seats'])]) }}</span>@endif
            @if ($count['waiting'] > 0)<span class="block text-xs text-gray-600">{{ __('travel_packages.seats.waiting_n', ['n' => Display::number($count['waiting'])]) }}</span>@endif
        </span>
    </a>
</li>
