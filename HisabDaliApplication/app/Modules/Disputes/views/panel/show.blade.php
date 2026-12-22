{{-- M20.02 One dispute for the seller: answer, give in, agree or appeal, give the money back. Needs $dispute, $messages, $may, $accounts, $categories, $needsBooks. Added by hand (batch 16). --}}
@php
    use App\Modules\Disputes\Models\Dispute; use App\Modules\Disputes\Support\Disputes; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $order = $dispute->order;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
    $talk = in_array($dispute->state, [Dispute::SELLER, Dispute::SUPPORT, Dispute::APPEAL], true);
@endphp
<x-layouts.panel :title="$dispute->number">
    <a href="{{ route('panel.disputes.index') }}" class="btn-link !px-0">← {{ __('dispute.menu') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $dispute->number }}</span> @include('disputes::partials.state')</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($dispute->state === Dispute::PAYING)
                <section class="card border-amber-300">
                    <h2 class="font-semibold">{{ __('dispute.panel.pay_title', ['amount' => Money::show($dispute->given_paisa)]) }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('dispute.panel.pay_help', ['time' => $time($dispute->pay_by), 'buyer' => $order->buyer_name, 'mobile' => Display::digits($order->mobileText())]) }}</p>
                    @if ($dispute->late_at)<p class="mt-1 text-sm text-rose-700">{{ __('sellers.not_publish.dispute') }}</p>@endif
                    @if ($may)
                        <form method="POST" action="{{ route('panel.disputes.paid', $dispute->number) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                            @csrf
                            <x-form.select name="account_id" :label="__('dispute.fields.account_id')" :value="array_key_first($accounts)" :options="$accounts" required />
                            <x-form.select name="category_id" :label="__('dispute.fields.category_id')" :options="$categories" :help="__('dispute.panel.category_help')" required />
                            <x-form.select name="paid_how" :label="__('dispute.fields.paid_how')" :options="__('dispute.how')" required />
                            <x-form.date name="paid_on" :label="__('dispute.fields.paid_on')" :value="now('Asia/Dhaka')->toDateString()" required />
                            <x-form.text name="paid_ref" :label="__('dispute.fields.paid_ref')" :help="__('dispute.panel.ref_help')" maxlength="60" />
                            <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ __('dispute.panel.pay_do') }}</button></div>
                        </form>
                    @endif
                </section>
            @endif

            @if ($needsBooks && $may)
                <section class="card">
                    <h2 class="font-semibold">{{ __('dispute.books.title') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('dispute.books.help', ['amount' => Money::show($dispute->given_paisa)]) }}</p>
                    <form method="POST" action="{{ route('panel.disputes.books', $dispute->number) }}" class="mt-3 max-w-md space-y-3" novalidate>
                        @csrf
                        <x-form.select name="category_id" :label="__('dispute.fields.category_id')" :options="$categories" required />
                        <button type="submit" class="btn-primary">{{ __('dispute.books.do') }}</button>
                    </form>
                </section>
            @elseif ($dispute->voucher && Disputes::written($dispute))
                <p class="card text-sm text-gray-600">{{ __('dispute.books.written', ['number' => $dispute->voucher->number]) }}</p>
            @endif

            @if ($may && Disputes::mayAppeal($dispute, 'seller'))
                <section class="card space-y-3">
                    <h2 class="font-semibold">{{ __('dispute.appeal.title') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('dispute.appeal.help', ['time' => $time($dispute->appeal_by)]) }}</p>
                    <form method="POST" action="{{ route('panel.disputes.agree', $dispute->number) }}">@csrf<button type="submit" class="btn-primary">{{ __('dispute.appeal.agree') }}</button></form>
                    <details @if ($errors->has('body')) open @endif>
                        <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('dispute.appeal.no') }}</summary>
                        <form method="POST" action="{{ route('panel.disputes.appeal', $dispute->number) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                            @csrf
                            @include('disputes::partials.words', ['id' => 'appeal', 'label' => __('dispute.appeal.why')])
                            <button type="submit" class="btn-secondary">{{ __('dispute.appeal.do') }}</button>
                        </form>
                    </details>
                </section>
            @endif

            <section class="card">@include('disputes::partials.thread', ['viewer' => 'seller', 'photoRoute' => 'panel.disputes.photo'])</section>

            @if ($talk)
                @allowed('commerce.seller.order.update')
                <form method="POST" action="{{ route('panel.disputes.write', $dispute->number) }}" enctype="multipart/form-data" class="card space-y-3" novalidate>
                    @csrf
                    <p class="text-sm text-gray-600">{{ $dispute->state === Dispute::SELLER ? __('dispute.panel.answer_help', ['time' => $time($dispute->answer_by)]) : __('dispute.panel.more_help') }}</p>
                    @include('disputes::partials.words', ['id' => 'answer', 'label' => __('dispute.panel.answer')])
                    <button type="submit" class="btn-primary">{{ __('dispute.send') }}</button>
                </form>
                @endallowed
            @endif

            @if ($may && in_array($dispute->state, [Dispute::SELLER, Dispute::SUPPORT], true))
                <details class="card">
                    <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('dispute.panel.give') }}</summary>
                    <p class="mt-2 text-sm text-gray-600">{{ __('dispute.panel.give_help', ['wants' => $dispute->wantsLabel()]) }}</p>
                    <form method="POST" action="{{ route('panel.disputes.give', $dispute->number) }}" class="mt-2">@csrf<button type="submit" class="btn-secondary">{{ __('dispute.panel.give_do') }}</button></form>
                </details>
            @endif
        </div>
        <aside class="space-y-4">
            <section class="card">@include('disputes::partials.result')</section>
            <section class="card text-sm">
                <p><a href="{{ route('panel.seller_orders.show', $order) }}" class="btn-link !px-0 font-mono">{{ $order->number }}</a></p>
                <p>{{ $order->buyer_name }}</p>
                <p class="text-gray-600">{{ $order->stateLabel() }} · {{ Money::show($order->total_paisa) }}</p>
            </section>
        </aside>
    </div>
</x-layouts.panel>
