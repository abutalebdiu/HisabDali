{{-- M42.04 Commission still to be given and what was given (/panel/salon_commission/payments). Needs $open (staff id => paisa), $staff, $one, $accounts, $account, $payments, $today, $formKey. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $may = \App\Support\Access\Access::allows('service.salon.commission.pay'); $chosen = old('staff_id', $one); $owed = $staff->filter(fn ($s) => $open[$s->id] > 0); @endphp
<x-layouts.panel :title="__('salon_commission.pay.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salon_commission.pay.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('salon_commission.pay.intro') }}</p>
    @include('salon_commission::partials.nav', ['at' => 'payments'])
    @error('reason')<p class="card error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($staff->isEmpty())<p class="card mb-4 text-gray-600">{{ __('salon_commission.pay.none_open') }}</p>
    @else
        <ul class="card mb-4 max-w-2xl divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($staff as $s)<li class="flex items-center justify-between gap-3 px-4 py-2.5"><span class="font-medium">{{ $s->name }}</span><span class="text-right">@if ($open[$s->id] > 0){{ __('salon_commission.pay.left', ['sum' => Money::show($open[$s->id])]) }}@if ($may) <a href="{{ route('panel.salon_commission.payments', ['staff' => $s->id]) }}#pay" class="btn-link">{{ __('salon_commission.pay.give') }}</a>@endif @else{{ __('salon_commission.pay.less', ['sum' => Money::show(-$open[$s->id])]) }}@endif</span></li>@endforeach
        </ul>
    @endif
    @if ($may && $owed->isNotEmpty())
        <form id="pay" method="POST" action="{{ route('panel.salon_commission.payments.store') }}" class="card mb-4 max-w-2xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <h2 class="font-semibold">{{ __('salon_commission.pay.give') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="staff_id" :label="__('salon_commission.columns.name')" :options="$owed->mapWithKeys(fn ($s) => [$s->id => $s->name.' · '.Money::show($open[$s->id])])->all()" :value="$chosen" required />
                <x-form.number name="amount" :label="__('salon_commission.fields.amount')" :value="$one ? Money::toTaka($open[$one]) : null" required :help="__('salon_commission.pay.most')" />
                <x-form.select name="account_id" :label="__('salon_commission.fields.account_id')" :options="$accounts" :value="$account" required />
                <x-form.date name="day" :label="__('salon_commission.fields.day')" :value="$today" :max="$today" required />
            </div>
            <x-form.text name="note" :label="__('salon_commission.fields.note')" maxlength="200" />
            <button type="submit" class="btn-primary">{{ __('salon_commission.pay.give') }}</button>
        </form>
    @endif
    <section class="card max-w-2xl !p-0 text-sm" aria-labelledby="given-title"><h2 id="given-title" class="px-4 pt-3 font-semibold">{{ __('salon_commission.pay.given') }}</h2>
        @if ($payments->isEmpty())<p class="px-4 py-3 text-gray-600">{{ __('salon_commission.pay.none_given') }}</p>@endif
        <ul class="divide-y divide-gray-100">
            @foreach ($payments as $p)
                @php $stands = $p->voucher->isPosted(); @endphp
                <li class="px-4 py-2.5"><div class="flex items-start justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ $p->staff->name }}</span><span class="block text-xs text-gray-600">{{ Display::date($p->paid_on) }} · <a href="{{ route('panel.vouchers.show', $p->voucher) }}" class="hover:underline">{{ Display::digits((string) $p->voucher->number) }}</a>@if ($p->voucher->notes) · {{ $p->voucher->notes }}@endif</span></span><span @class(['shrink-0 font-semibold', 'text-gray-400 line-through' => ! $stands])>{{ Money::show($p->amount_paisa) }}</span></div>
                    @if (! $stands)<p class="text-xs text-gray-600">{{ __('salon_commission.pay.undone') }}: {{ $p->voucher->reversal_reason }}</p>
                    @elseif ($may)<details class="mt-1"><summary class="cursor-pointer text-xs text-emerald-800">{{ __('salon_commission.pay.undo') }}</summary><form method="POST" action="{{ route('panel.salon_commission.payments.undo', $p) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><label class="label" for="reason-{{ $p->id }}">{{ __('salon_commission.fields.reason') }}</label><input id="reason-{{ $p->id }}" name="reason" class="input" maxlength="250"></div><button type="submit" class="btn-secondary">{{ __('salon_commission.pay.undo') }}</button></form></details>@endif</li>
            @endforeach
        </ul></section>
    <div class="mt-4">{{ $payments->links() }}</div>
</x-layouts.panel>
