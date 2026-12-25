{{-- M54.03, M54.04 Take an entry back, with a reason to tap. Needs $to (address). Added by hand (batch 33). --}}
<form method="POST" action="{{ $to }}" class="card mt-4 max-w-2xl">@csrf
    <h2 class="font-semibold">{{ __('mess_money.form.undo') }}</h2><p class="help">{{ __('mess_money.form.undo_help') }}</p>
    <fieldset class="mt-2"><legend class="label">{{ __('mess_money.form.why') }}</legend><div class="flex flex-wrap gap-3">@foreach ((array) __('mess_money.form.whys') as $k => $said)<label class="flex items-center gap-2 py-1"><input type="radio" name="why" value="{{ $k }}" @checked($loop->first)> {{ $said }}</label>@endforeach</div>@error('why')<p class="error">{{ $message }}</p>@enderror</fieldset>
    <button type="submit" class="btn-secondary mt-3">{{ __('mess_money.form.undo') }}</button>
</form>
