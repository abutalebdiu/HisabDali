{{-- M52.03 Money into a saving. Needs what HomeSavingController::pay() gives. Added by hand (batch 32). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable; $w = fn (string $k, array $v = []) => __('home_savings.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $homeSaving->name().': '.$w('pay'); $sum = $homeSaving->said('instalment_paisa'); $picked = (string) old('for_day', $for); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.home_savings.show', $homeSaving) }}" class="btn-link !px-0">← {{ $homeSaving->name() }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($homeSaving->kind === 'goal')<p class="help mb-3 max-w-2xl">{{ $w('apart') }}</p>@endif
    <form method="POST" action="{{ route('panel.home_savings.pay.store', $homeSaving) }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form', 'form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <x-form.number name="amount" :label="$f('amount')" :value="$sum ? Money::toTaka((int) $sum) : null" class="text-lg" required />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required />
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            @if ($days !== [])<div><label for="for_day" class="label">{{ $f('for_day') }}</label><select id="for_day" name="for_day" class="input"><option value="">{{ $w('no_instalment') }}</option>@foreach ($days as $day)<option value="{{ $day }}" @selected($picked === $day)>{{ Display::date(CarbonImmutable::parse($day)) }}</option>@endforeach</select>@error('for_day')<p class="error">{{ $message }}</p>@enderror</div>@endif
            <x-form.text name="words" :label="$f('words')" maxlength="300" />
        </div>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
