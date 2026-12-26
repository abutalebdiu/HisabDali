{{--
    M30.02 One buying, selling, eating at home or giving away. Works without
    javascript; the small script only shows the total. Needs $kind, $key,
    $holder, $unit, $batch, $whats, $what, $heads, $fish, $kinds, $rows,
    $counted, $wait, $parties, $party, $mayParty, $payments, $payment, $formKey.
    Added by hand (batch 25).
--}}
@php
    use App\Modules\LivestockBooks\Models\LivestockTrade; use App\Modules\LivestockBooks\Support\Waiting; use App\Support\Display;
    $today = now('Asia/Dhaka')->toDateString(); $money = in_array($kind, [LivestockTrade::BUY, LivestockTrade::SALE], true);
    $who = $holder?->label ?? __('livestock_books.together_'.$what);
    $name = fn (string $w) => $w === 'heads' ? __('livestock_books.what_heads.'.$unit->form) : __('livestock_books.what.'.$w);
    $filled = collect((array) old('lines', []))->keys()->contains(fn ($i) => (int) $i >= $rows[0]);
    $waits = $wait !== [] || $errors->has('wait_ok') || $errors->has('wait_reason') || old('wait_ok');
@endphp
<x-layouts.panel :title="__('livestock_books.new.'.$kind)">
    <a href="{{ route('panel.livestock_books.trades.index') }}" class="btn-link !px-0">← {{ __('livestock_books.trades_title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('livestock_books.new.'.$kind) }}</h1>
    <p class="mb-3 text-sm text-gray-600">{{ $who }}@if ($batch) · {{ __($holder->heads->estimated ? 'livestock_books.about' : 'livestock_books.alive', ['n' => Display::number($holder->alive)]) }}@endif · <a href="{{ route('panel.livestock_books.trades.create', ['kind' => $kind]) }}" class="underline">{{ __('livestock_books.change') }}</a></p>
    @if (count($whats) > 1)
        <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('livestock_books.choose_what') }}">@foreach ($whats as $w)<a href="{{ route('panel.livestock_books.trades.create', ['kind' => $kind, 'of' => $key, 'what' => $w]) }}" @if ($w === $what) aria-current="true" @endif @class(['rounded-full border px-4 py-2', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $w === $what, 'border-gray-200 bg-white text-gray-600' => $w !== $what])>{{ $name($w) }}</a>@endforeach</nav>
    @endif
    @if ($waits)<div class="card mb-4 max-w-3xl border-red-300 text-sm text-red-800" role="alert">{{ $wait !== [] ? __('livestock_books.wait_warning', ['who' => Waiting::text($wait)]) : $errors->first('wait_ok') }}</div>@endif

    <form method="POST" action="{{ route('panel.livestock_books.trades.store') }}" class="max-w-3xl space-y-4" novalidate data-trade>
        @csrf
        @foreach (['form_key' => old('form_key', $formKey), 'kind' => $kind, 'of' => $key, 'what' => $what] as $hidden => $value)<input type="hidden" name="{{ $hidden }}" value="{{ $value }}">@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @foreach (['unit', 'batch', 'heads', 'form'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach

        <section class="card space-y-3" aria-label="{{ __('livestock_books.parts.what') }}">
            <div class="sm:w-1/2"><x-form.date name="done_on" :label="__('livestock_books.fields.done_on')" :value="$today" :max="$today" required /></div>
            @if ($counted !== null)
                <fieldset><legend class="label">{{ __('livestock_books.fields.counted') }}</legend>
                    @foreach (['1' => 'yes', '0' => 'no'] as $value => $word)<label class="mt-1 flex items-start gap-2 text-sm"><input type="radio" name="counted" value="{{ $value }}" class="mt-0.5 h-5 w-5" @checked((string) old('counted', $counted ? '1' : '0') === (string) $value)> {{ __('livestock_books.counted.'.$word) }}</label>@endforeach
                    @error('counted')<p class="error">{{ $message }}</p>@enderror</fieldset>
            @elseif ($kind === LivestockTrade::BUY)<p class="help">{{ __('livestock_books.help.buy_animal') }}</p>@endif
            @error('lines')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if ($heads && $unit->isAnimal())<input type="hidden" name="lines[0][heads]" value="1">@endif
            @include('livestock_books::trades._rows', ['from' => 0, 'until' => $rows[0]])
            @if ($rows[1] > $rows[0])<details @if ($filled) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-700">+ {{ __('livestock_books.more_rows') }}</summary><div class="mt-3 space-y-3">@include('livestock_books::trades._rows', ['from' => $rows[0], 'until' => $rows[1]])</div></details>@endif
            @if ($kind === LivestockTrade::HOME)<p class="help">{{ __('livestock_books.help.home') }}</p>@elseif ($kind === LivestockTrade::GIVE)<p class="help">{{ __('livestock_books.help.give') }}</p>@else<p class="help">{{ __($heads ? 'livestock_books.help.rate' : 'livestock_books.help.rate_unit') }}</p>@endif
            @if ($fish)<p class="help">{{ __('livestock_books.help.fish') }}</p>@endif
            <p class="hidden font-semibold" data-total data-word="{{ __('livestock_books.trade.total') }}" aria-live="polite"></p>
        </section>

        @if ($waits)
            <fieldset class="card space-y-3 border-red-300"><legend class="float-left mb-1 w-full font-semibold">{{ __('livestock_books.parts.wait') }}</legend>
                @if ($unit === null && $what === 'milk')<label class="clear-both flex items-start gap-2 text-sm"><input type="checkbox" name="kept" value="1" class="mt-0.5 h-5 w-5" @checked(old('kept'))> {{ __('livestock_books.fields.kept') }}</label><p class="help">{{ __('livestock_books.help.kept') }}</p>@endif
                <label class="clear-both flex items-start gap-2 text-sm"><input type="checkbox" name="wait_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('wait_ok'))> {{ __('livestock_books.fields.wait_ok') }}</label>
                <x-form.text name="wait_reason" :label="__('livestock_books.fields.wait_reason')" maxlength="200" /></fieldset>
        @endif

        @if ($money)
            <fieldset class="card space-y-3"><legend class="float-left mb-1 w-full font-semibold">{{ __('livestock_books.parts.pay') }}</legend>
                <div class="clear-both flex flex-wrap gap-2 text-sm">@foreach (['now', 'part', 'due'] as $pay)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('livestock_books.pays.'.$kind.'.'.$pay) }}</label>@endforeach</div>
                @error('pay')<p class="error">{{ $message }}</p>@enderror
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-form.select name="payment_account_id" :label="__('livestock_books.fields.payment_account_id')" :options="$payments" :value="$payment" />
                    <x-form.number name="paid" :label="__('livestock_books.fields.paid')" />
                    <x-form.select name="party_id" :label="__('livestock_books.fields.party_id_'.$kind)" :options="$parties" :value="$party" :help="__('livestock_books.help.party')" />
                    @if ($mayParty)<x-form.text name="party_name" :label="__('livestock_books.fields.party_name')" maxlength="100" />@endif
                </div>
            </fieldset>
            <details class="card" @if ($errors->has('commission') || $errors->has('transport') || old('commission') || old('transport')) open @endif><summary class="cursor-pointer font-semibold">{{ __('livestock_books.parts.extra') }}</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    @if ($kind === LivestockTrade::SALE)<x-form.number name="commission" :label="__('livestock_books.fields.commission')" :help="__('livestock_books.help.commission')" />@endif
                    <x-form.number name="transport" :label="__('livestock_books.fields.transport')" :help="__('livestock_books.help.transport')" />
                </div>
            </details>
        @elseif ($kind === LivestockTrade::GIVE)
            <section class="card grid gap-3 sm:grid-cols-2"><x-form.select name="party_id" :label="__('livestock_books.fields.party_id_sale')" :options="$parties" :value="$party" /></section>
        @endif
        <section class="card"><x-form.text name="note" :label="__('livestock_books.fields.note')" maxlength="300" /></section>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
    <script>
        (() => {
            const form = document.querySelector('[data-trade]'), out = form?.querySelector('[data-total]');
            if (!out) return;
            const n = (el) => el ? parseFloat(el.value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0 : 0;
            const show = () => {
                let sum = 0;
                for (let i = 0; i < {{ $rows[1] }}; i++) {
                    const f = (k) => form.querySelector('[name="lines[' + i + '][' + k + ']"]');
                    sum += n(f('amount')) || n(f('rate')) * (n(f('qty')) || n(f('heads')) || 0);
                }
                out.classList.toggle('hidden', sum <= 0);
                out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
            };
            form.addEventListener('input', show); show();
        })();
    </script>
</x-layouts.panel>
