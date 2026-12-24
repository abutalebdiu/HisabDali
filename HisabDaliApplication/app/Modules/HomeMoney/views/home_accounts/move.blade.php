{{-- M52.05 Move money between two own accounts. Needs $places, $way, $from, $to. Added by hand (batch 32). --}}
@php
    use App\Modules\Ledger\Support\Money;
    $w = fn (string $k, array $v = []) => __('home_accounts.move.'.$k, $v);
    $options = collect($places)->mapWithKeys(fn (array $p) => [(string) $p['account']->getKey() => $p['account']->label().' ('.Money::signed($p['balance']).')'])->all();
@endphp
<x-layouts.panel :title="$w('title')">
    <a href="{{ route('panel.home_accounts.index') }}" class="btn-link !px-0 text-sm">← {{ __('home_accounts.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <div class="mb-3 flex gap-2 overflow-x-auto pb-1" role="group">
        @foreach (['withdraw', 'cash_out', 'cash_in', 'deposit', 'send'] as $k)<a href="{{ route('panel.home_accounts.move', ['way' => $k]) }}" @if ($k === $way) aria-current="page" @endif @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $way, 'border-gray-200 text-gray-700' => $k !== $way])>{{ $w('ways.'.$k) }}</a>@endforeach
    </div>
    <form method="POST" action="{{ route('panel.home_accounts.move.save') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', (string) \Illuminate\Support\Str::uuid()) }}">
        <x-form.number name="amount" :label="$w('fields.amount')" class="!py-3 !text-2xl font-semibold" required />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="from" :label="$w('fields.from')" :value="$from" :options="$options" required />
            <x-form.select name="to" :label="$w('fields.to')" :value="$to" :options="$options" required />
        </div>
        <x-form.number name="charge" :label="$w('fields.charge')" :help="$w('charge_help')" />
        <x-form.date name="day" :label="$w('fields.day')" :value="now('Asia/Dhaka')->toDateString()" required />
        <x-form.text name="words" :label="$w('fields.words')" maxlength="300" />
        <button type="submit" class="btn-primary w-full justify-center !py-3 !text-base sm:w-auto">{{ $w('do') }}</button>
    </form>
</x-layouts.panel>
