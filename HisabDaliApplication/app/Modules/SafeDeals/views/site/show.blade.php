{{-- M80.18 One safe deal, for the buyer or the seller: where it stands, what to do next, the money, every step. Needs $deal, $side, $trouble, $reasons, $payments, $ways, $account. Added by hand (batch 48). --}}
@php
    use App\Modules\AdChats\Support\AdOffers; use App\Modules\Ledger\Support\Money; use App\Modules\OnlinePayments\Models\OnlinePayment; use App\Modules\SafeDeals\Models\SafeDeal; use App\Modules\SafeDeals\Models\SafeDealTrouble; use App\Modules\SafeDeals\Support\SafeDealCodes; use App\Support\Display;
    $time = fn ($at) => $at === null ? '' : Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')); $w = fn (string $k, array $v = []) => __('safe_deals.'.$k, $v);
    $buyer = $side === SafeDeal::BUYER; $other = $deal->nameOf(SafeDeal::other($side)); $go = fn (string $name) => route('account.safe_deals.'.$name, $deal->number); $wide = 'h-11 w-full justify-center sm:w-auto sm:px-6';
    $review = $payments->contains(fn ($p) => $p->state === OnlinePayment::REVIEW); $last = $payments->first(); $backs = $payments->flatMap(fn ($p) => $p->refunds->each(fn ($r) => $r->setRelation('payment', $p)));
    $may = fn (string ...$states) => in_array($deal->state, $states, true); $final = $deal->troubles->firstWhere('state', SafeDealTrouble::FINAL);
