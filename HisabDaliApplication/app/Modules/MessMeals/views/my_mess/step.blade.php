{{-- M54.02 One big box of meals on the own page. Needs $name, $box (its id), $value, $kind. Added by hand (batch 33). --}}
@php $words = __('mess.meals.'.$kind); $button = 'hidden h-12 w-12 shrink-0 select-none border border-gray-300 bg-gray-50 text-xl font-semibold text-gray-700 active:bg-emerald-100'; @endphp
<div class="flex items-center justify-between gap-3" data-step=""><label for="{{ $box }}" class="text-base">{{ $words }}</label>
    <div class="flex"><button type="button" data-less class="{{ $button }} rounded-l-lg border-r-0" aria-label="{{ __('mess_meals.step.less', ['kind' => $words]) }}">−</button>
        <input type="text" inputmode="decimal" autocomplete="off" id="{{ $box }}" name="{{ $name }}" value="{{ $value }}" class="input !h-12 !w-16 text-center text-lg">
        <button type="button" data-more class="{{ $button }} rounded-r-lg border-l-0" aria-label="{{ __('mess_meals.step.more', ['kind' => $words]) }}">+</button></div></div>
@error(str_replace(['[', ']'], ['.', ''], $name))<p class="error">{{ $message }}</p>@enderror
