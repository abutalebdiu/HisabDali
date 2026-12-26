{{-- M61.03 Rent paid ahead: take it, and give back what no bill needed. Needs $rows (by farmer), $party, $parties, $payments, $payment, $today, $formKey, $mayManage. Added by hand (batch 37). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('cold_rents.advance')">
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('cold_rents.advance') }}</h1>
    @include('cold_lots::partials.nav', ['at' => 'rents'])
    @include('cold_rents::partials.ways', ['on' => 'advances'])
    <p class="mb-4 max-w-2xl text-sm text-gray-700">{{ __('cold_rents.help.advance') }}</p>
    @if ($mayManage)
        <form method="POST" action="{{ route('panel.cold_rents.advance') }}" class="card mb-6 grid max-w-2xl gap-4 sm:grid-cols-2" novalidate>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            <x-form.select name="party_id" :label="__('cold_rents.fields.party_id')" :options="['' => __('cold_lots.choose')] + $parties" :value="$party" required />
            <x-form.number name="amount" :label="__('cold_rents.fields.amount')" class="text-lg" required />
            <x-form.select name="payment_account_id" :label="__('cold_rents.fields.payment_account_id')" :options="$payments" :value="$payment" required />
            <x-form.date name="day" :label="__('cold_rents.fields.day')" :value="$today" :max="$today" required />
            <div class="sm:col-span-2"><x-form.text name="note" :label="__('cold_rents.fields.note')" maxlength="200" /></div>
            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('cold_rents.take_advance') }}</button></div>
        </form>
    @endif
    <h2 class="mb-2 text-lg font-semibold">{{ __('cold_rents.ahead') }}</h2>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('cold_rents.ahead_none') }}</p>@endif
    <ul class="space-y-3">
        @foreach ($rows as $id => $of)
            <li class="card max-w-2xl">
                <div class="flex items-start justify-between gap-3">@if (\App\Support\Access\Access::allows('agri.rice_mill.storage.view'))<a href="{{ route('panel.cold_lots.farmer', $id) }}" class="font-semibold underline decoration-gray-300">{{ $of->first()['voucher']->party?->name }}</a>@else<span class="font-semibold">{{ $of->first()['voucher']->party?->name }}</span>@endif<span class="font-semibold">{{ Money::show((int) $of->sum('rest')) }}</span></div>
                <p class="text-sm text-gray-600">@foreach ($of as $r){{ $loop->first ? '' : ', ' }}{{ $r['voucher']->number }} ({{ Display::date($r['voucher']->voucher_date) }})@endforeach</p>
                @if ($mayManage)
                    <details class="mt-2"><summary class="cursor-pointer text-sm underline">{{ __('cold_rents.give_back') }}</summary>
                        <form method="POST" action="{{ route('panel.cold_rents.back', $id) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf
                            <input type="hidden" name="day" value="{{ $today }}">
                            <select name="payment_account_id" class="input max-w-48" aria-label="{{ __('cold_rents.fields.from_account') }}">@foreach ($payments as $k => $name)<option value="{{ $k }}" @selected($k === $payment)>{{ $name }}</option>@endforeach</select>
                            <button type="submit" class="btn-secondary">{{ __('cold_rents.give_back_n', ['n' => Money::show((int) $of->sum('rest'))]) }}</button></form></details>
                @endif
            </li>
        @endforeach
    </ul>
</x-layouts.panel>
