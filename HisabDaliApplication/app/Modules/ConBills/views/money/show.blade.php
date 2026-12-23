{{-- M45.05 One entry of money, or what was written off or settled (/panel/con_bills/money/{entry}). Needs $entry, $settled. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $project = $entry->project; @endphp
<x-layouts.panel :title="$entry->kindLabel()">
    <p class="mb-2 text-sm">@if ($project)<a href="{{ route('panel.con_bills.project', $project) }}" class="btn-link !px-0">← {{ $project->name }}</a>@else<a href="{{ route('panel.con_bills.deductions') }}" class="btn-link !px-0">← {{ __('con_bills.nav.deductions') }}</a>@endif</p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $entry->kindLabel() }}</h1>
    <p class="mb-4 text-gray-700">{{ $project?->label() }}@unless ($entry->stands()) <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-700">{{ __('con_bills.reversed') }}</span>@endunless</p>
    @if ($entry->hasReceipt())<p class="mb-3"><a href="{{ route('panel.con_bills.money.print', $entry) }}" target="_blank" rel="noopener" class="btn-secondary">{{ __('con_bills.receipt.print') }}</a></p>@endif
    @error('form')<p class="error mb-3" role="alert">{{ $message }}</p>@enderror
    <section class="card mb-4"><dl class="space-y-2 text-sm">
        <div class="flex justify-between gap-3 text-base font-semibold"><dt>{{ __('con_bills.money.whole') }}</dt><dd class="tabular-nums">{{ Money::show($entry->amount_paisa) }}</dd></div>
        @if ($entry->cash_paisa > 0)<div class="flex justify-between gap-3"><dt>{{ __($entry->kind === 'advance_back' ? 'con_bills.give_back.cash' : 'con_bills.money.cash') }}</dt><dd class="tabular-nums">{{ Money::show($entry->cash_paisa) }}</dd></div>@endif
        @foreach ($entry->deductions as $cut)<div class="flex justify-between gap-3"><dt>{{ __('con_bills.fields.'.$cut->kind) }}<span class="block text-xs text-gray-600">{{ $cut->paper_no }}@if ($cut->paper_on) {{ Display::date($cut->paper_on) }}@endif · {{ __('con_bills.deduction.'.($cut->hasPaper() ? 'got' : 'missing')) }}</span></dt><dd class="tabular-nums">{{ Money::show($cut->amount_paisa) }}</dd></div>@endforeach
        @if ($entry->retention_paisa > 0)<div class="flex justify-between gap-3"><dt>{{ __('con_bills.money.retention_more') }}</dt><dd class="tabular-nums">{{ Money::show($entry->retention_paisa) }}</dd></div>@endif
        @if ($entry->other_paisa > 0)<div class="flex justify-between gap-3"><dt>{{ $entry->other_words }}</dt><dd class="tabular-nums">{{ Money::show($entry->other_paisa) }}</dd></div>@endif
    </dl>
        <p class="mt-3 text-xs text-gray-600">{{ Display::date($entry->day) }} · {{ __('con_bills.by', ['name' => $entry->creator?->name ?? '—']) }} · <a href="{{ route('panel.vouchers.show', $entry->voucher_id) }}" class="underline">{{ __('con_bills.voucher') }} {{ Display::digits($entry->voucher->number) }}</a></p>
        @if ($entry->note)<p class="mt-1 text-sm">{{ $entry->note }}</p>@endif
    </section>
    @if ($entry->payments->isNotEmpty())<section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('con_bills.money.bills') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($entry->payments as $payment)<li class="flex justify-between gap-3 py-2"><a href="{{ route('panel.con_bills.show', $payment->bill) }}" class="underline">{{ $payment->bill->label() }}</a><span class="tabular-nums">{{ Money::show($payment->amount_paisa) }}</span></li>@endforeach</ul></section>@endif
    @if ($settled->isNotEmpty())<section class="card mb-4"><h2 class="mb-1 font-semibold">{{ __('con_bills.money.settled_rows') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach ($settled as $row)<li class="flex justify-between gap-3 py-2"><span>{{ $row->project->name }}<span class="block text-xs text-gray-600">{{ Display::date($row->entry->day) }} {{ $row->paper_no }}</span></span><span class="tabular-nums">{{ Money::show($row->amount_paisa) }}</span></li>@endforeach</ul></section>@endif
    @if (Access::allows('service.contractor.money.receive') && $entry->stands())@foreach ($entry->deductions as $cut)@include('con_bills::deductions.paper', ['row' => $cut])@endforeach @endif
    @if ($entry->stands())@allowed('service.contractor.money.manage')@include('con_bills::partials.take_back', ['action' => route('panel.con_bills.money.reverse', $entry), 'title' => __('con_bills.money.take_back'), 'help' => null, 'id' => 'money_back'])@endallowed @endif
</x-layouts.panel>
