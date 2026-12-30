{{--
    M06.02 Crop cycle detail, work tab (FR-M06.02-06): the cycle's field
    work, newest first, cancelled rows greyed. Written by hand.
--}}
@php
    use App\Support\Display;
    $types = (array) __('activities.types');
    $photoCounts = \App\Modules\Documents\Support\RecordPhotos::counts('activity', collect($activities->items())->map(fn ($a) => (string) $a->getKey())->all()); // batch 50
@endphp

@if ($activities->isEmpty())
    <div class="card text-center py-10 text-gray-600">
        <p>{{ __('activities.msg.empty') }}</p>
        @if (! $closed)
            @allowed('agri.crop_cycle.activity.create')
                <a href="{{ route('panel.activities.create', ['operation_id' => $cycle->getKey(), 'return' => 'cycle']) }}" class="btn-primary mt-3 inline-flex">+ {{ __('activities.new') }}</a>
            @endallowed
        @endif
    </div>
@else
    <ul class="grid gap-2">
        @foreach ($activities as $activity)
            <li>
                <a href="{{ route('panel.activities.show', $activity) }}" @class(['card !p-3 flex items-center gap-3 hover:border-emerald-300', 'opacity-60' => $activity->isCancelled()])>
                    <span class="w-24 shrink-0 text-sm text-gray-500">{{ Display::date($activity->done_on) }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="font-medium block">{{ $types[$activity->activity_type] ?? $activity->activity_type }}
                            @if ($activity->isCancelled())<span class="ml-1 rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('activities.status.cancelled') }}</span>@endif</span>
                        <span class="text-xs text-gray-500 block truncate">
                            @if ($activity->qty !== null){{ Display::quantity($activity->qty) }} {{ $activity->unit ? \App\Modules\Assets\Support\AreaUnits::name($activity->unit) : '' }}@endif
                            @if ($activity->party) · {{ $activity->party->name }}@endif
                            @if ($activity->asset_id && $activity->asset_id !== $cycle->asset_id) · {{ $activity->asset?->label() }}@endif
                            @if (isset($photoCounts[$activity->id])) · {{ __('record_photos.count', ['n' => Display::number($photoCounts[$activity->id])]) }}@endif
                        </span>
                    </span>
                    @if ($activity->cost_paisa !== null)
                        <span class="shrink-0 text-sm text-right">{{ Display::money($activity->cost()) }}
                            @unless ($activity->isPosted())<span class="block text-xs text-gray-500">{{ __('activities.cost_info') }}</span>@endunless</span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
    <div class="mt-4">{{ $activities->links() }}</div>
@endif
