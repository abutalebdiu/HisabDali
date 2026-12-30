{{-- M81.16 Another term with one press: what is different, and the price of today. Needs $c, $plan, $total, $difference, $formKey. Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; $r = fn (string $key) => __('service_contracts.renew.'.$key); @endphp
<x-layouts.market :title="$r('title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.service_contracts.show', $c->number) }}" class="hover:text-teal-700">← {{ $c->planName() }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ $r('title') }}</h1>
        <p class="mt-1 text-sm text-gray-600">{{ $r('note') }}</p>
        <section class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            @include('service_plans::partials.difference')
            <p class="mt-4">{{ __('service_contracts.terms.price') }}: <b class="text-xl">{{ Money::show($total) }}</b></p>
            <div class="mt-4 border-t border-gray-100 pt-4">@include('service_plans::partials.terms', ['terms' => App\Modules\ServicePlans\Support\Contracts::terms($plan)])</div>
            <div class="mt-4">@include('service_plans::partials.text')</div>
            <form method="POST" action="{{ route('account.service_contracts.renew', $c->number) }}" class="mt-4">@csrf<input type="hidden" name="seen" value="{{ $total }}"><input type="hidden" name="form_key" value="{{ $formKey }}"><button type="submit" class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ $r('button') }}</button></form>
        </section>
    </div>
</x-layouts.market>
