{{-- M20.03 Choose one to five stars; works without a script. Needs $name, $id (a different one for each on a page), $label, $value (or null); $keep: is what was typed before this form's? Added by hand (batch 17). --}}
@php $now = (string) ($keep ? old($name, $value) : $value); @endphp
<fieldset>
    <legend class="label">{{ $label }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></legend>
    <div class="mt-1 flex flex-wrap gap-2">
        @foreach (range(1, 5) as $n)
            <label class="flex h-11 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 text-sm has-[:checked]:border-amber-500 has-[:checked]:bg-amber-50">
                <input type="radio" id="{{ $id }}_{{ $n }}" name="{{ $name }}" value="{{ $n }}" class="h-4 w-4 accent-amber-500" @checked($now === (string) $n) required>
                <span>{{ App\Support\Display::number($n) }} <span aria-hidden="true" class="text-amber-500">★</span><span class="sr-only">{{ __('shop_review.words.'.$n) }}</span></span>
            </label>
        @endforeach
    </div>
    <p class="help">{{ __('shop_review.scale') }}</p>
    @if ($keep)@error($name)<p class="error">{{ $message }}</p>@enderror @endif
</fieldset>
