{{-- M42.05 The items of a use, short. Needs $use (with lines.item, lines.unit). Added by hand (batch 26). --}}
@php use App\Support\Display; $en = app()->getLocale() === 'en'; @endphp
<ul class="divide-y divide-gray-100 text-sm">
    @foreach ($use->lines as $line)
        <li class="flex items-start justify-between gap-3 py-1.5"><span class="min-w-0">{{ $line->item->name }}@if ($line->service)<span class="block text-xs text-gray-600">{{ $line->service->label() }}</span>@endif</span>
            <span class="shrink-0 text-right">@if ($line->state === 'off')<span class="text-gray-500">{{ __('salon_supplies.states.off') }}</span>@else{{ Display::quantity($line->qty) }} {{ $en ? $line->unit->name_en : $line->unit->name_bn }}@if ($line->state !== 'taken')<span @class(['block text-xs', 'text-amber-800' => $line->state === 'short', 'text-gray-600' => $line->state !== 'short'])>{{ $line->state === 'short' && $line->why ? __('salon_supplies.why.'.$line->why) : __('salon_supplies.line_states.'.$line->state) }}</span>@endif @endif</span></li>
    @endforeach
</ul>
