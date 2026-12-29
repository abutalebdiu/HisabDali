{{-- M74.04 Money given to teachers, newest first (/panel/coaching_pay/payments). Needs $payments, $mayUndo. Added by hand (batch 44). --}}
<x-layouts.panel :title="__('edu_pay.payments.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('edu_pay.payments.title') }}</h1>
    @include('edu_pay::partials.nav', ['at' => 'payments'])
    @if ($payments->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('edu_pay.payments.none') }}</p>@else
        <ul class="card max-w-3xl divide-y divide-gray-100 !py-1 text-sm">@foreach ($payments as $p)@include('edu_pay::partials.payment', ['p' => $p, 'named' => true])@endforeach</ul>
        <div class="mt-4">{{ $payments->links() }}</div>@endif
</x-layouts.panel>
