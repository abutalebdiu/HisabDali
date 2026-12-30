{{-- M47.02 One invoice: what is on it, issuing it, its money, the text for the client, taking it back. Needs what FreeInvoiceController::show() gives. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $write = Access::allows('service.freelance.invoice.create'); $c = $invoice->currency;
@endphp
<x-layouts.panel :title="$invoice->label()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_invoices.index') }}" class="btn-link !px-0">← {{ __('free_invoices.title') }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $invoice->number() ? Display::digits($invoice->number()) : $invoice->label() }}</h1>
            <p class="text-gray-700">{{ $invoice->party->name }}@if ($invoice->project) · @if (Access::allows('service.freelance.project.view'))<a href="{{ route('panel.free_projects.show', $invoice->project) }}" class="underline">{{ $invoice->project->name }}</a>@else{{ $invoice->project->name }}@endif @endif</p>
            <p class="mt-1 text-sm">@include('free_invoices::partials.status')</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.free_invoices.print', $invoice) }}" class="btn-secondary">{{ __('free_invoices.one.print') }}</a>
            @if ($write && $invoice->isDraft())<a href="{{ route('panel.free_invoices.edit', $invoice) }}" class="btn-secondary">{{ __('ui.edit') }}</a>@endif
            @if ($stand['due_minor'] > 0)@allowed('service.freelance.money.receive')<a href="{{ route('panel.free_invoices.receipts.create', ['invoice' => $invoice->getKey()]) }}" class="btn-primary">{{ __('free_invoices.take_money') }}</a>@endallowed @endif
        </div>
    </div>
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($invoice->cancelled_at)<p class="mb-4 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700">{{ $invoice->voucher_id ? __('free_invoices.one.cancelled', ['day' => Display::day($invoice->cancelled_at), 'why' => $invoice->cancel_reason ?? '—']) : __('free_invoices.one.dropped') }}</p>@endif

    <section class="card mb-4">
        <ul class="divide-y divide-gray-100 text-sm">@foreach ($invoice->lines as $line)<li class="flex justify-between gap-3 py-2"><span class="min-w-0 break-words">{{ $line->words }}<span class="block text-xs text-gray-600">{{ Display::quantity($line->qty) }} × {{ Fx::show($line->price_minor, $c) }}</span></span><span class="shrink-0 tabular-nums">{{ Fx::show($line->amount_minor, $c) }}</span></li>@endforeach</ul>
        <dl class="mt-2 space-y-2 border-t border-gray-200 pt-3 text-sm">
            @if ($invoice->discount_minor > 0)<div class="flex justify-between gap-3 text-gray-700"><dt>{{ __('free_invoices.one.subtotal') }}</dt><dd class="tabular-nums">{{ Fx::show($invoice->subtotal_minor, $c) }}</dd></div><div class="flex justify-between gap-3 text-gray-700"><dt>{{ __('free_invoices.one.discount') }}</dt><dd class="tabular-nums">− {{ Fx::show($invoice->discount_minor, $c) }}</dd></div>@endif
            <div class="flex justify-between gap-3 text-base font-semibold"><dt>{{ __('free_invoices.one.total') }}</dt><dd class="tabular-nums">{{ Fx::showFull($invoice->total_minor, $c) }}</dd></div>
            @if ($stand['paid_minor'] > 0)<div class="flex justify-between gap-3"><dt>{{ __('free_invoices.one.paid') }}</dt><dd class="tabular-nums">{{ Fx::show($stand['paid_minor'], $c) }}</dd></div>
                @if ($stand['due_minor'] > 0)<div class="flex justify-between gap-3 font-semibold text-amber-800"><dt>{{ __('free_invoices.one.due') }}</dt><dd class="tabular-nums">{{ Fx::show($stand['due_minor'], $c) }}</dd></div>@endif @endif
        </dl>
        @if ($invoice->total_paisa !== null && $invoice->isForeign())<p class="mt-2 text-xs text-gray-600">{{ __('free_invoices.booked_at', ['rate' => Fx::showRate((string) $invoice->rate, $c), 'amount' => Money::show($invoice->total_paisa)]) }}</p>@endif
        <p class="mt-2 text-xs text-gray-600">@if ($invoice->issued_on){{ __('free_invoices.fields.day') }}: {{ Display::date($invoice->issued_on) }} · @endif @if ($invoice->due_on){{ __('free_invoices.due_on', ['day' => Display::date($invoice->due_on)]) }} · @endif{{ __('free_invoices.by', ['name' => $invoice->creator?->name ?? '—']) }}@if ($invoice->voucher) <x-book-link :voucher="$invoice->voucher_id" hide before="· " class="underline">{{ __('free_invoices.voucher') }}</x-book-link>@endif</p>
        @if ($invoice->note)<p class="mt-2 whitespace-pre-line text-sm">{{ $invoice->note }}</p>@endif
    </section>

    @if ($write && $invoice->isDraft())
        <section class="card mb-4" id="issue"><h2 class="font-semibold">{{ __('free_invoices.one.issue') }}</h2><p class="help">{{ __('free_invoices.one.issue_help') }}</p>
            @if ($zero)<p class="mt-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('free_invoices.one.zero_price') }}</p>@endif
            <form method="POST" action="{{ route('panel.free_invoices.issue', $invoice) }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2" novalidate>@csrf
                <x-form.date name="day" :label="__('free_invoices.fields.day')" :value="$today" :max="$today" required />
                <x-form.date name="due_on" :label="__('free_invoices.fields.due_on')" :value="$dueDay" />
                @if ($invoice->isForeign())<div class="sm:col-span-2"><x-form.number name="rate" :decimals="4" :label="__('free_invoices.fields.rate', ['currency' => $c])" :value="$rate['rate'] ?? null" :help="($rate ? __('free_invoices.one.rate_last', ['rate' => Display::digits($rate['rate']), 'day' => $rate['day']]).' ' : '').__('free_invoices.one.rate_help')" required /></div>@endif
                <div class="sm:col-span-2"><button type="submit" class="btn-primary w-full sm:w-auto">{{ __('free_invoices.one.issue_save') }}</button></div>
            </form></section>
    @endif

    @if ($invoice->isIssued())
        <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('free_invoices.one.money') }}</h2>
            @if ($money->isEmpty())<p class="text-sm text-gray-600">{{ __('free_invoices.one.no_money') }}</p>
            @else<ul class="divide-y divide-gray-100 text-sm">@foreach ($money as $row)<li><a href="{{ route('panel.free_invoices.receipts.show', $row->receipt_id) }}" @class(['flex justify-between gap-3 py-2 hover:underline', 'text-gray-500 line-through' => ! $row->receipt->stands()])><span>{{ Display::date($row->receipt->day) }} · {{ $row->receipt->kindLabel() }}</span><span class="tabular-nums">{{ Fx::show($row->minor, $c) }}</span></a></li>@endforeach</ul>@endif
            @if ($ahead > 0)@allowed('service.freelance.money.receive')
                <form method="POST" action="{{ route('panel.free_invoices.use', $invoice) }}" class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 p-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}"><p class="mb-2 text-sm font-medium">{{ __('free_invoices.one.advance', ['amount' => Fx::show($ahead, $c)]) }}</p>
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="minor" :label="__('free_invoices.one.advance_minor')" :help="__('free_invoices.one.advance_help')" /><x-form.date name="day" id="use_day" :label="__('free_receipts.fields.day')" :value="$today" :max="$today" required /></div>
                    <button type="submit" class="btn-secondary mt-3">{{ __('free_invoices.one.advance_use') }}</button></form>
            @endallowed @endif
        </section>
        <section class="card mb-4"><h2 class="font-semibold">{{ __('free_invoices.one.text') }}</h2><p class="help mb-2">{{ __('free_invoices.one.text_help') }}</p>
            @include('free_invoices::partials.copy_text', ['id' => 'mail_text', 'label' => __('free_invoices.one.text')])
            <p class="mt-3 text-sm">{{ $invoice->sent_at ? __('free_invoices.one.sent_on', ['day' => Display::day($invoice->sent_at), 'name' => $sender ?? '—']) : __('free_invoices.one.not_sent') }}</p>
            @if ($write)<form method="POST" action="{{ route('panel.free_invoices.sent', $invoice) }}" class="mt-2">@csrf<input type="hidden" name="sent" value="{{ $invoice->sent_at ? 0 : 1 }}"><button type="submit" class="{{ $invoice->sent_at ? 'btn-link !px-0 text-sm' : 'btn-secondary' }}">{{ __('free_invoices.one.'.($invoice->sent_at ? 'unsent' : 'sent')) }}</button></form>@endif
        </section>
    @endif

    @if ($write && ! $invoice->isDraft())
        <form method="POST" action="{{ route('panel.free_invoices.copy', $invoice) }}" class="card mb-4">@csrf<input type="hidden" name="form_key" value="{{ $key }}"><p class="mb-2 text-sm text-gray-600">{{ __('free_invoices.one.copy_help') }}</p><button type="submit" class="btn-secondary">{{ __('free_invoices.one.copy') }}</button></form>
    @endif
    @if ($invoice->isIssued() && Access::allows('service.freelance.money.manage'))
        @include('free_invoices::partials.take_back', ['action' => route('panel.free_invoices.cancel', $invoice), 'title' => __('free_invoices.one.cancel'), 'help' => __('free_invoices.one.cancel_help'), 'id' => 'invoice_cancel'] + ($stand['paid_minor'] > 0 ? ['yes' => __('free_invoices.one.keep_money', ['amount' => Fx::show($stand['paid_minor'], $c)])] : []))
    @elseif ($invoice->isDraft() && $write)
        <form method="POST" action="{{ route('panel.free_invoices.drop', $invoice) }}" class="mt-4">@csrf<p class="mb-1 text-xs text-gray-600">{{ __('free_invoices.one.drop_help') }}</p><button type="submit" class="btn-link !px-0 text-sm text-red-700">{{ __('free_invoices.one.drop') }}</button></form>
    @endif
</x-layouts.panel>
