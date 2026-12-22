{{-- M13.16 Days and balances put right while the statement is open. Generated, then hand-edited (batch 15). --}}
<x-layouts.panel :title="__('bank_recons.edit')">
    <a href="{{ route('panel.bank_recon.show', $recon) }}" class="btn-link !px-0 text-sm">← {{ $recon->account?->label() }} · {{ $recon->periodText() }}</a>
    <h1 class="text-xl font-semibold mt-1 mb-4">{{ __('bank_recons.edit') }}</h1>
    <form method="POST" action="{{ route('panel.bank_recon.update', $recon) }}" class="card max-w-2xl" novalidate>
        @csrf @method('PUT')
        @include('bank_recon::bank_recons._form', ['next' => ['starts_on' => null, 'opening_paisa' => null]])
        <div class="flex gap-2 mt-6">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.bank_recon.show', $recon) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
    <form method="POST" action="{{ route('panel.bank_recon.destroy', $recon) }}" class="mt-6" onsubmit="return confirm(this.dataset.ask)" data-ask="{{ __('bank_recons.delete_ask') }}">
        @csrf @method('DELETE')
        <button type="submit" class="btn-link text-red-700 !px-0">{{ __('bank_recons.delete') }}</button>
    </form>
</x-layouts.panel>
