{{-- M46.02 One figure: on the page of an estimate a box to write over it (what was worked out stands in it in grey), elsewhere the figure; a mark when it was written by hand. Needs $edit, $name (of the box, "a[b][c]"), $label, $auto, $value (texts), $isTyped, $say. Added by hand (batch 28). --}}
@php $id = 't_'.trim((string) preg_replace('/[^a-z0-9]+/i', '_', $name), '_'); $dot = str_replace(['[', ']'], ['.', ''], $name); @endphp
<div class="flex items-center justify-between gap-3 py-1.5">
    <div class="min-w-0">@if ($edit)<label for="{{ $id }}">{{ $label }}</label>@else<span>{{ $label }}</span>@endif @if ($isTyped)<span class="rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-900">{{ __('press_estimates.typed') }}</span>@if ($auto !== null && $auto !== $value)<span class="block text-xs text-gray-600">{{ __('press_estimates.auto', ['n' => $auto]) }}</span>@endif @endif @if ($say ?? null)<span class="block text-xs text-gray-600">{{ $say }}</span>@endif
        @if ($edit)@error($dot)<p class="error">{{ $message }}</p>@enderror @endif</div>
    @if ($edit)<input type="text" inputmode="decimal" id="{{ $id }}" name="{{ $name }}" value="{{ session()->hasOldInput() ? old($dot) : data_get($start ?? [], $dot) }}" placeholder="{{ $auto ?? '?' }}" maxlength="15" autocomplete="off" @class(['input !w-28 shrink-0 text-right', 'input-error' => $errors->has($dot)])>
    @else<span class="shrink-0 text-right font-medium tabular-nums">{{ $value ?? '?' }}</span>@endif
</div>