@endphp
<x-layouts.market :title="$deal->number" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl space-y-4 text-sm">
        <a href="{{ route('account.safe_deals.index') }}" class="font-medium text-violet-700 hover:underline">← {{ __('safe_deals.title') }}</a>
        @error('deal')<p class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-red-800" role="alert">{{ $message }}</p>@enderror
        <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <p class="text-gray-500">{{ Display::digits($deal->number) }} · {{ $w('as.'.$side, ['name' => $other]) }}</p>
            <h1 class="mt-1 break-words text-xl font-bold text-gray-900">{{ $deal->ad_title }}</h1>
            <p class="mt-2 inline-block rounded-full bg-indigo-50 px-3 py-1 font-semibold text-indigo-900" role="status">{{ $deal->stateLabel() }}</p>
            <p class="mt-3 text-base text-gray-900">{{ $deal->state === SafeDeal::OFF ? $w('off_why.'.$deal->end_reason) : $w('next.'.$deal->state.'.'.$side.($may(SafeDeal::PAID) ? '_'.$deal->way : ''), ['time' => $time(match ($deal->state) { SafeDeal::ASKED => $deal->answer_by, SafeDeal::AGREED => $deal->pay_by, SafeDeal::PAID => $deal->hand_by, SafeDeal::LOOKING => $deal->look_until, SafeDeal::RETURNING => $deal->return_by, default => null })]) }}</p>
            @if (! $deal->isOver())<p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ $w('never') }}</p>@endif
            @if ($deal->ad_chat_id)<p class="mt-3"><a href="{{ route('account.ad_chats.show', $deal->ad_chat_id) }}#last" class="font-medium text-violet-700 underline">{{ $w('talk', ['name' => $other]) }}</a></p>@endif
        </section>

        {{-- ------------------------------------------------ what this person can do now --}}
        @if ($may(SafeDeal::ASKED) && ! $buyer)
            <section class="space-y-3 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                @include('safe_deals::partials.sums', ['price' => $deal->price_paisa, 'fee' => $deal->fee_paisa, 'by' => $deal->fee_by])
                @if (filled($deal->buyer_words))<p class="whitespace-pre-line break-words rounded-lg bg-gray-50 px-3 py-2">{{ $deal->buyer_words }}</p>@endif
                <form method="POST" action="{{ $go('agree') }}" class="space-y-3" novalidate>
                    @csrf
                    <x-form.select name="way" :label="$w('fields.way')" :options="$w('ways')" required />
                    <x-form.textarea name="way_words" :label="$w('fields.way_words')" :help="$w('help.way_words')" maxlength="500" rows="2" required />
                    @include('safe_deals::partials.rules')
                    <x-form.checkbox name="read" :label="$w('fields.read')" />
                    <button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.agree') }}</button>
                </form>
            </section>
        @elseif ($may(SafeDeal::AGREED) && $buyer)
            <section class="space-y-3 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                <p><span class="font-medium">{{ $w('ways.'.$deal->way) }}:</span> <span class="whitespace-pre-line break-words">{{ $deal->way_words }}</span></p>
                @include('safe_deals::partials.sums', ['price' => $deal->price_paisa, 'fee' => $deal->fee_paisa, 'by' => $deal->fee_by])
                @if ($review)<p class="font-medium text-amber-900">{{ $w('pay.review') }}</p>
                @elseif ($last && in_array($last->state, [OnlinePayment::FAILED, OnlinePayment::CANCELLED], true))<p class="font-medium text-red-700">{{ $w('pay.failed') }}</p>
                @elseif ($last?->state === OnlinePayment::WAITING)<p class="text-amber-900">{{ $w('pay.asking') }}</p>@endif
                @if (! $review && $ways !== [])
                    <form method="POST" action="{{ $go('pay') }}" class="grid gap-2 sm:grid-cols-2">@csrf
                        @foreach ($ways as $way)<button type="submit" name="gateway" value="{{ $way }}" class="btn-primary h-12 justify-center">{{ $w('pay.button', ['amount' => AdOffers::taka($deal->pay_paisa), 'way' => __('site.checkout.payments.'.$way.'.title')]) }}</button>@endforeach
                    </form>
                @elseif (! $review)<p class="text-amber-900">{{ $w('pay.no_way') }}</p>@endif
                <p class="text-gray-600">{{ $w('kept') }}</p>
            </section>
        @elseif ($may(SafeDeal::PAID) && $deal->way === SafeDeal::PERSON && $buyer)
            <section class="space-y-3 rounded-2xl border border-indigo-200 bg-white p-5 text-center shadow-sm">
                <h2 class="font-semibold">{{ $w('code.title') }}</h2>
                @if (SafeDealCodes::isLocked($deal))<p class="text-red-700">{{ $w('code.locked') }}</p>@else<p class="text-4xl font-bold tracking-[0.4em]" data-code>{{ Display::digits((string) $deal->code) }}</p>@endif
                <p class="text-left text-gray-700">{{ $w('code.help') }}</p>
                <form method="POST" action="{{ $go('code') }}">@csrf<button type="submit" class="btn-secondary">{{ $w('code.new') }}</button></form>
            </section>
        @elseif ($may(SafeDeal::PAID) && $deal->way === SafeDeal::PERSON)
            <section class="space-y-3 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ $go('hand') }}" class="space-y-3" novalidate>@csrf
                    <x-form.text name="code" :label="$w('fields.code')" :help="$w('help.code')" inputmode="numeric" maxlength="8" autocomplete="off" required />
                    <button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.hand') }}</button></form>
            </section>
        @elseif ($may(SafeDeal::PAID) && ! $buyer)
            <section class="space-y-3 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ $go('send') }}" enctype="multipart/form-data" class="space-y-3" novalidate>@csrf
                    <x-form.text name="courier_name" :label="$w('fields.courier_name')" maxlength="120" required />
                    <x-form.text name="courier_no" :label="$w('fields.courier_no')" maxlength="80" required />
                    @include('safe_deals::partials.photos_field', ['id' => 'send'])
                    <button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.send') }}</button></form>
            </section>
        @elseif ($may(SafeDeal::SENT) && $buyer)
            <section class="space-y-2 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ $go('got') }}">@csrf<button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.got') }}</button></form><p class="text-gray-600">{{ $w('help.got') }}</p>
            </section>
        @elseif ($may(SafeDeal::LOOKING) && $buyer)
            <section class="space-y-2 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                <form method="POST" action="{{ $go('good') }}">@csrf<button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.good') }}</button></form><p class="text-gray-600">{{ $w('help.good') }}</p>
            </section>
        @elseif ($may(SafeDeal::RETURNING))
            <section class="space-y-2 rounded-2xl border border-indigo-200 bg-white p-5 shadow-sm">
                @if ($final)<p>{{ $w('trouble.back_goods', ['amount' => AdOffers::taka((int) $final->back_paisa)]) }}</p>@endif
                @if (! $buyer)<form method="POST" action="{{ $go('returned') }}">@csrf<button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.returned') }}</button></form>@endif
            </section>
        @endif

        @if ($deal->courier_no && ! $deal->isOver())
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm"><h2 class="font-semibold">{{ $w('parcel') }}</h2><p class="mt-1">{{ $deal->courier_name }} · <span class="font-mono">{{ $deal->courier_no }}</span></p>
                @include('safe_deals::partials.photos', ['photos' => $deal->photos->whereNull('safe_deal_trouble_id'), 'route' => 'account.safe_deals.photo', 'number' => $deal->number])</section>
        @endif

        @if ($trouble)
            <section class="space-y-4 rounded-2xl border border-amber-200 bg-amber-50 p-5 shadow-sm">
                <h2 class="font-semibold">{{ $w('trouble.title') }}</h2>
                @include('safe_deals::partials.trouble', ['t' => $trouble, 'photoRoute' => 'account.safe_deals.photo'])
                @if ($trouble->state === SafeDealTrouble::OPEN)
                    @if ($trouble->offer_side === SafeDeal::other($side))
                        <form method="POST" action="{{ $go('take') }}">@csrf<input type="hidden" name="back" value="{{ Money::toTaka($trouble->offer_paisa) }}"><input type="hidden" name="goods" value="{{ (int) $trouble->offer_goods }}"><button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.take') }}</button></form>
                    @endif
                    @if ($trouble->side !== $side && $trouble->other_at === null)
                        <details @if ($errors->has('words')) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w('buttons.answer') }}</summary>
                            <form method="POST" action="{{ $go('answer') }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>@csrf @include('safe_deals::partials.words', ['id' => 'answer', 'label' => $w('fields.words')])<button type="submit" class="btn-secondary">{{ $w('buttons.send_words') }}</button></form></details>
                    @endif
                    <details @if ($errors->has('back')) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w('buttons.offer') }}</summary>
                        <form method="POST" action="{{ $go('offer') }}" class="mt-3 space-y-3" novalidate>@csrf
                            <x-form.number name="back" :label="$w('fields.back')" :help="$w('help.back', ['price' => AdOffers::taka($deal->price_paisa)])" required />
                            <x-form.checkbox name="goods" :label="$w('fields.goods')" />
                            <button type="submit" class="btn-secondary">{{ $w('buttons.offer_do') }}</button></form></details>
                    <p class="text-gray-700">{{ $w('trouble.admin_looks') }}</p>
                @elseif ($trouble->state === SafeDealTrouble::DECIDED && $trouble->appeal_until->isFuture())
                    <details @if ($errors->has('words')) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w('buttons.appeal') }}</summary>
                        <form method="POST" action="{{ $go('appeal') }}" class="mt-3 space-y-3" novalidate>@csrf @include('safe_deals::partials.words', ['id' => 'appeal', 'label' => $w('fields.appeal'), 'photos' => false])<button type="submit" class="btn-secondary">{{ $w('buttons.appeal_do') }}</button></form></details>
                @elseif ($trouble->state === SafeDealTrouble::APPEALED)<p class="text-gray-700">{{ $w('trouble.again') }}</p>
                @endif
            </section>
        @endif
        @foreach ($deal->troubles->where('state', SafeDealTrouble::FINAL) as $old)<details class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm"><summary class="cursor-pointer font-medium">{{ $w('trouble.over') }}</summary><div class="mt-3">@include('safe_deals::partials.trouble', ['t' => $old, 'photoRoute' => 'account.safe_deals.photo'])</div></details>@endforeach

        @if ($reasons !== [])
            <details class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" @if ($errors->hasAny(['reason', 'words']) && ! $trouble) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ $w('buttons.trouble_'.$side) }}</summary>
                <form method="POST" action="{{ $go('trouble') }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>@csrf
                    <x-form.select name="reason" :label="$w('fields.reason')" :options="array_intersect_key($w('reasons'), array_flip($reasons))" required />
                    @include('safe_deals::partials.words', ['id' => 'trouble', 'label' => $w('fields.words')])
                    <button type="submit" class="btn-primary {{ $wide }}">{{ $w('buttons.trouble_do') }}</button></form></details>
        @endif

        @if ($deal->hold || $backs->isNotEmpty())
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold">{{ $w('money.title') }}</h2>
                @if ($deal->hold?->state === 'held' && $deal->payout === null)<p class="mt-1">{{ $w('money.kept', ['amount' => AdOffers::taka($deal->hold->amount_paisa)]) }}</p>@endif
                @foreach ($backs as $refund)<p class="mt-1">{{ $w('money.back_'.($refund->state === 'done' ? 'done' : 'due'), ['amount' => AdOffers::taka($refund->amount_paisa), 'time' => $time($refund->done_at ?? $refund->due_by), 'why' => $refund->reasonText()]) }}</p>@endforeach
                @if (! $buyer && $deal->payout)
                    <p class="mt-1">{{ $w('money.pay_'.($deal->payout->state === 'sent' ? 'sent' : 'due'), ['amount' => AdOffers::taka($deal->payout->net_paisa), 'account' => Display::digits((string) ($deal->payout->account ?? $account)?->short()), 'ref' => (string) $deal->payout->reference]) }}</p>
                    @if ($deal->payout->state !== 'sent' && $account === null)<p class="mt-1"><a href="{{ route('account.safe_deals.account') }}" class="font-medium text-violet-700 underline">{{ $w('account.add') }}</a></p>@endif
                @endif
            </section>
        @endif
        @if (! $buyer && $account === null && ! $deal->isOver() && $deal->state !== SafeDeal::ASKED)<p class="rounded-xl bg-amber-50 px-4 py-3 text-amber-900">{{ $w('account.need') }} <a href="{{ route('account.safe_deals.account') }}" class="font-medium underline">{{ $w('account.add') }}</a></p>@endif

        <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm"><h2 class="mb-2 font-semibold">{{ $w('steps_title') }}</h2>@include('safe_deals::partials.steps')</section>

        @if ($may(SafeDeal::ASKED, SafeDeal::AGREED, SafeDeal::PAID))
            <details class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm"><summary class="cursor-pointer text-red-700">{{ $w('off.'.($may(SafeDeal::ASKED) && ! $buyer ? 'no' : 'title')) }}</summary>
                <p class="mt-2 text-gray-700">{{ $w($may(SafeDeal::PAID) ? 'off.paid' : 'off.free') }}</p>
                <form method="POST" action="{{ $go('off') }}" class="mt-3">@csrf<button type="submit" class="btn-danger">{{ $w('off.yes') }}</button></form></details>
        @endif
    </div>
</x-layouts.market>
