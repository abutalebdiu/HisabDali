{{-- M66.03 Money of a paid bill whose goods came back: set against another bill, or given back. Needs $school, $dues, $mayTake, $mayBack, $accounts, $cash, $formKey. Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; $mine = old('form_key') !== null; $bills = array_column(array_map(fn (array $r) => $r + ['label' => $r['number'].' · '.Money::show($r['open'])], $dues['bills']), 'label', 'voucher_id'); @endphp
<section id="free" class="card mb-4 border border-emerald-200 bg-emerald-50">
    <p class="font-semibold">{{ __('school_orders.free.there', ['sum' => Money::show($dues['free'])]) }}</p>
    <p class="mt-1 text-sm text-gray-700">{{ __('school_orders.free.help') }}</p>
    @if ($bills === [])<p class="mt-1 text-sm text-gray-700">{{ __('school_orders.free.no_bill') }}</p>@endif
    <div class="mt-3 grid gap-3 sm:grid-cols-2 print:hidden">
        @if ($mayTake && $bills !== [])
            <details @if ($mine && old('how') === 'set') open @endif><summary class="btn-primary inline-block cursor-pointer !py-3">{{ __('school_orders.free.set') }}</summary><form method="POST" action="{{ route('panel.schools.free', $school->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $formKey }}"><input type="hidden" name="how" value="set">
                <x-form.select name="bill" :label="__('school_orders.free.bill')" :options="$bills" :placeholder="__('school_orders.free.oldest')" /><x-form.number name="amount" id="free_set" :label="__('school_orders.free.amount')" :decimals="2" :help="__('school_orders.free.amount_help')" /><button type="submit" class="btn-primary !py-3">{{ __('school_orders.free.set') }}</button></form></details>
        @endif
        @if ($mayBack)
            <details @if ($mine && old('how') === 'back') open @endif><summary class="btn-secondary inline-block cursor-pointer !py-3">{{ __('school_orders.free.back') }}</summary><form method="POST" action="{{ route('panel.schools.free', $school->id) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ (string) \Illuminate\Support\Str::uuid7() }}"><input type="hidden" name="how" value="back">
                <x-form.number name="amount" id="free_back" :label="__('school_orders.free.amount')" :decimals="2" :help="__('school_orders.free.amount_help')" /><x-form.select name="account_id" :label="__('school_orders.free.account')" :options="$accounts" :value="$cash" /><button type="submit" class="btn-secondary !py-3">{{ __('school_orders.free.back') }}</button></form></details>
        @endif
    </div>
</section>
