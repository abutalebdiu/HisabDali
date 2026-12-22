{{--
    M32.03 The lines and totals of one invoice, shared by the admin page, the
    owner's page and the printed copy. Added by hand.
    @include('billing::platform_invoices._lines', ['invoice' => $invoice])
--}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
@endphp
<div class="overflow-x-auto">
    <table class="table w-full text-sm">
        <thead>
            <tr>
                <th>{{ __('platform_invoices.line.what') }}</th>
                <th>{{ __('platform_invoices.line.period') }}</th>
                <th class="text-right">{{ __('platform_invoices.line.rate') }}</th>
                <th class="text-right">{{ __('platform_invoices.line.discount') }}</th>
                <th class="text-right">{{ __('platform_invoices.line.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td><span class="font-medium">{{ $line->business_name }}</span><span class="block text-xs text-gray-500">{{ $line->isPlan() ? __('platform_invoices.line.plan', ['plan' => $line->label()]) : $line->label() }}</span></td>
                    <td class="whitespace-nowrap">{{ Display::date($line->period_start) }}<span class="block">{{ __('platform_invoices.line.to', ['date' => Display::date($line->period_end)]) }}</span></td>
                    <td class="text-right whitespace-nowrap">{{ Money::show($line->unit_price_paisa) }}
                        @if ($line->quantity !== 1.0)<span class="block text-xs text-gray-500">× {{ Display::quantity(round($line->quantity, 2)) }} {{ $line->isPlan() || $line->isModule() ? __('platform_invoices.line.months') : '' }}</span>@endif
                    </td>
                    <td class="text-right whitespace-nowrap">
                        @if ($line->discount_paisa > 0){{ Money::show($line->discount_paisa) }}<span class="block text-xs text-gray-500 whitespace-normal">{{ $line->discountText() ?: Display::quantity($line->discount_percent).'%' }}</span>@else — @endif
                    </td>
                    <td class="text-right whitespace-nowrap font-medium">{{ $line->amountText() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<dl class="ml-auto mt-3 grid max-w-xs grid-cols-[1fr_auto] gap-x-6 gap-y-1 text-sm">
    @if ($invoice->discount_paisa > 0)
        <dt class="text-gray-500">{{ __('platform_invoices.subtotal') }}</dt><dd class="text-right">{{ Money::show($invoice->subtotal_paisa) }}</dd>
        <dt class="text-gray-500">{{ __('platform_invoices.discount') }}</dt><dd class="text-right">− {{ Money::show($invoice->discount_paisa) }}</dd>
    @endif
    @if ($invoice->vat_paisa > 0)
        <dt class="text-gray-500">{{ __('platform_invoices.net') }}</dt><dd class="text-right">{{ Money::show($invoice->net_paisa) }}</dd>
        <dt class="text-gray-500">{{ __('platform_invoices.vat', ['percent' => Display::quantity($invoice->vat_percent)]) }}</dt><dd class="text-right">{{ Money::show($invoice->vat_paisa) }}</dd>
    @endif
    <dt class="font-semibold text-gray-900">{{ __('platform_invoices.fields.total') }}</dt><dd class="text-right text-base font-bold">{{ $invoice->totalText() }}</dd>
</dl>
