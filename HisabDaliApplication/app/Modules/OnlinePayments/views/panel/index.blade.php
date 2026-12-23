{{-- M18.04 The seller's money paid online (/panel/seller/online_money). Needs $parts (DuesParts), $summary, $holds, $canWrite, $categories, $accounts. Added by hand (batch 15). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\PaymentHold; use App\Modules\OnlinePayments\Support\Holds; use App\Support\Display;
    $day = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y')) : '—';
@endphp
<x-layouts.panel :title="__('online_payment.seller.title')">
    <h1 class="text-xl font-semibold">{{ __('online_payment.seller.title') }}</h1>
    <p class="mb-4 mt-1 max-w-2xl text-sm text-gray-600">@if ($parts['shop']){{ __('online_payment.seller.intro') }}@endif @if ($parts['service']){{ __('service_online.panel.money_intro') }}@endif <a href="{{ route('panel.seller_payouts.index') }}" class="underline">{{ __('seller_payout.panel.title') }}</a></p>
    <dl class="mb-4 grid gap-3 sm:grid-cols-3">
        @foreach ($summary as $key => $row)
            <div class="card"><dt class="text-sm text-gray-600">{{ __('online_payment.seller.sums.'.$key) }}</dt><dd class="text-xl font-semibold">{{ Money::show($row['paisa']) }}</dd><dd class="text-xs text-gray-500">{{ __($parts['service'] ? 'service_online.panel.count' : 'cod.orders', ['count' => Display::number($row['n'])]) }}</dd></div>
        @endforeach
    </dl>
    @if ($holds->isEmpty())
        <p class="card text-gray-600">{{ __('online_payment.seller.empty') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($holds as $hold)
                <li class="card text-sm">
                    <div class="flex flex-wrap justify-between gap-2">
                        <span>@if ($url = $hold->panelUrl())<a href="{{ $url }}" class="btn-link !px-0 font-mono">{{ $hold->number() }}</a>@else<span class="font-mono">{{ $hold->number() }}</span>@endif · {{ $hold->payment->gatewayLabel() }} · {{ __('online_payment.hold_states.'.$hold->state) }}</span>
                        <span class="font-semibold">{{ Money::show($hold->state === PaymentHold::RELEASED ? $hold->released_paisa : $hold->left()) }}</span>
                    </div>
                    @if ($hold->state === PaymentHold::HELD)
                        @php $why = Holds::whyNot($hold); $f = Holds::figures($hold); @endphp
                        <p class="mt-1 text-gray-600">{{ $why === null ? __('online_payment.seller.soon') : __('online_payment.not_yet.'.$why) }}@if ($why === 'days') ({{ $day($hold->release_from) }})@endif @if ($hold->release_from){{ __('online_payment.part.will_get', ['net' => Money::show($f['net']), 'kept' => Money::show($f['withheld'] + $f['fee'])]) }}@endif</p>
                    @elseif ($hold->state === PaymentHold::RELEASED)
                        <p class="mt-1 text-gray-600">{{ $day($hold->sent_on) }} · {{ __('online_payment.part.got', ['net' => Money::show($hold->released_paisa), 'kept' => Money::show($hold->kept()), 'ref' => $hold->reference]) }}</p>
                        @if (Holds::written($hold))<p class="mt-1 text-emerald-800">{{ __('online_payment.books.written') }}</p>
                        @elseif ($canWrite)
                            <details class="mt-2">
                                <summary class="cursor-pointer text-emerald-700">{{ __('online_payment.books.button') }}</summary>
                                <p class="help mt-1">{{ __('online_payment.books.help') }}</p>
                                <form method="POST" action="{{ route('panel.online_money.write', $hold->id) }}" class="mt-2 grid gap-3 sm:grid-cols-2" novalidate>
                                    @csrf
                                    <x-form.select name="account_id" :id="'account_'.$loop->index" :label="__('online_payment.books.account')" :options="$accounts" required />
                                    @if ($hold->kept() > 0)<x-form.select name="category_id" :id="'category_'.$loop->index" :label="__('online_payment.books.category')" :options="$categories" required />@endif
                                    <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('online_payment.books.button') }}</button></div>
                                </form>
                            </details>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $holds->links() }}</div>
    @endif
</x-layouts.panel>
