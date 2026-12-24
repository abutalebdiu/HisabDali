{{-- M52.03 Money out of a saving: first what happened, then the sums of the paper. Needs what HomeSavingController::back() gives. Added by hand (batch 32). --}}
@php use App\Modules\HomeSavings\Support\Savings; use App\Modules\Ledger\Support\Money; $w = fn (string $k, array $v = []) => __('home_savings.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $homeSaving->name().': '.$w($way ? 'ways.'.$way : 'back'); $paper = $homeSaving->kind !== 'goal'; @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $way ? route('panel.home_savings.back', $homeSaving) : route('panel.home_savings.show', $homeSaving) }}" class="btn-link !px-0">← {{ $way ? $w('back') : $homeSaving->name() }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $w('held') }}: <strong class="tabular-nums">{{ Money::show($held) }}</strong></p>
    @if ($way === null)
        <div class="grid max-w-2xl gap-3 sm:grid-cols-2">@foreach ($paper ? Savings::WAYS : ['part', 'all'] as $one)<a href="{{ route('panel.home_savings.back', [$homeSaving, 'way' => $one]) }}" class="card block hover:bg-gray-50"><span class="block text-lg font-semibold text-emerald-800">{{ $w('ways.'.$one) }}</span><span class="block text-sm text-gray-600">{{ $w('way_text.'.$one) }}</span></a>@endforeach</div>
    @else
        <form method="POST" action="{{ route('panel.home_savings.back.store', $homeSaving) }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="way" value="{{ $way }}"><input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['form', 'form_key', 'way'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($paper)<p class="help">{{ $w($way === 'renew' ? 'renew_help' : 'help.paper') }}</p>@endif
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($way === 'renew')<x-form.date name="until_on" :label="$w('renew_until')" required />@endif
                @if ($way === 'part')<x-form.number name="principal" :label="$f('principal')" class="text-lg" required />@endif
                @if ($way === 'renew')<x-form.number name="got" :label="$f('got')" />
                @else<x-form.number name="got" :label="$f('got')" class="text-lg" :value="$way === 'all' && ! $paper ? Money::toTaka($held) : null" required />@endif
                <x-form.select name="account_id" :label="$f('into')" :options="$accounts" :value="$account" />
                <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
                @if ($paper)
                    <x-form.number name="profit" :label="$f('profit')" :help="$way === 'renew' ? null : $w('help.profit')" />
                    <x-form.number name="tax" :label="$f('tax')" />
                    <x-form.number name="charge" :label="$f('charge')" :help="$way === 'all' ? $w('help.charge') : null" />
                @endif
                <x-form.text name="words" :label="$f('words')" maxlength="300" />
            </div>
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
