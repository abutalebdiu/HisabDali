{{-- M72.03 Settle with one person: earned, got, owed; given ahead, paid back, left; what is taken off, paid, and what becomes of the rest (/panel/brick_dadons/{party}/settle?season=…). Needs what BrickDadonController::settle gives. Added by hand (batch 42). --}}
@php
    use App\Modules\BrickDadons\Support\Settling;
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $id = (string) $party->getKey(); $again = is_string(old('form_key')); $w = fn (string $k, array $v = []) => __('brick_dadons.settle.'.$k, $v); $f = fn (string $k) => __('brick_dadons.fields.'.$k);
    $p = $plan['wages']; $taka = fn (int $n) => $n > 0 ? preg_replace('/\.00$/', '', Money::toTaka($n)) : null; $rest = is_string(old('rest')) ? old('rest') : 'stay';
    $lines = array_filter(['before' => $p['before'] > 0 ? $p['before'] : 0, 'before_ahead' => $p['before'] < 0 ? $p['before'] : 0, 'earned' => $p['earned'], 'got' => -$p['got'], 'off_before' => -$p['off'], 'elsewhere' => -$p['elsewhere']]);
@endphp
<x-layouts.panel :title="$w('title').': '.$party->name">
    <a href="{{ route('panel.brick_dadons.person', $id) }}" class="btn-link !px-0">← {{ $party->name }}</a>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}: {{ $party->name }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ $w('help') }}</p>
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if (count($seasons) > 1)<form method="GET" class="mb-3 flex max-w-3xl flex-wrap items-end gap-2"><div class="min-w-48 flex-1"><label for="season" class="label">{{ __('brick_dadons.filter.season') }}</label><select id="season" name="season" class="input">@foreach ($seasons as $key => $name)<option value="{{ $key }}" @selected((string) $season->operation_id === (string) $key)>{{ $name }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('brick_dadons.filter.show') }}</button></form>@endif
    @if ($p['open'] > 0 || $p['unrated'] > 0)<section class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm">@if ($p['open'] > 0)<p>{{ $w('open', ['sum' => Money::show($p['open'])]) }}</p>@endif @if ($p['unrated'] > 0)<p>{{ $w('unrated', ['n' => Display::number($p['unrated'])]) }}</p>@endif @if ($pays && \Illuminate\Support\Facades\Route::has('panel.brick_wages.reckon'))<p class="mt-2"><a href="{{ route('panel.brick_wages.reckon', ['person' => $id]) }}" class="btn-secondary">{{ $w('open_link') }}</a></p>@endif</section>@endif
    <div class="mb-4 grid max-w-3xl gap-4 sm:grid-cols-2">
        <section class="card"><h2 class="font-semibold">{{ $w('earned_title', ['date' => Display::date($season->starts_on)]) }}</h2>
            <table class="mt-2 w-full text-sm">@foreach ($lines as $k => $n)<tr><td class="py-1">{{ $w($k) }}</td><td class="py-1 text-right tabular-nums">{{ Money::signed($n) }}</td></tr>@endforeach
                <tr class="border-t border-gray-200 font-semibold"><td class="py-1.5">{{ $w($p['owed'] > 0 ? 'owed' : ($p['owed'] < 0 ? 'had_ahead' : 'owed_none')) }}</td><td class="py-1.5 text-right tabular-nums">{{ Money::show(abs($p['owed'])) }}</td></tr></table></section>
        <section class="card"><h2 class="font-semibold">{{ $w('dadon_title') }}</h2>
            <table class="mt-2 w-full text-sm"><tr><td class="py-1">{{ $w('given') }}</td><td class="py-1 text-right tabular-nums">{{ Money::show($plan['total']['given']) }}</td></tr><tr><td class="py-1">{{ $w('gone') }}</td><td class="py-1 text-right tabular-nums">{{ Money::show($plan['total']['given'] - $plan['left']) }}</td></tr>
                <tr class="border-t border-gray-200 font-semibold"><td class="py-1.5">{{ $w('left') }}</td><td class="py-1.5 text-right tabular-nums">{{ Money::show($plan['left']) }}</td></tr></table>
            <ul class="mt-2 text-xs text-gray-600">@foreach ($plan['open'] as $r)<li class="flex justify-between gap-2"><span>{{ Display::date($r['dadon']->loan->started_on) }} · {{ $r['dadon']->season?->name }}</span><span class="tabular-nums">{{ Money::show($r['left']) }}</span></li>@endforeach</ul></section>
    </div>
    @if ($plan['left'] <= 0 && $p['owed'] <= 0)<p class="card max-w-3xl text-gray-600">{{ $w('nothing') }}</p>
    @else
        <form method="POST" action="{{ route('panel.brick_dadons.settle.store', $id) }}" class="max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ $again ? old('form_key') : $formKey }}"><input type="hidden" name="operation_id" value="{{ $season->operation_id }}"><input type="hidden" name="seen" value="{{ $plan['seen'] }}">
            @error('operation_id')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.date name="day" :label="$f('day')" :value="$today" required />
                @if ($plan['propose'] > 0)<x-form.number name="off" :label="$f('off')" :value="$taka($plan['propose'])" :help="$w('propose')" class="text-xl" />@endif
                @if ($p['owed'] > 0)@if ($pays)<x-form.number name="pay" :label="$f('pay')" :value="$taka(max(0, $p['owed'] - $plan['propose']))" :help="$w('pay_help')" /><x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" />@else<p class="text-sm text-gray-600">{{ $w('no_pay_right') }}</p>@endif @endif
            </section>
            @if ($plan['left'] > 0)<section class="card"><fieldset><legend class="font-semibold">{{ $f('rest') }}</legend>
                @foreach (Settling::RESTS as $key)<label class="mt-2 flex items-center gap-2"><input type="radio" name="rest" value="{{ $key }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($rest === $key)>{{ $w('rests.'.$key) }}</label>
                    @if ($key === 'back')<div class="ml-7 mt-2 grid gap-3 sm:grid-cols-2"><x-form.number name="back" :label="$f('back')" /><x-form.select name="back_account_id" :label="$f('back_account_id')" :options="$accounts" :value="$account" /></div>@endif
                    @if ($key === 'let_off')<div class="ml-7 text-sm text-gray-600"><p>{{ $w('let_help') }}</p><x-form.checkbox name="sure" :label="$f('sure')" /></div>@endif
                @endforeach @error('rest')<p class="error">{{ $message }}</p>@enderror</fieldset></section>@endif
            <section class="card"><x-form.text name="words" :label="$f('words')" maxlength="200" /></section>
            <button type="submit" class="btn-primary py-3">{{ $w('button') }}</button>
        </form>
    @endif
</x-layouts.panel>
