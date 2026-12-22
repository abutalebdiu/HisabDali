{{-- M20.02 One dispute for HisabDali: read both sides, decide, look whether money came. Needs $dispute, $messages, $decisions, $most, $others, $returns. Added by hand (batch 16). --}}
@php
    use App\Modules\Disputes\Models\Dispute; use App\Modules\Disputes\Support\DisputeSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    [$least, $longest] = (array) DisputeSettings::get('note'); $button = '!bg-indigo-600 hover:!bg-indigo-700'; $order = $dispute->order;
@endphp
<x-layouts.admin :title="$dispute->number">
    <a href="{{ route('admin.disputes.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('dispute.admin.title') }}</a>
    <h1 class="mt-2 mb-4 flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl"><span class="font-mono">{{ $dispute->number }}</span> @include('disputes::partials.state')</h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">@include('disputes::partials.thread', ['viewer' => 'support', 'photoRoute' => 'admin.disputes.photo'])</section>
            @include('shop_chats::partials.admin_order', ['order' => $order])

            @if ($decisions !== [])
                <form method="POST" action="{{ route('admin.disputes.decide', $dispute->number) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('dispute.admin.decide'.($dispute->state === Dispute::APPEAL ? '_again' : '')) }}</h2>
                    <p class="help">{{ __('dispute.admin.decide_help', ['days' => Display::number((int) DisputeSettings::get('appeal_days')), 'pay' => Display::number((int) DisputeSettings::get('pay_days'))]) }}</p>
                    <x-form.select name="decision" :label="__('dispute.fields.decision')" :options="array_intersect_key(__('dispute.what'), array_flip($decisions))" required />
                    @if (in_array(Dispute::PART, $decisions, true))<x-form.number name="amount" :label="__('dispute.fields.amount')" :help="__('dispute.most_help', ['most' => Money::show($most)])" :decimals="2" />@endif
                    @if (in_array(Dispute::RETURN, $decisions, true))<x-form.select name="way_back_by" :label="__('dispute.fields.way_back_by')" :options="['seller' => __('dispute.sides.seller'), 'buyer' => __('dispute.sides.buyer')]" />@endif
                    <x-form.textarea name="note" :label="__('dispute.fields.note')" :minlength="$least" :maxlength="$longest" required />
                    <button type="submit" class="btn-primary {{ $button }}">{{ __('dispute.admin.decide_do') }}</button>
                </form>
            @endif

            @if ($dispute->state === Dispute::CHECK)
                @allowed('admin.dispute.money')
                <form method="POST" action="{{ route('admin.disputes.check', $dispute->number) }}" class="card space-y-3" novalidate>
                    @csrf
                    <h2 class="font-semibold">{{ __('dispute.admin.check') }}</h2>
                    <p class="help">{{ __('dispute.admin.check_help') }}</p>
                    <x-form.select name="came" :label="__('dispute.fields.came')" :options="__('dispute.admin.came')" required />
                    @include('disputes::partials.words', ['id' => 'check', 'photos' => false, 'label' => __('dispute.fields.note')])
                    <button type="submit" class="btn-primary {{ $button }}">{{ __('ui.save') }}</button>
                </form>
                @endallowed
            @endif

            @if (Access::allowsAny(['admin.dispute.decide', 'admin.dispute.money']))
                <details class="card">
                    <summary class="cursor-pointer text-sm font-medium">{{ __('dispute.admin.write') }}</summary>
                    <form method="POST" action="{{ route('admin.disputes.write', $dispute->number) }}" enctype="multipart/form-data" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <x-form.checkbox name="own_note" :label="__('dispute.admin.note')" />
                        @include('disputes::partials.words', ['id' => 'write'])
                        <button type="submit" class="btn-secondary">{{ __('dispute.send') }}</button>
                    </form>
                </details>
            @endif
        </div>
        <aside class="space-y-4">
            <section class="card">@include('disputes::partials.result')</section>
            <section class="card space-y-2 text-sm">
                <p>@if (Access::allows('admin.shop_order.view'))<a href="{{ route('admin.shop_orders.show', $order->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $order->number }}</a>@else<span class="font-mono">{{ $order->number }}</span>@endif · {{ $order->stateLabel() }}</p>
                <p><span class="text-gray-500">{{ __('dispute.seller') }}:</span> {{ $dispute->business?->name }}</p>
                <p><span class="text-gray-500">{{ __('dispute.buyer_word') }}:</span> {{ $order->buyer_name }} · {{ Display::digits($order->maskedMobile()) }}</p>
                <p><span class="text-gray-500">{{ __('dispute.admin.order_total') }}:</span> {{ Money::show($order->total_paisa) }}</p>
                <p><span class="text-gray-500">{{ __('dispute.admin.most') }}:</span> {{ Money::show($most) }}</p>
                @if ($dispute->complaint)<p>@allowed('admin.complaint.view')<a href="{{ route('admin.complaints.show', $dispute->complaint->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $dispute->complaint->number }}</a>@else{{ $dispute->complaint->number }}@endallowed {{ $dispute->complaint->kindLabel() }}</p>@endif
                @foreach ($returns as $return)<p><span class="font-mono">{{ $return->number }}</span> {{ $return->stateLabel() }}@if ($return->refund_paisa > 0) · {{ Money::show($return->refund_paisa) }}@endif</p>@if (filled($return->answer_note))<p class="text-gray-600">{{ __('order_return.answer') }}: {{ $return->answer_note }}</p>@endif @endforeach
            </section>
            @if ($others->isNotEmpty())
                <section class="card text-sm"><h2 class="font-semibold">{{ __('dispute.admin.earlier') }}</h2>
                    <ul class="mt-2 space-y-1">@foreach ($others as $row)<li><a href="{{ route('admin.disputes.show', $row->number) }}" class="font-mono text-indigo-700 hover:underline">{{ $row->number }}</a> {{ $row->stateLabel() }}</li>@endforeach</ul></section>
            @endif
        </aside>
    </div>
</x-layouts.admin>
