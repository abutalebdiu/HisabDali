{{-- M53.02 Take an entry back, with a reason to tap. Needs $voucher. Added by hand (batch 32). --}}
<form method="POST" action="{{ route('panel.family_costs.undo', $voucher) }}" class="card mt-4 max-w-2xl">@csrf
    <h2 class="font-semibold">{{ __('family.form.undo') }}</h2><p class="help">{{ __('family.form.undo_help') }}</p>
    <fieldset class="mt-2"><legend class="label">{{ __('family.form.why') }}</legend><div class="flex flex-wrap gap-3">@foreach ((array) __('family.form.whys') as $k => $said)<label class="flex items-center gap-2"><input type="radio" name="why" value="{{ $k }}" @checked($loop->first)> {{ $said }}</label>@endforeach</div>@error('why')<p class="error">{{ $message }}</p>@enderror</fieldset>
    <button type="submit" class="btn-secondary mt-3">{{ __('family.form.undo') }}</button>
</form>
