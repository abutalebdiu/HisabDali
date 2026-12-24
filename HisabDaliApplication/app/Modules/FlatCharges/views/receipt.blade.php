{{-- M50.02 One receipt: what it was for, papers, words to copy, taking back. Needs what TakeController::receipt gives. Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\FlatCharges\Support\Charges; use App\Support\Display; $live = $receipt->vouchers->filter->isPosted()->count(); @endphp
<x-layouts.panel :title="__('flat_charges.receipt.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('flat_charges.receipt.title') }}: {{ $receipt->flat?->label() }}</h1>
    @include('flat_charges::partials.nav')
    @if ($live < $receipt->vouchers->count())<p class="alert-error mb-3 max-w-2xl">{{ __('flat_charges.receipts.'.($live === 0 ? 'undone' : 'part_undone')) }}</p>@endif
    <div class="max-w-2xl space-y-4">
        <section class="card text-sm"><p class="text-gray-600">{{ Display::date($receipt->day) }} · {{ Display::digits($receipt->number()) }}</p><p class="text-base font-medium">{{ $receipt->party?->name }}</p>
            <ul class="mt-2 divide-y divide-gray-100">@foreach ($parts as $p)<li class="flex justify-between gap-3 py-2"><span>{{ $p->kind === Charges::EXTRA && $p->words ? $p->words : Charges::kind($p->kind) }}@if ($p->words && $p->kind !== Charges::EXTRA)<span class="block text-xs text-gray-600">{{ $p->words }}</span>@endif @if ($p->fund_id && $p->kind !== Charges::RESERVE)<span class="block text-xs text-gray-600">{{ $funds[$p->fund_id] ?? '' }}</span>@endif</span><span class="tabular-nums">{{ SheetList::sum($p->paisa) }}</span></li>@endforeach</ul>
            <p class="flex justify-between border-t border-gray-200 pt-2 text-base font-semibold"><span>{{ __('flat_charges.receipt.total') }}</span><span class="tabular-nums">{{ SheetList::sum((int) $parts->sum('paisa')) }}</span></p>
            <p class="mt-2 text-gray-600">{{ $receipt->account?->optionLabel() }}@if ($receipt->writer) · {{ __('flat_charges.receipts.by', ['name' => $receipt->writer->name]) }}@endif</p>@if ($receipt->fine_why)<p class="text-gray-600">{{ __('flat_charges.fields.fine') }}: {{ $receipt->fine_why }}</p>@endif @if ($receipt->note)<p class="text-gray-600">{{ $receipt->note }}</p>@endif</section>
        <p class="flex flex-wrap gap-2">@foreach (['thermal80', 'a5'] as $p)<a href="{{ route('panel.flat_charges.receipt.print', [$receipt, 'paper' => $p]) }}" class="btn-secondary">{{ __('flat_charges.buttons.print') }} ({{ __('flat_charges.papers.'.$p) }})</a>@endforeach<a href="{{ route('panel.flat_charges.flat', $receipt->asset_id) }}" class="btn-secondary">{{ __('flat_charges.flat.title', ['flat' => $receipt->flat?->label()]) }}</a></p>
        @if ($live > 0)<section class="card">@include('coop_savings::partials.copy', ['text' => $text, 'id' => 'receipt_text'])</section>
            @if ($mayUndo)@include('coop_savings::partials.undo', ['action' => route('panel.flat_charges.receipt.undo', $receipt), 'title' => __('flat_charges.buttons.undo'), 'id' => 'receipt'])@error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror @endif @endif
    </div>
</x-layouts.panel>
