{{-- M07.03 The yes to what the server asked (WageMoneyException): the button carries whose and how much, so a yes is never to another sum. Needs $yes, the words. Added by hand (batch 50). --}}
@if (is_array($ask = session('wage_ask')) && $ask !== [])
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="alert">
        <p>{{ __('wage_advances.ask_help') }}</p>
        @foreach (array_slice($ask, 0, -1, true) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <button type="submit" name="{{ array_key_last($ask) }}" value="{{ last($ask) }}" class="btn-primary mt-2">{{ $yes }}</button>
    </div>
@endif
