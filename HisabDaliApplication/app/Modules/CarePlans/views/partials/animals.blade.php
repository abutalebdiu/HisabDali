{{-- M57.03, M58.04 Which animals, all ticked at first. Needs $animals (units with asset), $ticked (ids or null for all). Added by hand (batch 35). --}}
@php $sent = \App\Support\TickBox::sent('units'); $on = $sent ? (array) old('units', []) : ($ticked ?? null); @endphp
{{ \App\Support\TickBox::mark('units') }}
<div class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
    @foreach ($animals as $u)<label class="flex items-center gap-3 rounded-lg px-1 py-2 text-sm"><input type="checkbox" name="units[]" value="{{ $u->getKey() }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($on === null || in_array((string) $u->getKey(), $on, true))> <span>{{ $u->label() }}</span></label>@endforeach
</div>
@error('units')<p class="error" role="alert">{{ $message }}</p>@enderror
@error('units.*')<p class="error" role="alert">{{ $message }}</p>@enderror
