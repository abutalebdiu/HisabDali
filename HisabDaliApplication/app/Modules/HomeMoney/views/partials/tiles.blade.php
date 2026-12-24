{{--
    M52.01 Headings as big tiles: those used most first, all others behind "আরও খাত", and an own one typed on the spot. Plain radio buttons, so it
    works without a script. Needs $tiles (HomeMoney\Support\Tiles::of), $picked (heading id or null); $own (may a new heading be typed, default yes).
    Sends heading and new_heading. Used by the family's page too. Added by hand (batch 32).
--}}
@php $own ??= true; @endphp
<fieldset>
    <legend class="label">{{ __('home_money.fields.heading') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></legend>
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach ($tiles['first'] as $t)
            <label class="flex min-h-14 cursor-pointer items-center gap-2 rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm font-medium has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                <input type="radio" name="heading" value="{{ $t['id'] }}" @checked($picked === $t['id']) class="accent-emerald-600"> <span class="min-w-0 break-words">{{ $t['label'] }}</span>
            </label>
        @endforeach
    </div>
    <details class="mt-2" @if ($errors->has('new_heading') || (string) old('new_heading') !== '') open @endif>
        <summary class="cursor-pointer py-1 text-sm font-medium text-emerald-700">{{ __('home_money.form.more_headings') }}</summary>
        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
            @foreach ($tiles['more'] as $t)
                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                    <input type="radio" name="heading" value="{{ $t['id'] }}" @checked($picked === $t['id']) class="accent-emerald-600"> <span class="min-w-0 break-words">{{ $t['label'] }}</span>
                </label>
            @endforeach
        </div>
        @if ($own)<div class="mt-3 max-w-sm"><x-form.text name="new_heading" :label="__('home_money.form.own_heading')" :help="__('home_money.form.own_heading_help')" maxlength="60" /></div>@endif
    </details>
    @error('heading')<p class="error">{{ $message }}</p>@enderror
</fieldset>
