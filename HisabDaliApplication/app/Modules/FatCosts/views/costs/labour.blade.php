{{-- M59.02 A wage or bill shared over the animals by their days: look, then write. Needs $today, $from, $to, $values, $shares, $accounts, $wage, $payments, $payment, $formKey. Added by hand (batch 36). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('fat_costs.labour.title')">
    <a href="{{ route('panel.fat_costs.index') }}" class="btn-link !px-0">← {{ __('fat_costs.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('fat_costs.labour.title') }}</h1>
    <p class="mb-2 max-w-2xl text-sm text-gray-600">{{ __('fat_costs.labour.intro') }}</p>
    <p class="mb-3 max-w-2xl text-sm text-amber-900">{{ __('fat_costs.labour.once') }}</p>
    <form method="GET" action="{{ route('panel.fat_costs.labour') }}" class="card mb-4 grid max-w-3xl grid-cols-2 gap-3">
        <div class="col-span-2"><x-form.select name="account_id" :label="__('fat_costs.fields.account_id')" :options="$accounts" :value="$values['account_id'] ?? $wage" :help="__('fat_costs.labour.account_help')" required /></div>
        <div class="col-span-2 sm:col-span-1"><x-form.number name="amount" :label="__('fat_costs.fields.amount')" :value="$values['amount'] ?? null" class="text-lg" required /></div>
        <div class="hidden sm:block"></div>
        <x-form.date name="from" :label="__('fat_costs.fields.from')" :value="$from" :max="$today" required /><x-form.date name="to" :label="__('fat_costs.fields.to')" :value="$to" :max="$today" required />
        <div class="col-span-2"><button type="submit" class="btn-secondary">{{ __('fat_costs.labour.look') }}</button></div>
    </form>
    @if ($shares === [])<p class="card max-w-3xl text-sm text-gray-700">{{ __('fat_costs.errors.none') }}</p>
    @elseif ($shares !== null)
        <section class="card mb-4 max-w-3xl text-sm" aria-label="{{ __('fat_costs.labour.shares') }}"><h2 class="font-semibold">{{ __('fat_costs.labour.shares') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100">@foreach ($shares as $s)<li class="flex justify-between gap-3 py-2"><span class="min-w-0">{{ $s['name'] }}<span class="block text-xs text-gray-500">{{ __('fat_costs.labour.days', ['n' => Display::number($s['days'])]) }}</span></span><strong class="shrink-0">{{ Money::show($s['paisa']) }}</strong></li>@endforeach
                <li class="flex justify-between gap-3 py-2 font-semibold"><span>{{ __('fat_costs.total') }}</span><span>{{ Money::show($values['amount_paisa']) }}</span></li></ul>
            @if (collect($shares)->contains(fn ($s) => $s['unit'] === null))<p class="help">{{ __('fat_costs.labour.gone_help') }}</p>@endif
            <form method="POST" action="{{ route('panel.fat_costs.labour.store') }}" class="mt-3 space-y-3" novalidate>
                @csrf
                @foreach (['form_key' => old('form_key', $formKey), 'account_id' => $values['account_id'], 'amount' => $values['amount'], 'from' => $values['from'], 'to' => $values['to']] as $hidden => $value)<input type="hidden" name="{{ $hidden }}" value="{{ $value }}">@error($hidden)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
                <div class="grid gap-3 sm:grid-cols-2"><x-form.date name="done_on" id="paid_on" :label="__('fat_costs.fields.done_on')" :value="$today" :max="$today" required /><x-form.select name="payment_account_id" :label="__('fat_costs.fields.payment_account_id')" :options="$payments" :value="$payment" required /></div>
                <x-form.text name="note" :label="__('fat_costs.fields.note')" maxlength="150" />
                <button type="submit" class="btn-primary">{{ __('fat_costs.labour.write') }}</button>
            </form></section>
    @endif
</x-layouts.panel>
