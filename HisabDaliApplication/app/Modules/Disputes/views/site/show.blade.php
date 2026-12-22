{{-- M20.02 One dispute for the buyer. Needs $dispute, $messages. Added by hand (batch 16). --}}
@php
    use App\Modules\Disputes\Models\Dispute; use App\Modules\Disputes\Support\Disputes; use App\Modules\Disputes\Support\DisputeSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $order = $dispute->order;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $talk = in_array($dispute->state, [Dispute::SELLER, Dispute::SUPPORT, Dispute::APPEAL], true);
@endphp
<x-layouts.shop :title="$dispute->number">
    <div class="mx-auto max-w-3xl space-y-5">
        @error('dispute')<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-bold text-gray-900">{{ __('dispute.title') }} <span class="font-mono text-emerald-800">{{ $dispute->number }}</span></h1>
                <span>@include('disputes::partials.state')</span>
            </div>
            <p class="mt-2 mb-4 text-gray-700">{{ $dispute->business?->name }} · <span class="font-mono">{{ $order->number }}</span></p>
            @include('disputes::partials.result')
        </section>

        @if (Disputes::mayAppeal($dispute, 'buyer'))
            <section class="space-y-3 rounded-2xl border border-amber-200 bg-amber-50 p-6 shadow-sm">
                <h2 class="font-semibold">{{ __('dispute.appeal.title') }}</h2>
                <p class="text-sm">{{ __('dispute.appeal.help', ['time' => $time($dispute->appeal_by)]) }}</p>
                <form method="POST" action="{{ route('disputes.agree', $dispute->number) }}">@csrf<button type="submit" class="btn-primary">{{ __('dispute.appeal.agree') }}</button></form>
                <details @if ($errors->has('body') || $errors->has('photos.*')) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">{{ __('dispute.appeal.no') }}</summary>
                    <form method="POST" action="{{ route('disputes.appeal', $dispute->number) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                        @csrf
                        @include('disputes::partials.words', ['id' => 'appeal', 'label' => __('dispute.appeal.why')])
                        <button type="submit" class="btn-secondary">{{ __('dispute.appeal.do') }}</button>
                    </form>
                </details>
            </section>
        @endif

        @if ($dispute->state === Dispute::PAYING)
            <p class="rounded-2xl border border-sky-200 bg-sky-50 p-5 text-sm text-sky-900">{{ __('dispute.buyer.paying', ['amount' => Money::show($dispute->given_paisa), 'time' => $time($dispute->pay_by)]) }}</p>
        @elseif ($dispute->state === Dispute::PAID)
            <section class="space-y-3 rounded-2xl border border-amber-200 bg-amber-50 p-6 shadow-sm">
                <h2 class="font-semibold">{{ __('dispute.buyer.came', ['amount' => Money::show($dispute->given_paisa)]) }}</h2>
                <p class="text-sm">{{ __('dispute.buyer.came_help', ['time' => $time($dispute->confirm_by)]) }}</p>
                <form method="POST" action="{{ route('disputes.got', $dispute->number) }}">@csrf<button type="submit" class="btn-primary">{{ __('dispute.buyer.got') }}</button></form>
                <details @if ($errors->has('body')) open @endif>
                    <summary class="cursor-pointer text-sm font-medium">{{ __('dispute.buyer.not_come') }}</summary>
                    <form method="POST" action="{{ route('disputes.not_come', $dispute->number) }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        @include('disputes::partials.words', ['id' => 'not_come', 'photos' => false, 'label' => __('dispute.buyer.not_come_words')])
                        <button type="submit" class="btn-secondary">{{ __('dispute.buyer.not_come_do') }}</button>
                    </form>
                </details>
            </section>
        @elseif ($dispute->state === Dispute::CHECK)
            <section class="flex flex-wrap items-center gap-3 rounded-2xl border border-gray-200 bg-white p-5 text-sm shadow-sm"><span class="min-w-0 flex-1">{{ __('dispute.buyer.checking') }}</span>
                <form method="POST" action="{{ route('disputes.got', $dispute->number) }}">@csrf<button type="submit" class="btn-secondary">{{ __('dispute.buyer.got_after') }}</button></form></section>
        @elseif ($dispute->closed_how === 'return')
            <p class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-900">{{ __('dispute.buyer.send_back', ['days' => Display::number((int) DisputeSettings::get('send_days'))]) }} {{ __('dispute.way_back.'.$dispute->way_back_by) }}</p>
        @elseif (in_array($dispute->closed_how, ['hold', 'came_back'], true))
            <p class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-900">{{ __('dispute.buyer.from_hold', ['amount' => Money::show($dispute->given_paisa)]) }}</p>
        @endif

        <section class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
            @include('disputes::partials.thread', ['viewer' => 'buyer', 'photoRoute' => 'disputes.photo'])
            @if ($talk)
                <form method="POST" action="{{ route('disputes.write', $dispute->number) }}" enctype="multipart/form-data" class="mt-5 space-y-3 border-t border-gray-100 pt-5" novalidate>
                    @csrf
                    @include('disputes::partials.words', ['id' => 'more', 'label' => __('dispute.buyer.write')])
                    <button type="submit" class="btn-primary">{{ __('dispute.send') }}</button>
                </form>
            @endif
        </section>

        <div class="grid gap-3 sm:grid-cols-2">
            @if ($order->shopOrder)<a href="{{ route('shop.order', $order->shopOrder->number) }}#{{ $order->number }}" class="btn-secondary h-12 justify-center">{{ __('dispute.buyer.back_order') }}</a>@endif
            @if (in_array($dispute->state, [Dispute::SELLER, Dispute::SUPPORT], true))
                <form method="POST" action="{{ route('disputes.withdraw', $dispute->number) }}">@csrf<button type="submit" class="btn-secondary h-12 w-full justify-center">{{ __('dispute.buyer.withdraw') }}</button></form>
            @endif
        </div>
    </div>
</x-layouts.shop>
