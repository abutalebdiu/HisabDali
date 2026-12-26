{{-- M64.03 One delivery: goods, vehicle, steps, hire. Needs $d, $lines, $mayManage, $mayMoney, $late and forms(). Written by hand (batch 38). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\SiteDeliveries\Support\DeliveryBook; use App\Modules\Vouchers\Support\VoucherAccess; use App\Support\Display;
    $hire = DeliveryBook::hireOf($d); $charge = DeliveryBook::chargeOf($d); $hasHire = $hire + $charge > 0 || $d->hire_by === 'customer';
    $time = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka')).', '.Display::digits($at->copy()->timezone('Asia/Dhaka')->format('h:i A'));
    $what = array_filter([__('site_deliveries.show.from') => __('site_deliveries.sources.'.$d->source), __('site_deliveries.show.vehicle') => $d->vehicleLabel(), __('site_deliveries.show.driver') => $d->driverLabel(), __($d->state === 'arrived' && $d->challan->received_by ? 'site_deliveries.show.received' : 'site_deliveries.show.receives') => $d->challan->received_by ?: $d->challan->delivered_to_name, __('site_deliveries.show.left_at') => $d->left_at ? $time($d->left_at) : null, __('site_deliveries.show.arrived_at') => $d->arrived_at ? $time($d->arrived_at) : null, __('site_deliveries.fields.note') => $d->note, __('site_deliveries.show.why') => $d->cancelled_word]);
@endphp
<x-layouts.panel :title="$d->site->name.' · '.$d->challan->number">
    <a href="{{ route('panel.site_deliveries.index') }}" class="btn-link !px-0">← {{ __('site_deliveries.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-start justify-between gap-2"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $d->site->name }}</h1><p class="text-sm text-gray-600">{{ $d->site->party?->name }} · {{ $d->challan->number }}</p></div><p class="text-right"><span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium">{{ __('site_deliveries.states.'.$d->state) }}</span><span @class(['mt-1 block text-sm', 'font-medium text-red-700' => $late])>{{ Display::date($d->day) }}@if ($late) · {{ __('site_deliveries.late') }}@endif</span></p></div>
    <div class="mb-4 flex flex-wrap items-start gap-2 print:hidden">
        @if ($mayManage && $d->state === 'planned')<form method="POST" action="{{ route('panel.site_deliveries.leave', $d->id) }}">@csrf<button type="submit" class="btn-primary !py-3">{{ __('site_deliveries.buttons.leave') }}</button></form>@endif
        <a href="{{ route('panel.site_deliveries.slip', $d->id) }}" target="_blank" rel="noopener" class="btn-secondary !py-3">{{ __('site_deliveries.buttons.slip') }}</a>
        @if ($d->site->party?->mobile)@allowed('core.party.party.view')<a href="{{ route('panel.site_deliveries.slip', ['delivery' => $d->id, 'mobile' => 1]) }}" target="_blank" rel="noopener" class="btn-link !py-3">{{ __('site_deliveries.buttons.slip_mobile') }}</a>@endallowed @endif
    </div>
    <div class="grid max-w-4xl gap-4 lg:grid-cols-2">
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('site_deliveries.show.goods') }}</h2>
            <ul class="divide-y divide-gray-100">@foreach ($lines as $l)<li class="flex justify-between gap-3 py-2"><span>{{ $l['name'] }}</span><span class="text-right font-medium">{{ $l['qty'] }}@if ($l['beside'])<span class="block text-xs font-normal text-gray-600">{{ $l['beside'] }}</span>@endif</span></li>@endforeach</ul>
            <dl class="mt-2 space-y-1 border-t border-gray-100 pt-2 text-sm">@foreach ($what as $k => $v)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $k }}</dt><dd class="text-right">{{ $v }}</dd></div>@endforeach</dl>
            <p class="mt-3 flex flex-wrap gap-3 text-sm">@if (VoucherAccess::canView('sale'))<a href="{{ route('panel.sales.show', $d->sale_voucher_id) }}" class="btn-link !px-0">{{ __('site_deliveries.show.sale') }} {{ $d->sale->number }}</a>@endif @if ($d->purchase && VoucherAccess::canView('purchase'))<a href="{{ route('panel.purchases.show', $d->purchase_voucher_id) }}" class="btn-link !px-0">{{ __('site_deliveries.show.purchase') }} {{ $d->purchase->number }}</a>@endif @allowed('core.sales.challan.view')<a href="{{ route('panel.challans.show', $d->challan_id) }}" class="btn-link !px-0">{{ __('site_deliveries.buttons.challan') }}</a>@if ($d->challan->hasProof())<a href="{{ route('panel.challans.proof', $d->challan_id) }}" target="_blank" rel="noopener" class="btn-link !px-0">{{ __('site_deliveries.show.photo') }}</a>@endif @endallowed</p>
        </section>
        <section class="card"><h2 class="mb-2 font-semibold">{{ __('site_deliveries.hire.title') }}</h2>
            @if (! $hasHire)<p class="text-sm text-gray-600">{{ __($d->hire_by === null ? 'site_deliveries.hire.none' : 'site_deliveries.hire.gone') }}</p>@endif
            @if ($d->hire_by === 'customer')<p>{{ __('site_deliveries.hire.direct', ['sum' => $d->hire_paisa > 0 ? Money::show($d->hire_paisa) : '—']) }}</p>@endif
            <dl class="space-y-1 text-sm">
                @if ($hire > 0)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $d->hireVoucher->due_paisa > 0 ? __('site_deliveries.hire.owed', ['name' => $d->hireVoucher->party?->name]) : __('site_deliveries.hire.paid') }}</dt><dd>{{ Money::show($hire) }}</dd></div>@endif
                @if ($charge > 0)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ __('site_deliveries.hire.charged') }}</dt><dd>{{ Money::show($charge) }}</dd></div><div class="flex justify-between gap-3 border-t border-gray-100 pt-1 font-medium"><dt>{{ __($charge >= $hire ? 'site_deliveries.hire.more' : 'site_deliveries.hire.less') }}</dt><dd>{{ Money::show(abs($charge - $hire)) }}</dd></div>@endif
            </dl>
            @if ($mayMoney && $d->state !== 'cancelled')
                @if ($d->hire_voucher_id === null && $d->hire_sale_id === null && $d->hire_by !== 'customer')
                    <details class="mt-3 print:hidden" @if ($errors->hasAny(['hire_by', 'hire', 'charge', 'hire_account_id', 'hire_party_id', 'over', 'override_reason'])) open @endif><summary class="cursor-pointer font-medium text-emerald-700">{{ __('site_deliveries.hire.write') }}</summary><form method="POST" action="{{ route('panel.site_deliveries.hire', $d->id) }}" class="mt-3 space-y-3" novalidate>@csrf @include('site_deliveries::partials.hire')<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
                @elseif ($d->hire_by !== null)
                    <details class="mt-3 text-sm print:hidden"><summary class="cursor-pointer text-gray-600">{{ __('site_deliveries.hire.back') }}</summary><form method="POST" action="{{ route('panel.site_deliveries.unhire', $d->id) }}" class="mt-2 space-y-2" novalidate>@csrf @method('DELETE')<x-form.text name="reason" id="unhire_reason" :label="__('site_deliveries.fields.reason')" maxlength="200" required /><button type="submit" class="btn-secondary">{{ __('site_deliveries.hire.back') }}</button></form></details>
                @endif
            @endif
        </section>
        @if ($mayManage && $d->isRunning())
            <section class="card print:hidden"><h2 class="mb-2 font-semibold">{{ __('site_deliveries.buttons.arrive') }}</h2>
                <form method="POST" action="{{ route('panel.site_deliveries.arrive', $d->id) }}" enctype="multipart/form-data" class="space-y-3" novalidate>@csrf<x-form.text name="received_by" :label="__('challans.received_by')" :value="$d->challan->delivered_to_name" maxlength="80" />
                    <div><label for="proof" class="label">{{ __('challans.proof') }}</label><input id="proof" type="file" name="proof" accept="image/*,application/pdf" class="input"><p class="help">{{ __('site_deliveries.help.photo') }}</p>@error('proof')<p class="error">{{ $message }}</p>@enderror</div><button type="submit" class="btn-primary !py-3">{{ __('site_deliveries.buttons.arrive') }}</button></form></section>
            <details class="card print:hidden" @if ($errors->hasAny(['day', 'vehicle', 'driver_party_id'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('site_deliveries.buttons.change') }}</summary><form method="POST" action="{{ route('panel.site_deliveries.update', $d->id) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT') @include('site_deliveries::partials.vehicle')<button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form></details>
        @endif
        @if ($mayManage && $d->state !== 'cancelled')
            <details class="card print:hidden"><summary class="cursor-pointer font-semibold text-rose-700">{{ __('site_deliveries.buttons.cancel') }}</summary><form method="POST" action="{{ route('panel.site_deliveries.cancel', $d->id) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-sm text-gray-600">{{ __($d->isStraight() ? 'site_deliveries.cancel.help_straight' : 'site_deliveries.cancel.help') }}</p><x-form.text name="reason" id="cancel_reason" :label="__('site_deliveries.fields.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('site_deliveries.buttons.cancel') }}</button></form></details>
        @endif
    </div>
</x-layouts.panel>
