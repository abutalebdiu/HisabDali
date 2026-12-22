{{-- M18.03 The payment gateways (admin). Needs $gateways. Added by hand (batch 15). --}}
@php use App\Modules\OnlinePayments\Support\Gateways; @endphp
<x-layouts.admin :title="__('online_payment.gateways.title')">
    @include('online_payments::partials.nav', ['active' => 'gateways'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('online_payment.gateways.title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('online_payment.gateways.intro') }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
        @foreach ($gateways as $gateway)
            @php $missing = Gateways::missing($gateway); @endphp
            <section class="card text-sm">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">{{ $gateway->label() }}</h2>
                    <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-100 text-emerald-800' => $gateway->enabled && $missing === [], 'bg-gray-200 text-gray-700' => ! $gateway->enabled || $missing !== []])>{{ __('online_payment.gateways.'.($gateway->enabled && $missing === [] ? 'on' : 'off')) }}</span>
                </div>
                <p class="mt-1 text-gray-600">{{ __('online_payment.gateways.about.'.$gateway->key) }}</p>
                @if ($gateway->sandbox && $gateway->key !== Gateways::TEST)<p class="mt-1 text-amber-800">{{ __('online_payment.sandbox') }}</p>@endif
                <p class="mt-1 text-gray-600">{{ __('online_payment.gateways.fees_'.($gateway->fees_enabled && Gateways::missing($gateway, 'fee') === [] ? 'on' : 'off')) }}</p>
                @if ($missing !== [])<ul class="mt-2 list-disc pl-5 text-amber-900">@foreach ($missing as $what)<li>{{ __('online_payment.missing.'.$what) }}</li>@endforeach</ul>@endif
                @allowed('admin.payment_gateway.update')
                <a href="{{ route('admin.payment_gateways.edit', $gateway->key) }}" class="btn-secondary mt-3">{{ __('ui.edit') }}</a>
                @endallowed
            </section>
        @endforeach
    </div>
</x-layouts.admin>
