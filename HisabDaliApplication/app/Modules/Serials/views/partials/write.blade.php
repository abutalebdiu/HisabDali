{{-- M63.01 The form with one big field for the numbers of a good. Needs $action, $good (kind: imei or serial; two: bool), $missing. Written by hand (batch 38). --}}
<form method="POST" action="{{ $action }}" class="space-y-3" novalidate>
    @csrf
    <label class="block"><span class="label">{{ __('serials.write_field.'.$good['kind']) }}</span>
        <textarea name="numbers" rows="{{ min(10, max(3, $missing + 1)) }}" class="input font-mono text-base" autocomplete="off" spellcheck="false" inputmode="{{ $good['kind'] === 'imei' ? 'numeric' : 'text' }}" autofocus>{{ is_string(old('numbers')) ? old('numbers') : '' }}</textarea></label>
    <p class="help !mt-0">{{ __('serials.write_help') }} {{ $good['two'] ? __('serials.write_two') : '' }}</p>
    @if ($good['two'])<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="pairs" value="1" class="size-5" @checked(old('pairs'))> {{ __('serials.pairs') }}</label>@endif
    @if ($good['kind'] === 'imei')<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="anyway" value="1" class="size-5" @checked(old('anyway'))> {{ __('serials.anyway') }}</label>@endif
    <button type="submit" class="btn-primary">{{ __('serials.save') }}</button>
</form>
