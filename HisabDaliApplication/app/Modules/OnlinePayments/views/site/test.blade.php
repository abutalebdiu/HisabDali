{{-- M18.03 The pretend gateway's page: no money moves; never in production. Needs $payment. Added by hand (batch 15). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.shop :title="__('online_payment.test.title')">
    <div class="mx-auto max-w-md rounded-2xl border-2 border-dashed border-amber-400 bg-amber-50 p-6 text-center">
        <h1 class="text-lg font-bold text-amber-950">{{ __('online_payment.test.title') }}</h1>
        <p class="mt-1 text-sm text-amber-900">{{ __('online_payment.test.text') }}</p>
        <p class="mt-4 text-3xl font-bold text-gray-900">{{ Money::show($payment->amount_paisa) }}</p>
        <p class="font-mono text-sm text-gray-600">{{ $payment->number }}</p>
        <form method="POST" action="{{ route('shop.pay.test.say', $payment->id) }}" class="mt-6 space-y-3">
            @csrf
            <button type="submit" name="say" value="paid" class="btn-primary h-12 w-full justify-center">{{ __('online_payment.test.paid') }}</button>
            <button type="submit" name="say" value="failed" class="btn-secondary h-12 w-full justify-center">{{ __('online_payment.test.failed') }}</button>
            <button type="submit" name="say" value="cancelled" class="btn-secondary h-12 w-full justify-center">{{ __('online_payment.test.cancelled') }}</button>
        </form>
    </div>
</x-layouts.shop>
