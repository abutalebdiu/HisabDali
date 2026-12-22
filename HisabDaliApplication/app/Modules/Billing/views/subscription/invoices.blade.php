{{-- M32.03 The owner's invoices, newest first, for all of the owner's businesses. Added by hand. --}}
@php
    use App\Support\Display;
@endphp

<x-layouts.panel :title="__('billing.invoices')">
    <a href="{{ route('panel.subscription.show') }}" class="btn-link !px-0">← {{ __('billing.title') }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-2 mb-1">{{ __('billing.invoices') }}</h1>
    <p class="text-sm text-gray-600 mb-4">{{ __('billing.invoices_help') }}</p>

    @if ($invoices->isEmpty())
        <p class="card text-gray-600">{{ __('billing.no_invoices') }}</p>
    @else
        <ul class="card !p-0 divide-y divide-gray-100">
            @foreach ($invoices as $invoice)
                <li>
                    <a href="{{ route('panel.subscription.invoices.show', $invoice) }}" class="flex flex-wrap items-center justify-between gap-3 p-4 hover:bg-gray-50">
                        <span class="min-w-0">
                            <span class="font-mono font-medium">{{ $invoice->number }}</span>
                            <span class="block text-xs text-gray-500">{{ Display::date($invoice->issued_on) }} · {{ $invoice->lines->pluck('business_name')->unique()->implode(', ') }}</span>
                        </span>
                        <span class="text-right">
                            <span class="block font-semibold">{{ $invoice->totalText() }}</span>
                            @if ($invoice->pendingPayment())
                                @include('billing::invoice_payments._status', ['status' => 'pending'])
                            @else
                                @include('billing::platform_invoices._status', ['invoice' => $invoice])
                            @endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $invoices->links() }}</div>
    @endif
</x-layouts.panel>
