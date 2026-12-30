{{-- M80.18 One safe deal for the admin: every step, both sides, the decision and the money. Needs $deal, $trouble, $own (it is this admin's own), $payments, $maySend, $mayFinal. Added by hand (batch 48). --}}
@php
    use App\Modules\AdChats\Support\AdOffers; use App\Modules\SafeDeals\Models\SafeDeal; use App\Modules\SafeDeals\Models\SafeDealPayout; use App\Modules\SafeDeals\Models\SafeDealTrouble; use App\Modules\SafeDeals\Support\SafeDealAccounts; use App\Modules\SafeDeals\Support\SafeDealMoney; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('safe_deals_admin.'.$k, $v); $blue = 'btn-primary !bg-indigo-600 hover:!bg-indigo-700'; $time = fn ($at) => $at === null ? '—' : Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
    $payout = $deal->payout; $a = $payout?->account ?? ($payout ? SafeDealAccounts::current((string) $deal->seller_id) : null); $hold = $deal->hold; $row = 'flex justify-between gap-3'; $moved = $payout?->state === SafeDealPayout::APPROVED && ! $payout->account?->isUsable();
@endphp
<x-layouts.admin :title="$deal->number">
    @include('safe_deals::admin.nav', ['here' => 'show'])
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $deal->number }}</span> · {{ $deal->stateLabel() }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $deal->ad_title }} (<span class="font-mono">{{ $deal->ad_number }}</span>) · {{ $deal->nameOf('seller') }} → {{ $deal->nameOf('buyer') }}@if ($deal->end_reason) · {{ __('safe_deals.off_why.'.$deal->end_reason) }}@endif</p>
    @if ($own)<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('errors.own_deal') }}</p>@endif
    <div class="grid gap-4 text-sm lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            @if ($trouble)
                <section class="card space-y-4"><h2 class="font-semibold">{{ __('safe_deals.trouble.title') }}</h2>
                    @include('safe_deals::partials.trouble', ['t' => $trouble, 'photoRoute' => 'admin.safe_deals.photo'])
                    @allowed('admin.safe_deal.decide')
                    @if (! $own && in_array($trouble->state, [SafeDealTrouble::OPEN, SafeDealTrouble::APPEALED], true))
                        @if ($trouble->state === SafeDealTrouble::APPEALED && ! $mayFinal)<p class="text-amber-900">{{ $w('errors.other_admin') }}</p>
                        @else
                            <form method="POST" action="{{ route('admin.safe_deals.decide', $deal->number) }}" class="space-y-3 border-t border-gray-100 pt-3" novalidate>@csrf
                                <h3 class="font-semibold">{{ $w($trouble->state === SafeDealTrouble::OPEN ? 'decide.title' : 'decide.last') }}</h3><p class="text-gray-600">{{ $w('decide.help') }}</p>
                                <x-form.number name="back" :label="$w('decide.back')" :help="__('safe_deals.help.back', ['price' => AdOffers::taka($deal->price_paisa)])" required />
                                <x-form.checkbox name="goods" :label="__('safe_deals.fields.goods')" />
                                <x-form.textarea name="words" :label="$w('decide.words')" maxlength="1000" rows="3" required />
                                <button type="submit" class="{{ $blue }}">{{ $w('decide.button') }}</button></form>
                        @endif
                    @endif
                    @endallowed
                </section>
            @elseif (! $own && in_array($deal->state, [SafeDeal::PAID, SafeDeal::SENT, SafeDeal::LOOKING, SafeDeal::RETURNING], true))
                @allowed('admin.safe_deal.decide')
                <details class="card" @error('words') open @enderror><summary class="cursor-pointer font-medium">{{ $w('look.title') }}</summary>
                    <form method="POST" action="{{ route('admin.safe_deals.look', $deal->number) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-gray-600">{{ $w('look.help') }}</p>
                        <x-form.textarea name="words" :label="$w('look.words')" maxlength="1000" rows="3" required /><button type="submit" class="btn-secondary">{{ $w('look.button') }}</button></form></details>
                @endallowed
            @endif
            @foreach ($deal->troubles->where('state', SafeDealTrouble::FINAL) as $old)<section class="card"><h2 class="mb-2 font-semibold">{{ __('safe_deals.trouble.over') }}</h2>@include('safe_deals::partials.trouble', ['t' => $old, 'photoRoute' => 'admin.safe_deals.photo'])</section>@endforeach
            <section class="card"><h2 class="mb-2 font-semibold">{{ __('safe_deals.steps_title') }}</h2>@include('safe_deals::partials.steps')</section>
            @if ($deal->way)
                <section class="card"><h2 class="font-semibold">{{ __('safe_deals.ways.'.$deal->way) }}</h2><p class="mt-1 whitespace-pre-line break-words">{{ $deal->way_words }}</p>
                    @if ($deal->courier_no)<p class="mt-1">{{ $deal->courier_name }} · <span class="font-mono">{{ $deal->courier_no }}</span></p>@endif
                    @include('safe_deals::partials.photos', ['photos' => $deal->photos->whereNull('safe_deal_trouble_id'), 'route' => 'admin.safe_deals.photo', 'number' => $deal->number])</section>
            @endif
        </div>
        <aside class="space-y-4">
            <section class="card"><h2 class="mb-2 font-semibold">{{ __('safe_deals.money.title') }}</h2>
                @include('safe_deals::partials.sums', ['price' => $deal->price_paisa, 'fee' => $deal->fee_paisa, 'by' => $deal->fee_by])
                @if ($hold)
                    <dl class="mt-3 space-y-1 border-t border-gray-100 pt-3">
                        @foreach (['amount', 'refund', 'fee', 'released'] as $k)<div class="{{ $row }}"><dt>{{ $w('hold.'.$k) }}</dt><dd>{{ AdOffers::taka($hold->{$k.'_paisa'}) }}</dd></div>@endforeach
                    </dl>
                @endif
                @foreach ($payments as $payment)<p class="mt-2">@allowed('admin.online_payment.view')<a href="{{ route('admin.online_payments.show', $payment->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $payment->number }}</a>@else<span class="font-mono">{{ $payment->number }}</span>@endallowed {{ $payment->stateLabel() }}</p>@endforeach
            </section>
            @if ($payout)
                <section class="card space-y-2"><h2 class="font-semibold">{{ $w('payout.title') }}</h2>
                    <p>{{ $w('payout.'.$payout->state) }}: <span class="font-semibold">{{ AdOffers::taka($payout->net_paisa) }}</span></p>
                    @if ($a)<p>{{ $a->kindLabel() }}@if ($a->bank_name) · {{ $a->bank_name }}, {{ $a->branch_name }} ({{ $a->routing_no }})@endif · {{ $a->holder_name }}</p>
                        @allowed('admin.safe_deal.pay')@if ($payout->state === SafeDealPayout::APPROVED && ! $own && ! $moved)<p class="font-mono text-lg">{{ $a->number }}</p>@else<p class="font-mono">••••{{ $a->last4 }}</p>@endif @endallowed
                        @if ($moved)<p class="text-amber-900">{{ $w('payout.moved') }}</p>
                        @elseif ($payout->state !== SafeDealPayout::SENT && ! $a->isUsable())<p class="text-amber-900">{{ $w('errors.new_account') }}</p>@endif
                    @else<p class="text-amber-900">{{ $w('errors.no_account') }}</p>@endif
                    @if ($payout->approved_at)<p class="text-gray-600">{{ $w('payout.approved_by', ['who' => $payout->approver?->name, 'time' => $time($payout->approved_at)]) }}</p>@endif
                    @if ($payout->sent_at)<p class="text-gray-600">{{ $w('payout.sent_by', ['who' => $payout->sender?->name, 'time' => $time($payout->sent_at)]) }} <span class="font-mono">{{ $payout->reference }}</span></p>@endif
                    @allowed('admin.safe_deal.pay')
                    @if (! $own && $payout->state === SafeDealPayout::DUE)
                        <form method="POST" action="{{ route('admin.safe_deals.approve', $deal->number) }}">@csrf<p class="mb-2 text-gray-600">{{ $w('payout.approve_help') }}</p><button type="submit" class="{{ $blue }}">{{ $w('payout.approve') }}</button></form>
                    @elseif (! $own && $payout->state === SafeDealPayout::APPROVED)
                        @if ($moved)<form method="POST" action="{{ route('admin.safe_deals.approve', $deal->number) }}">@csrf<p class="mb-2 text-gray-600">{{ $w('payout.again_help') }}</p><button type="submit" class="btn-secondary">{{ $w('payout.again') }}</button></form>@endif
                        @if (! $maySend)<p class="text-amber-900">{{ $w('errors.same_person') }}</p>
                        @else<form method="POST" action="{{ route('admin.safe_deals.sent', $deal->number) }}" class="space-y-3" novalidate>@csrf<p class="text-gray-600">{{ $w('payout.sent_help') }}</p>
                            <x-form.text name="reference" :label="__('online_payment.fields.reference')" maxlength="100" required /><x-form.date name="sent_on" :label="__('online_payment.fields.sent_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                            @if ($moved)<x-form.checkbox name="went" :label="$w('payout.went', ['last' => Display::digits($a?->last4)])" />@endif
                            <button type="submit" class="{{ $blue }}">{{ $w('payout.sent_button') }}</button></form>@endif
                    @endif
                    @endallowed
                </section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
