{{-- M77.04 The yes for what waits: usual quantities filled in, each can be changed, 0 = not used. Needs $use, $bills (may see tests of bills). Added by hand (batch 45). --}}
@php use App\Support\Display; $en = app()->getLocale() === 'en'; $qty = fn ($q) => str_contains((string) $q, '.') ? rtrim(rtrim((string) $q, '0'), '.') : (string) $q; @endphp
<form method="POST" action="{{ route('panel.diag_reagents.uses.confirm', $use) }}" class="space-y-3" novalidate>@csrf
    @if ($use->state === 'short')<p class="text-sm text-amber-800">{{ __('diag_reagents.short_help') }}</p>@endif
    <div class="space-y-2">@foreach ($use->lines->whereIn('state', ['wait', 'short']) as $line)
        <div class="flex items-center gap-2"><label for="qty_{{ $line->id }}" class="min-w-0 flex-1 text-sm"><span class="font-medium">{{ $line->item->name }}</span><span class="block text-xs text-gray-600">@if ($bills){{ $line->test?->name }}@endif @if ($line->why) <span class="text-amber-800">{{ __('diag_reagents.why_short.'.$line->why) }}</span>@endif</span></label>
            <input id="qty_{{ $line->id }}" name="qty[{{ $line->id }}]" value="{{ old('qty.'.$line->id, Display::number($qty($line->qty))) }}" inputmode="decimal" autocomplete="off" @class(['input !w-24 text-right', 'input-error' => $errors->has('qty.'.$line->id)])><span class="w-14 text-sm text-gray-600">{{ $en ? $line->unit->name_en : $line->unit->name_bn }}</span></div>
        @error('qty.'.$line->id)<p class="error">{{ $message }}</p>@enderror @endforeach</div>
    <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __($use->state === 'short' ? 'diag_reagents.again' : 'diag_reagents.confirm') }}</button><button type="submit" formaction="{{ route('panel.diag_reagents.uses.skip', $use) }}" class="btn-secondary">{{ __('diag_reagents.skip') }}</button></div>
</form>
