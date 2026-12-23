{{-- M42.05 The yes for what waits: usual quantities filled in, each can be changed, 0 = not used. Needs $use (with lines.item, lines.unit, lines.service), $from ("bill" or null). Added by hand (batch 26). --}}
@php use App\Modules\SalonSupplies\Models\SalonUseLine; $waiting = $use->lines->whereIn('state', ['wait', 'short']); $en = app()->getLocale() === 'en'; $qty = fn ($q) => str_contains((string) $q, '.') ? rtrim(rtrim((string) $q, '0'), '.') : (string) $q; @endphp
<form method="POST" action="{{ route('panel.salon_supplies.confirm', $use) }}" class="space-y-3" novalidate>@csrf
    @if ($from)<input type="hidden" name="from" value="{{ $from }}">@endif
    @if ($use->state === 'short')<p class="text-sm text-amber-800">{{ __('salon_supplies.short_help') }}</p>@endif
    <div class="space-y-2">
        @foreach ($waiting as $line)
            <div class="flex items-center gap-2"><label for="qty_{{ $line->id }}" class="min-w-0 flex-1 text-sm"><span class="font-medium">{{ $line->item->name }}</span><span class="block text-xs text-gray-600">{{ $line->service?->label() }}@if ($line->why) · <span class="text-amber-800">{{ __('salon_supplies.why.'.$line->why) }}</span>@endif</span></label>
                <input id="qty_{{ $line->id }}" name="qty[{{ $line->id }}]" value="{{ old('qty.'.$line->id, \App\Support\Display::number($qty($line->qty))) }}" inputmode="decimal" autocomplete="off" @class(['input !w-24 text-right', 'input-error' => $errors->has('qty.'.$line->id)])><span class="w-14 text-sm text-gray-600">{{ $en ? $line->unit->name_en : $line->unit->name_bn }}</span></div>
            @error('qty.'.$line->id)<p class="error">{{ $message }}</p>@enderror
        @endforeach
    </div>
    <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __($use->state === 'short' ? 'salon_supplies.again' : 'salon_supplies.confirm') }}</button><button type="submit" formaction="{{ route('panel.salon_supplies.skip', $use) }}" class="btn-secondary">{{ __('salon_supplies.skip') }}</button></div>
</form>
