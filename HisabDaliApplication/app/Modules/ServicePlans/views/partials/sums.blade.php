{{-- M81.16 The money of a contract and every payment. Needs $c (visits, payments) and $receipt (the name of the route of a receipt); $undo = may undo (the provider). Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $owed = $c->owed(); @endphp
<dl class="space-y-1 text-sm">
    <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('service_contracts.show.price') }}</dt><dd class="font-medium tabular-nums">{{ Money::show($c->price_paisa) }}</dd></div>
    <div class="flex justify-between gap-4"><dt class="text-gray-600">{{ __('service_contracts.show.paid') }}</dt><dd class="tabular-nums">{{ Money::show($c->paid()) }}</dd></div>
    <div class="flex justify-between gap-4 border-t border-gray-100 pt-1"><dt class="font-medium">{{ __('service_contracts.show.owed') }}</dt><dd class="font-semibold tabular-nums">{{ Money::show($owed) }}</dd></div>
</dl>
@if ($c->payments->isEmpty())<p class="mt-3 text-sm text-gray-600">{{ __('service_contracts.show.no_payments') }}</p>
@else
    <ul class="mt-3 divide-y divide-gray-100 text-sm">
        @foreach ($c->payments as $payment)
            <li class="py-2">
                <div class="flex flex-wrap items-center justify-between gap-2"><span @class(['text-gray-400 line-through' => $payment->undone_at])>{{ Display::date($payment->taken_on) }} · {{ __('service_contracts.methods.'.$payment->method) }}@if ($payment->note) · {{ $payment->note }}@endif</span><span @class(['font-medium tabular-nums', 'text-gray-400 line-through' => $payment->undone_at])>{{ Money::show($payment->amount_paisa) }}</span></div>
                @if ($payment->undone_at)<p class="text-xs text-gray-500">{{ __('service_contracts.show.undone', ['why' => $payment->undone_why]) }}</p>
                @else
                    <a href="{{ route($receipt, [$c->number, $payment->getKey()]) }}" class="text-emerald-700 hover:underline">{{ __('service_contracts.show.receipt') }}</a>
                    @if ($undo ?? false)
                        <details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600">{{ __('service_contracts.show.undo') }}</summary>
                            <form method="POST" action="{{ route('panel.service_contracts.undo', [$c->number, $payment->getKey()]) }}" class="mt-2 flex max-w-md flex-wrap items-end gap-2">@csrf
                                <div class="min-w-0 flex-1"><x-form.text name="reason" :id="'undo_'.$payment->no" :label="__('service_contracts.fields.reason')" required maxlength="200" /></div><button type="submit" class="btn-secondary">{{ __('service_contracts.show.undo') }}</button></form></details>
                    @endif
                @endif
            </li>
        @endforeach
    </ul>
@endif
