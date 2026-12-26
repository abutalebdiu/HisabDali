{{-- M57.05 One bill shared over the flocks by birds and days: look, then write. Needs $today, $from, $to, $values, $shares, $accounts, $payments, $payment, $formKey. Added by hand (batch 35). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('poultry_profit.share.title')">
    <a href="{{ route('panel.poultry_profit.index') }}" class="btn-link !px-0">← {{ __('poultry_profit.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('poultry_profit.share.title') }}</h1>
    <p class="mb-3 max-w-2xl text-sm text-gray-600">{{ __('poultry_profit.share.intro') }}</p>
    <form method="GET" action="{{ route('panel.poultry_profit.share') }}" class="card mb-4 grid max-w-3xl grid-cols-2 gap-3">
        <div class="col-span-2"><x-form.select name="account_id" :label="__('poultry_profit.fields.account_id')" :options="$accounts" :value="$values['account_id'] ?? null" :help="__('poultry_profit.share.account_help')" required /></div>
        <div class="col-span-2 sm:col-span-1"><x-form.number name="amount" :label="__('poultry_profit.fields.amount')" :value="$values['amount'] ?? null" class="text-lg" required /></div>
        <x-form.date name="from" :label="__('poultry_profit.fields.from')" :value="$from" :max="$today" required /><x-form.date name="to" :label="__('poultry_profit.fields.to')" :value="$to" :max="$today" required />
        <div class="col-span-2"><button type="submit" class="btn-secondary">{{ __('poultry_profit.share.look') }}</button></div>
    </form>
    @if ($shares === [])<p class="card max-w-3xl text-sm text-gray-700">{{ __('poultry_profit.share.none') }}</p>
    @elseif ($shares !== null)
        <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('poultry_profit.share.shares') }}"><h2 class="font-semibold">{{ __('poultry_profit.share.shares') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($shares as $s)<li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $s['name'] }}<span class="block text-xs text-gray-500">{{ __('poultry_profit.share.bird_days', ['n' => Display::number($s['bird_days'])]) }}</span></span><strong class="shrink-0">{{ Money::show($s['paisa']) }}</strong></li>@endforeach
                <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('poultry_profit.total') }}</span><span>{{ Money::show($values['amount_paisa']) }}</span></li></ul>
            @if (collect($shares)->contains(fn ($s) => $s['batch'] === null))<p class="help">{{ __('poultry_profit.share.gone_help') }}</p>@endif
            <p class="mt-2 text-amber-900">{{ __('poultry_profit.share.once') }}</p>
            <form method="POST" action="{{ route('panel.poultry_profit.share.store') }}" class="mt-3 space-y-3" novalidate>
                @csrf
                @foreach (['form_key' => old('form_key', $formKey), 'account_id' => $values['account_id'], 'amount' => $values['amount'], 'from' => $values['from'], 'to' => $values['to']] as $hidden => $value)<input type="hidden" name="{{ $hidden }}" value="{{ $value }}">@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="done_on" id="paid_on" :label="__('poultry_profit.fields.done_on')" :value="$today" :max="$today" required /><x-form.select name="payment_account_id" :label="__('poultry_profit.fields.payment_account_id')" :options="$payments" :value="$payment" required /></div>
                <x-form.text name="note" :label="__('poultry_profit.fields.note')" maxlength="150" />
                <button type="submit" class="btn-primary">{{ __('poultry_profit.share.write') }}</button>
            </form></section>
    @endif
</x-layouts.panel>
