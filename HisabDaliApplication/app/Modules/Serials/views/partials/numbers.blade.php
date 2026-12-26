{{--
    M63.01 The field for the IMEI or serial numbers of one line of a sale. Needs $name (items[0][numbers]), $value; $shown: hidden until its good is
    chosen (needs serials::partials.script on the page), $class. The server reads it with Serials\Support\PageSale::ready. Written by hand (batch 38).
--}}
@php $serialKey = str_replace(['[', ']'], ['.', ''], $name); $serialId = str_replace(['.', '[', ']'], '_', $name); $serialTyped = old($serialKey, $value ?? ''); @endphp
<div class="{{ $class ?? '' }}" data-serial-box>
    <label for="{{ $serialId }}" class="label">{{ __('serials.field') }}</label>
    <textarea id="{{ $serialId }}" name="{{ $name }}" rows="2" @class(['input font-mono', 'input-error' => $errors->has($serialKey)]) autocomplete="off" spellcheck="false" data-serials data-serial-shown="{{ ($shown ?? true) ? '1' : '0' }}">{{ is_string($serialTyped) ? $serialTyped : '' }}</textarea>
    <p class="help">{{ __('serials.field_help') }}</p>
    @error($serialKey)<p class="error">{{ $message }}</p>@enderror
</div>
