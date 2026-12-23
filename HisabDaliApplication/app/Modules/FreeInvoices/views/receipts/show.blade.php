{{-- M47.02 One step of a client's money. Needs $receipt, $wallet. Added by hand (batch 29). --}}
@php
    use App\Modules\FreeProjects\Support\Fx; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $c = $receipt->currency; $pays = $receipt->kind === 'payment'; $stands = $receipt->stands(); $place = $wallet?->label() ?? $receipt->account?->name;
@endphp
<x-layouts.panel :title="$receipt->kindLabel()">
    <p class="mb-2 text-sm"><a href="{{ route('panel.free_invoices.receipts.index') }}" class="btn-link !px-0">← {{ __('free_receipts.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $receipt->kindLabel() }}</h1>
    <p class="mb-4 text-gray-700">{{ $receipt->party?->name }}@unless ($stands) <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('free_receipts.reversed') }}</span>@endunless</p>
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4"><dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-3 text-base font-semibold"><dt>{{ __('free_receipts.fields.minor_plain') }}</dt><dd class="tabular-nums">{{ Fx::showFull($receipt->minor, $c) }}</dd></div>
        @foreach (['fee', 'transfer'] as $cut)@if ($receipt->{$cut.'_minor'} > 0)<div class="flex justify-between gap-3"><dt>{{ __('free_receipts.one.'.$cut) }}</dt><dd class="tabular-nums">− {{ Fx::show($receipt->{$cut.'_minor'}, $c) }}</dd></div>@endif @endforeach
        @if ($receipt->tax_paisa > 0)<div class="flex justify-between gap-3"><dt>{{ __('free_receipts.one.tax') }}</dt><dd class="tabular-nums">− {{ Money::show($receipt->tax_paisa) }}</dd></div>@endif
        @if ($receipt->got_paisa > 0)<div class="flex justify-between gap-3 border-t border-gray-100 pt-2"><dt>{{ __('free_receipts.one.'.($pays ? ($wallet ? 'net_wallet' : 'net') : 'back')) }}@if ($place)<span class="block text-xs text-gray-600">{{ $place }}</span>@endif</dt><dd class="text-right font-semibold tabular-nums">@if ($wallet){{ Fx::show($receipt->netMinor(), $c) }}<span class="block text-xs font-normal text-gray-600">{{ __('free_invoices.in_books', ['amount' => Money::show($receipt->got_paisa)]) }}</span>@else{{ Money::show($receipt->got_paisa) }}@endif</dd></div>@endif
        @if ($receipt->rate !== null && $receipt->isForeign())<div class="flex justify-between gap-3 text-gray-600"><dt>{{ __('free_receipts.one.rate') }}</dt><dd class="tabular-nums">{{ Fx::showRate((string) $receipt->rate, $c) }}</dd></div>@endif
    </dl>
        <p class="mt-3 text-xs text-gray-600">{{ Display::date($receipt->day) }} · {{ __('free_invoices.by', ['name' => $receipt->creator?->name ?? '—']) }} · <a href="{{ route('panel.vouchers.show', $receipt->voucher_id) }}" class="underline">{{ __('free_invoices.voucher') }} {{ Display::digits((string) $receipt->voucher->number) }}</a></p>
        @if ($receipt->note)<p class="mt-1 text-sm">{{ $receipt->note }}</p>@endif
    </section>
    <section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('free_receipts.one.rows') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($receipt->rows as $row)<li class="flex justify-between gap-3 py-2">
        <span class="min-w-0">@if ($row->invoice)<a href="{{ route('panel.free_invoices.show', $row->invoice) }}" class="underline">{{ Display::digits($row->invoice->label()) }}</a>@if ($row->minor < 0) · {{ __('free_receipts.one.off_invoice') }}@endif @else{{ __('free_receipts.one.'.($row->minor > 0 ? 'ahead' : 'ahead_used')) }}@endif @if ($row->project)<span class="block text-xs text-gray-600">{{ $row->project->name }}</span>@endif</span>
        <span class="shrink-0 tabular-nums">{{ Fx::show(abs($row->minor), $c) }}</span></li>@endforeach</ul></section>
    @if ($pays && $receipt->isForeign() && $receipt->account_id)
        <section class="card mb-4"><h2 class="font-semibold">{{ __('free_receipts.form.paper') }}</h2><p class="help">{{ __('free_receipts.form.paper_help') }}</p>
            @if ($stands && Access::allows('service.freelance.money.receive'))
                <form method="POST" action="{{ route('panel.free_invoices.receipts.paper', $receipt) }}" class="mt-3 grid max-w-2xl gap-3 sm:grid-cols-2" novalidate>@csrf<x-form.text name="certificate_no" :label="__('free_receipts.fields.certificate_no')" :value="$receipt->certificate_no" maxlength="80" /><x-form.date name="certificate_on" :label="__('free_receipts.fields.certificate_on')" :value="$receipt->certificate_on?->toDateString()" />
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="certificate_got" value="1" class="size-5" @checked($receipt->certificate_got_at)>{{ __('free_receipts.fields.certificate_got') }}</label><div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('free_receipts.one.paper_save') }}</button></div></form>
            @else<p class="mt-2 text-sm">{{ $receipt->certificate_no ?? '—' }} · {{ $receipt->certificate_got_at ? __('free_receipts.fields.certificate_got') : __('free_receipts.no_paper') }}</p>@endif</section>
    @endif
    @if ($stands)@allowed('service.freelance.money.manage')@include('free_invoices::partials.take_back', ['action' => route('panel.free_invoices.receipts.reverse', $receipt), 'title' => __('free_receipts.one.take_back'), 'help' => __('free_receipts.one.take_back_help'), 'id' => 'receipt_back'])@endallowed @endif
</x-layouts.panel>
