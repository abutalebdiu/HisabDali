{{-- M54.02 One box with a number of meals and two big buttons beside it (the buttons work with javascript, the box always). Needs $name, $units, $label; $kind (for the sums under a sheet). Added by hand (batch 33). --}}
@php
    $at = str_replace(['[', ']'], ['.', ''], $name); $id = str_replace(['.', '-'], '_', $at);
    $shown = old($at, \App\Modules\MessMeals\Support\MealWords::show($units));
    $kind ??= '';
    $button = 'hidden shrink-0 select-none border border-gray-300 bg-gray-50 text-lg font-semibold text-gray-700 active:bg-emerald-100 h-11 w-8';
@endphp
<div data-step="{{ $kind }}">
    <label for="{{ $id }}" class="label">{{ $label }}</label>
    <div class="flex">
        <button type="button" data-less class="{{ $button }} rounded-l-lg border-r-0" aria-label="{{ __('mess_meals.step.less', ['kind' => $label]) }}">−</button>
        <input type="text" inputmode="decimal" autocomplete="off" id="{{ $id }}" name="{{ $name }}" value="{{ $shown }}" @error($at) aria-invalid="true" @enderror
            @class(['input !h-11 !w-full min-w-9 !px-1 text-center', 'input-error' => $errors->has($at)])>
        <button type="button" data-more class="{{ $button }} rounded-r-lg border-l-0" aria-label="{{ __('mess_meals.step.more', ['kind' => $label]) }}">+</button>
    </div>
    @error($at)<p class="error">{{ $message }}</p>@enderror
</div>
