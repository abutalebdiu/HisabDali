{{-- M62.02, M62.03 One order: what, all, paid, left, the pieces, deliveries and money. Needs $order, $money (OrderMoney::figures), $papers, $text, $accounts, $cash, $key. Added by hand (batch 37). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $take = Access::allows('commerce.tailoring.order.create'); $manage = Access::allows('commerce.tailoring.order.manage'); $see = Access::allows('commerce.tailoring.measure.view'); $row = 'flex justify-between gap-3';
    $ready = $order->pieces->contains(fn ($p) => $p->step === 'done'); $over = $order->isOpen() ? 0 : $money['over'];
@endphp
<x-layouts.panel :title="__('tailor_orders.one', ['n' => $order->number()])">
    <a href="{{ route('panel.tailor_orders.index') }}" class="btn-link !px-0">← {{ __('tailor_orders.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('tailor_orders.one', ['n' => $order->number()]) }} · {{ $order->name() }}</h1>
            <p @class(['font-medium text-rose-700' => $order->isLate(), 'text-gray-700' => ! $order->isLate()])>{{ __('tailor_orders.due_day', ['day' => Display::date($order->due_on)]) }}@if ($order->trial_on) · {{ __('tailor_orders.trial_day', ['day' => Display::date($order->trial_on)]) }}@endif @if ($order->urgent) · {{ __('tailor_orders.urgent') }}@endif</p>
            <p class="text-sm text-gray-600">{{ Display::digits($order->code()) }}</p></div>
        @include('tailor_orders::partials.state')
    </div>
    <div class="max-w-3xl space-y-4">
        @if ($order->cancel_reason)<p class="card text-sm">{{ __('tailor_orders.show.cancelled', ['reason' => $order->cancel_reason]) }}</p>@endif
        <div class="flex flex-wrap gap-2">
            @if ($take && $ready)<a href="{{ route('panel.tailor_deliveries.give', $order) }}" class="btn-primary">{{ __('tailor_orders.show.give') }}</a>@endif
            @if (Access::allows('commerce.tailoring.work.manage') && $order->state !== 'cancelled')<a href="{{ route('panel.tailor_work.show', $order) }}" class="btn-secondary">{{ __('tailor_orders.show.work') }}</a>@endif
            <a href="{{ route('panel.tailor_orders.memo', $order) }}" class="btn-secondary">{{ __('tailor_orders.show.memo') }}</a>
            @if ($manage && $order->isOpen())<a href="{{ route('panel.tailor_orders.edit', $order) }}" class="btn-secondary">{{ __('tailor_orders.show.change') }}</a>@endif
        </div>

        <section class="card !p-0"><ul class="divide-y divide-gray-100">
            @foreach ($order->lines as $line)
                <li class="px-4 py-3"><p class="{{ $row }}"><span class="font-medium">{{ $line->label() }} · {{ __('tailor_orders.n_pieces', ['n' => Display::number($line->pieces)]) }} × {{ Money::show($line->price_paisa) }}</span><span class="shrink-0">{{ Money::show($line->amountPaisa()) }}</span></p>
                    @if ($line->model)<p class="text-sm text-gray-700">{{ __('tailor_orders.fields.model') }}: {{ $line->model }}</p>@endif
                    <p class="text-sm text-gray-700">{{ __('tailor_orders.fields.cloth') }}: {{ __('tailor_orders.cloth.'.$line->cloth) }}@if ($line->clothItem) · {{ $line->clothItem->name }}@endif @if ($line->cloth_words) · {{ $line->cloth_words }}@endif @if ($line->swatch) · {{ __('tailor_orders.show.swatch') }}@endif</p>
                    <p class="text-sm text-gray-600">{{ $line->figures === null ? __('tailor_orders.show.no_figures') : __('tailor_measures.measured', ['day' => Display::date($line->measured_on)]) }}</p>
                    @if ($see && $line->figures !== null)<details class="text-sm"><summary class="cursor-pointer text-emerald-800">{{ __('tailor_orders.show.figures') }}</summary>@include('tailor_measures::partials.figures', ['set' => $line->figures])</details>@endif
                </li>
            @endforeach
            <li class="space-y-1 px-4 py-3 text-sm">
                @if ($order->urgent_paisa > 0)<p class="{{ $row }}"><span>{{ __('tailor_orders.fields.urgent_sum') }}</span><span>{{ Money::show($order->urgent_paisa) }}</span></p>@endif
                @if ($order->discount_paisa > 0)<p class="{{ $row }}"><span>{{ __('tailor_orders.figures.discount') }}</span><span>- {{ Money::show($order->discount_paisa) }}</span></p>@endif
                @if ($money['cloth'] > 0)<p class="{{ $row }}"><span>{{ __('tailor_orders.figures.cloth') }}</span><span>{{ Money::show($money['cloth']) }}</span></p>@endif
                <p class="{{ $row }}"><span>{{ __('tailor_orders.figures.sewing') }}</span><span>{{ Money::show($money['sewing']) }}</span></p>
                <p class="{{ $row }} text-base font-semibold"><span>{{ __('tailor_orders.figures.total') }}</span><span>{{ Money::show($money['total']) }}</span></p>
                <p class="{{ $row }}"><span>{{ __('tailor_orders.figures.paid') }}</span><span>{{ Money::show($money['paid']) }}</span></p>
                <p class="{{ $row }} text-base font-semibold"><span>{{ __($over > 0 ? 'tailor_orders.figures.over' : 'tailor_orders.figures.due') }}</span><span>{{ Money::show($over > 0 ? $over : $money['due']) }}</span></p>
            </li></ul></section>

        @if ($take && $money['due'] > 0)
            <form method="POST" action="{{ route('panel.tailor_orders.pay', $order) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
                <h2 class="font-semibold">{{ __('tailor_orders.show.pay') }}</h2>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="paid" :label="__('tailor_orders.fields.paid')" /><x-form.select name="account_id" :label="__('tailor_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>
                <button type="submit" class="btn-primary mt-3">{{ __('tailor_orders.show.pay_save') }}</button></form>
        @endif
        @if ($manage && $over > 0)
            <form method="POST" action="{{ route('panel.tailor_orders.settle', $order) }}" class="card" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
                <h2 class="font-semibold">{{ __('tailor_orders.show.over') }}</h2><p class="help">{{ __('tailor_orders.show.over_help') }}</p>
                <div class="mt-2 grid grid-cols-2 gap-3"><x-form.number name="back" :label="__('tailor_orders.fields.back')" :value="rtrim(rtrim(Money::toTaka($over), '0'), '.')" /><x-form.select name="account_id" :label="__('tailor_orders.fields.account_id')" :options="$accounts" :value="$cash" /></div>
                <div class="mt-3 flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ __('tailor_orders.show.back_save') }}</button><button type="submit" name="keep" value="1" class="btn-secondary">{{ __('tailor_orders.show.keep_save') }}</button></div></form>
        @endif

        <section class="card"><h2 class="font-semibold">{{ __('tailor_orders.show.pieces') }}</h2><ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($order->pieces as $piece)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span><span class="font-semibold tabular-nums">{{ $piece->tagText() }}</span> {{ $order->lines->firstWhere('id', $piece->line_id)?->label() }} · {{ __('tailor_work.at.'.$piece->step) }}@if ($piece->worker_name) · {{ $piece->worker_name }}@endif @if ($piece->fix_note && $piece->step === 'fix')<span class="block text-amber-900">{{ $piece->fix_note }}</span>@endif</span>
                @if ($take && $piece->step === 'given' && $order->state !== 'cancelled')<details><summary class="cursor-pointer text-emerald-800">{{ __('tailor_work.fitting.title') }}</summary><form method="POST" action="{{ route('panel.tailor_deliveries.fitting', $piece) }}" class="mt-2 flex gap-2">@csrf<input type="text" name="what" maxlength="300" class="input" placeholder="{{ __('tailor_work.fitting.what') }}" aria-label="{{ __('tailor_work.fitting.what') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('tailor_work.fitting.save') }}</button></form></details>@endif</li>@endforeach
        </ul></section>

        @if ($order->bills->isNotEmpty() || $papers->isNotEmpty() || $order->clothVoucher)
            <section class="card text-sm"><h2 class="font-semibold">{{ __('tailor_orders.show.papers') }}</h2><ul class="mt-2 divide-y divide-gray-100">
                @if ($order->clothVoucher)<li class="{{ $row }} py-2"><span>{{ __('tailor_orders.show.cloth_sale', ['number' => Display::digits((string) $order->clothVoucher->number)]) }}@if ($order->clothVoucher->status !== 'posted') ({{ __('tailor_orders.show.gone') }})@endif</span><span>{{ Money::show((int) $order->clothVoucher->total_paisa) }}</span></li>@endif
                @foreach ($order->bills as $bill)<li class="py-2"><p class="{{ $row }}"><span>{{ Display::date($bill->billed_on) }} · {{ __('tailor_orders.show.bill_'.$bill->kind, ['n' => Display::number($bill->pieces)]) }}@unless ($bill->stands()) ({{ __('tailor_orders.show.gone') }})@endunless</span><span>{{ Money::show((int) ($bill->voucher?->total_paisa ?? 0)) }}</span></p>
                    @if ($bill->stands())<div class="flex flex-wrap items-center gap-3">@if ($bill->kind === 'delivery')<a href="{{ route('panel.tailor_deliveries.receipt', $bill) }}" class="btn-link !px-0">{{ __('tailor_orders.show.receipt') }}</a>@endif
                        @if ($manage)<details><summary class="cursor-pointer text-gray-600">{{ __('tailor_orders.show.undo') }}</summary><form method="POST" action="{{ route('panel.tailor_deliveries.undo', $bill) }}" class="mt-2 flex gap-2">@csrf<input type="text" name="reason" maxlength="200" class="input" placeholder="{{ __('tailor_orders.fields.reason') }}" aria-label="{{ __('tailor_orders.fields.reason') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('tailor_orders.show.undo') }}</button></form></details>@endif</div>@endif</li>@endforeach
                @foreach ($papers as $paper)<li class="{{ $row }} py-2"><span>{{ Display::date($paper->voucher_date) }} · {{ __($paper->voucher_type === 'collection' ? 'tailor_orders.show.money_in' : 'tailor_orders.show.money_back') }}@if ($paper->status !== 'posted') ({{ __('tailor_orders.show.gone') }})@endif</span><span>{{ $paper->voucher_type === 'collection' ? '' : '- ' }}{{ Money::show((int) $paper->total_paisa) }}</span></li>@endforeach
            </ul></section>
        @endif

        <section class="card text-sm"><h2 class="font-semibold">{{ __('tailor_orders.show.text') }}</h2><p class="mt-2 select-all whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $text }}</p>
            @include('tailor_sms::partials.consent')
            @if ($order->notes)<p class="mt-2 whitespace-pre-line">{{ $order->notes }}</p>@endif
            @if ($order->creator)<p class="mt-2 text-gray-600">{{ __('tailor_orders.show.by', ['name' => $order->creator->name, 'day' => Display::date($order->taken_on)]) }}</p>@endif
            @if (Access::allows('core.party.party.view'))<p class="mt-2"><a href="{{ route('panel.parties.show', $order->party_id) }}" class="btn-link !px-0">{{ __('tailor_orders.show.customer') }}</a></p>@endif</section>
        @if ($manage && $order->isOpen())<p><a href="{{ route('panel.tailor_orders.cancel', $order) }}" class="btn-link !px-0 text-rose-700">{{ __('tailor_orders.cancel.title') }}</a></p>@endif
    </div>
</x-layouts.panel>
