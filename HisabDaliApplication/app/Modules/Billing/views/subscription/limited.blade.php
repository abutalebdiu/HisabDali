{{--
    M32.06 In place of a form while the business is limited
    (/panel/subscription/limited). Added by hand: what still works, and the
    way to pay for the owner or "ask the owner" for staff (no amounts).
--}}
@php use App\Support\Display; @endphp

<x-layouts.panel :title="__('billing.limited_page.title')">
    <div class="card max-w-2xl">
        <h1 class="text-xl font-semibold text-gray-900">{{ __('billing.limited_page.title') }}</h1>
        <p class="mt-2 text-gray-700">{{ __('billing.limited_page.text', ['business' => $business->name]) }}</p>
        <ul class="mt-4 space-y-1.5 text-sm text-gray-700">
            @foreach (__('billing.limited_page.works') as $line)
                <li class="flex gap-2"><span class="text-emerald-700" aria-hidden="true">✓</span> {{ $line }}</li>
            @endforeach
        </ul>
        <div class="mt-5">
            @if (! $canPay)
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('billing.limited_page.staff') }}</p>
            @elseif ($open?->pendingPayment())
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('billing.limited_page.checking') }}</p>
            @elseif ($open)
                <a href="{{ route('panel.subscription.invoices.show', $open) }}" class="btn-primary">{{ __('billing.open_invoice', ['total' => $open->totalText()]) }}: {{ __('billing.pay_now') }}</a>
                <p class="mt-2 text-xs text-gray-500">{{ $open->number }} · {{ __('platform_invoices.fields.due_on') }} {{ Display::date($open->due_on) }}</p>
            @else
                <a href="{{ route('panel.subscription.show') }}" class="btn-primary">{{ __('billing.pay_now') }}</a>
            @endif
        </div>
    </div>
</x-layouts.panel>
