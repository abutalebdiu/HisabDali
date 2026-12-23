{{-- M27.03 One treatment: ingredient, dose, how often, days to wait, safety. Needs $treatment and $entry; the caller has looked at mayShowDose. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<div class="rounded-lg border border-gray-300 p-3">
    <p class="font-semibold">{{ $treatment->ingredient }}@if ($treatment->group_name)<span class="font-normal text-gray-600"> ({{ $treatment->group_name }})</span>@endif</p>
    @if (! $treatment->hasDose())
        <p class="mt-1 text-sm text-rose-800">{{ __('farm_knowledge.'.($treatment->registered === false ? 'not_registered' : 'no_dose')) }}</p>
    @else
        <dl class="mt-2 grid grid-cols-[8rem_1fr] gap-x-3 gap-y-1 text-sm">
            <dt class="text-gray-600">{{ __('farm_knowledge.treatment.dose') }}</dt>
            <dd class="font-semibold">{{ __('farm_knowledge.dose_line', ['per' => __('farm_knowledge.per.'.$treatment->dose_per), 'dose' => Display::quantity($treatment->dose_from).($treatment->dose_to === null ? '' : ' – '.Display::quantity($treatment->dose_to)), 'unit' => __('farm_knowledge.units.'.$treatment->dose_unit)]) }}</dd>
            @if ($treatment->water_litre !== null && $treatment->water_per)<dt class="text-gray-600">{{ __('farm_knowledge.treatment.water_litre') }}</dt><dd>{{ __('farm_knowledge.dose_line', ['per' => __('farm_knowledge.per.'.$treatment->water_per), 'dose' => Display::quantity($treatment->water_litre), 'unit' => __('farm_knowledge.units.litre')]) }}</dd>@endif
            @if ($treatment->times_max)<dt class="text-gray-600">{{ __('farm_knowledge.treatment.times_max') }}</dt><dd>{{ __('farm_knowledge.times', ['count' => Display::number($treatment->times_max)]) }}@if ($treatment->gap_days), {{ __('farm_knowledge.gap', ['days' => Display::number($treatment->gap_days)]) }}@endif</dd>@endif
            @foreach (['wait_harvest', 'wait_milk', 'wait_meat', 'wait_eggs'] as $wait)
                @if ($treatment->$wait !== null)<dt class="text-gray-600">{{ __('farm_knowledge.wait_for.'.($wait === 'wait_harvest' && $entry->subject === 'fish' ? 'wait_catch' : $wait)) }}</dt><dd class="font-semibold text-rose-800">{{ __('farm_knowledge.days', ['days' => Display::number($treatment->$wait)]) }}</dd>@endif
            @endforeach
        </dl>
    @endif
    @if (filled($treatment->safety))<p class="mt-2 whitespace-pre-line rounded bg-amber-50 px-3 py-2 text-sm text-amber-900"><strong>{{ __('farm_knowledge.treatment.safety') }}:</strong> {{ $treatment->safety }}</p>@endif
</div>
