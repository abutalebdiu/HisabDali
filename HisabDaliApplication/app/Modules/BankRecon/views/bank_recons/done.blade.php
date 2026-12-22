{{-- M13.16 A finished statement: the closing sheet, print, CSV, opening again. Added by hand (batch 15). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('bank_recons.title')">
    <a href="{{ route('panel.bank_recon.index', ['account' => $recon->account_id]) }}" class="btn-link !px-0 text-sm">← {{ __('bank_recons.title') }}</a>
    <div class="flex flex-wrap items-start justify-between gap-3 mt-1 mb-4">
        <div>
            <h1 class="text-xl font-semibold">{{ $recon->account?->label() }}</h1>
            <p class="text-sm text-gray-600">{{ $recon->periodText() }} @include('bank_recon::bank_recons._state')</p>
            <p class="text-xs text-gray-500">{{ __('bank_recons.finished_by', ['name' => $recon->finisher?->name ?? '-', 'date' => Display::date($recon->finished_at?->timezone('Asia/Dhaka'))]) }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('panel.bank_recon.sheet', $recon) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('bank_recons.sheet.print') }}</a>
            <a href="{{ route('panel.bank_recon.csv', $recon) }}" class="btn-secondary">CSV</a>
        </div>
    </div>
    @if (filled($recon->finish_note))<p class="card mb-4 text-sm">{{ __('bank_recons.finish.note') }}: {{ $recon->finish_note }}</p>@endif
    <section class="card mb-4">@include('bank_recon::bank_recons._steps', ['figures' => $sheet['figures']])</section>
    @foreach (['only_bank', 'only_books'] as $part)
        <section class="card mb-4"><h2 class="font-semibold mb-2">{{ __('bank_recons.sheet.'.$part) }}</h2>@include('bank_recon::bank_recons._only', ['rows' => $sheet[$part]])</section>
    @endforeach
    <details class="card mb-6"><summary class="cursor-pointer font-semibold">{{ __('bank_recons.sheet.matched') }} ({{ Display::number($sheet['matched']->count()) }})</summary>
        @include('bank_recon::bank_recons._matched', ['matched' => $sheet['matched'], 'mayUndo' => false])</details>

    @allowed('core.ledger.bank_recon.finish')
    <details class="card" @if ($errors->has('reason')) open @endif>
        <summary class="cursor-pointer text-sm">{{ __('bank_recons.reopen.title') }}</summary>
        <form method="POST" action="{{ route('panel.bank_recon.reopen', $recon) }}" class="mt-3 flex flex-wrap items-end gap-3" novalidate>
            @csrf
            <div class="grow max-w-xl"><x-form.text name="reason" :label="__('bank_recons.reopen.reason')" maxlength="300" required /></div>
            <button type="submit" class="btn-secondary">{{ __('bank_recons.reopen.do') }}</button>
        </form>
    </details>
    @endallowed
</x-layouts.panel>
