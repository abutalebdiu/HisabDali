{{-- M46.01 One job: what, for whom, until when, the next step, and its money as the quotation has it. Needs $job, $quotation, $prices, $money, $sisters, $steps, $mayQuote, $stepped, $advance, $way, $accounts, $cash. Added by hand (batch 28), steps, proofs, advance and deliveries in batch 29. --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $onward = ['planned' => 'active', 'active' => 'ready', 'ready' => 'delivered'][$job->state] ?? null; $order = ['planned', 'active', 'ready', 'delivered', 'cancelled'];
    $word = fn (string $to) => $job->state === 'cancelled' ? 'again' : (array_search($to, $order, true) < array_search($job->state, $order, true) ? 'back_'.$to : $to);
    $facts = array_filter(['kind' => __('press_estimates.kinds.'.$job->kind), 'quantity' => __('press_estimates.pieces', ['n' => Display::number($job->quantity)]), 'size' => $job->size, 'paper' => $job->paper, 'colours' => $job->colours, 'finishing' => $job->finishing, 'file_place' => $job->file_place]);
    $days = array_filter(['started_on' => $job->started_on, 'ready_on' => $job->ready_on, 'delivered_on' => $job->delivered_on, 'cancelled_on' => $job->cancelled_on]);
@endphp
<x-layouts.panel :title="$job->number()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_jobs.index') }}" class="btn-link !px-0">← {{ __('press_jobs.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $job->name }} @if ($job->urgent)<span class="rounded bg-red-100 px-2 py-0.5 text-sm font-medium text-red-800">{{ __('press_jobs.urgent') }}</span>@endif</h1>
            <p class="text-gray-700">{{ $job->number() }} · {{ $job->customer_name }} · <strong>{{ $job->stateLabel() }}</strong></p>
            <p @class(['text-sm', 'font-medium text-red-700' => $job->isLate(), 'text-gray-600' => ! $job->isLate()])>{{ __('press_jobs.due_line', ['when' => $job->dueText()]) }}@if ($job->isLate()) · {{ __('press_jobs.board.late') }}@endif</p>
            <p class="text-xs text-gray-600">{{ Display::digits($job->code()) }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.press_jobs.card', $job) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('press_jobs.card.open') }}</a>
            @if ($job->isOpen())@allowed('service.press.job.manage')<a href="{{ route('panel.press_jobs.edit', $job) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endallowed @endif
            @allowed('service.press.job.create')<a href="{{ route('panel.press_jobs.create', ['like' => $job->getKey()]) }}" class="btn-secondary">{{ __('press_jobs.copy') }}</a>@endallowed
        </div>
    </div>
    @if ($steps !== [] && Access::allows('service.press.job.manage'))
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_jobs.step') }}</h2>
        {{-- With steps the work goes on there (M46.03); the plain button is only for who does not write them. --}}
        @if ($stepped && $steps !== ['cancelled'])<details class="mt-2" @if ($errors->hasAny(['no_proof', 'no_advance'])) open @endif><summary class="cursor-pointer text-sm text-emerald-800 underline">{{ __('press_steps.skip') }}</summary>@endif
        <div class="mt-2 flex flex-wrap items-start gap-2">@foreach ($steps as $to)@if ($to !== 'cancelled')<form method="POST" action="{{ route('panel.press_jobs.move', $job) }}">@csrf<input type="hidden" name="to" value="{{ $to }}">@if (in_array($to, ['active', 'ready'], true) && in_array($job->state, ['planned', 'active'], true) && ($asks = \App\Modules\PressSteps\Support\JobSteps::asks($job, $to)))@include('press_steps::partials.asks')@endif<button type="submit" class="{{ $to === $onward && ! $stepped ? 'btn-primary !py-3 text-base' : 'btn-secondary' }}">{{ __('press_jobs.moves.'.$word($to)) }}</button></form>@endif @endforeach</div>
        @if ($stepped && $steps !== ['cancelled'])</details>@endif
        @if (in_array('cancelled', $steps, true))
            <details class="mt-3" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('press_jobs.moves.cancelled') }}</summary>
                @if ($quotation)<p class="help">{{ __('press_jobs.cancel_quotation', ['number' => $quotation->displayNumber()]) }}</p>@endif
                <form method="POST" action="{{ route('panel.press_jobs.move', $job) }}" class="mt-2 max-w-md space-y-3" novalidate>@csrf<input type="hidden" name="to" value="cancelled"><x-form.text name="reason" :label="__('press_jobs.reason')" maxlength="200" required /><button type="submit" class="btn-danger">{{ __('press_jobs.moves.cancelled') }}</button></form></details>
        @endif
    </section>
    @endif
    {{-- M46.03 to M46.05 (batch 29): each part checks for itself what else it needs. --}}
    @includeIf('press_steps::partials.job', ['job' => $job])
    @includeIf('press_proofs::partials.job', ['job' => $job])
    @includeIf('press_deliveries::partials.job', ['job' => $job])
    @allowed('service.press.stock.view')@includeIf('press_stock::partials.job', ['job' => $job])@endallowed
    @allowed('service.press.outside.view')@includeIf('press_outside::partials.job', ['job' => $job])@endallowed
    @if ($prices)
        <section class="card mb-4 max-w-3xl" id="money"><h2 class="font-semibold">{{ __('press_jobs.money.title') }}</h2>
            @if ($job->price_paisa !== null)<p class="mt-1 flex justify-between gap-3"><span>{{ __('press_jobs.fields.price') }}</span><span class="font-semibold tabular-nums">{{ Money::show($job->price_paisa) }}</span></p>@endif
            @if ($money)
                <dl class="mt-1 divide-y divide-gray-100 border-t border-gray-100">@foreach (['agreed', 'billed', 'paid', 'due', 'to_bill'] as $k)<div class="flex justify-between gap-3 py-1.5"><dt>{{ __('press_jobs.money.'.$k) }}</dt><dd @class(['tabular-nums', 'font-semibold' => $k === 'due'])>{{ Money::show($money[$k]) }}</dd></div>@endforeach</dl>
                <p class="help">{{ __($sisters > 0 ? 'press_jobs.money.shared' : 'press_jobs.money.from', ['number' => $quotation->displayNumber(), 'n' => Display::number($sisters)]) }}</p>
                @allowed('core.sales.quotation.view')<div class="mt-2 flex flex-wrap gap-2"><a href="{{ route('panel.quotations.show', $quotation) }}" class="btn-secondary">{{ __('press_estimates.quote.open') }}</a>@if ($quotation->canInvoice() && Access::allows('core.sales.sale.create'))<a href="{{ route('panel.quotations.invoice', $quotation) }}" class="btn-secondary">{{ __('press_jobs.money.invoice') }}</a>@endif</div>@endallowed
            @elseif ($job->state !== 'cancelled')
                <p class="mt-1 text-sm text-gray-600">{{ __('press_jobs.money.none') }}</p>
                @if ($job->price_paisa === null)<p class="help">{{ __('press_jobs.money.no_price') }}</p>
                @elseif ($mayQuote && Access::allows('service.press.estimate.create'))<form method="POST" action="{{ route('panel.press_jobs.quote', $job) }}" class="mt-2">@csrf<button type="submit" class="btn-primary">{{ __('press_jobs.money.make') }}</button></form>@endif
            @endif
            @include('press_jobs::partials.advance')
            @if ($job->estimate)<p class="mt-2 text-sm"><a href="{{ route('panel.press_estimates.show', $job->estimate) }}" class="underline">{{ $job->estimate->number() }}</a></p>@endif
        </section>
    @endif
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_jobs.what') }}</h2>
        <dl class="mt-1 divide-y divide-gray-100">@foreach ($facts as $k => $text)<div class="grid grid-cols-[8rem_1fr] gap-3 py-1.5"><dt class="text-gray-600">{{ __('press_jobs.fields.'.$k) }}</dt><dd>{{ $text }}</dd></div>@endforeach
            <div class="grid grid-cols-[8rem_1fr] gap-3 py-1.5"><dt class="text-gray-600">{{ __('press_jobs.proof') }}</dt><dd>{{ $job->proof_on || $job->proof_by ? __('press_jobs.proof_line', ['who' => $job->proof_by ?? '-', 'date' => $job->proof_on ? Display::date($job->proof_on) : '-']) : __('press_jobs.proof_none') }}</dd></div></dl>
        @if ($job->notes)<p class="mt-2 whitespace-pre-line text-sm">{{ $job->notes }}</p>@endif
    </section>
    @if ($job->party_id)<p class="mb-4 text-sm"><a href="{{ route('panel.press_jobs.index', ['party' => $job->party_id]) }}" class="underline">{{ __('press_jobs.of_customer', ['name' => $job->customer_name]) }}</a></p>@endif
    <p class="text-sm text-gray-600">{{ __('press_jobs.by', ['name' => $job->creator?->name ?? '-', 'date' => Display::date($job->created_at->timezone('Asia/Dhaka'))]) }}@foreach ($days as $k => $day) · {{ __('press_jobs.days.'.$k, ['date' => Display::date($day)]) }}@endforeach @if ($job->cancel_reason) · {{ $job->cancel_reason }}@endif</p>
</x-layouts.panel>
