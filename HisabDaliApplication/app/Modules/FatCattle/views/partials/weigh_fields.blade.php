{{--
    M59.01, M59.03 One weight: kilos, or girth and length by tape (worked out while typing and again on the server).
    Needs $at (prefix of the names: '' or 'rows[0]'), $values (kg, how, girth, length), $label; $how false leaves out how it was found.
    The box around it carries data-weigh; the unit is the field "unit" of the form. Added by hand (batch 36).
--}}
@php $f = fn (string $k) => $at === '' ? $k : $at.'['.$k.']'; $key = fn (string $k) => str_replace(['[', ']'], ['.', ''], $f($k)); $tapeOpen = filled(old($key('girth'), $values['girth'] ?? null)) || filled(old($key('length'), $values['length'] ?? null)) || $errors->hasAny([$key('girth'), $key('length')]); @endphp
<div data-weigh class="space-y-2">
    <x-form.number :name="$f('kg')" :label="$label" :value="$values['kg'] ?? null" />
    @if ($how ?? true)
        <div class="flex flex-wrap gap-2 text-sm" role="radiogroup" aria-label="{{ __('fat_weights.fields.how') }}">@foreach (['scale', 'eye'] as $h)<label class="flex min-h-11 items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="{{ $f('how') }}" value="{{ $h }}" class="h-5 w-5" @checked(old($key('how'), $values['how'] ?? 'scale') === $h)> {{ __('fat_weights.hows.'.$h) }}</label>@endforeach</div>
    @endif
    <details @if ($tapeOpen) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">{{ __('fat_weights.by_tape') }}</summary>
        <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number :name="$f('girth')" :label="__('fat_weights.fields.girth')" :value="$values['girth'] ?? null" data-girth /><x-form.number :name="$f('length')" :label="__('fat_weights.fields.length')" :value="$values['length'] ?? null" data-length /></div>
        <p class="mt-1 text-sm font-semibold text-emerald-800" data-kilos aria-live="polite"></p>
    </details>
</div>
