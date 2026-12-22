{{-- M13.16 A new statement. Generated, then hand-edited (batch 15). --}}
<x-layouts.panel :title="__('bank_recons.new')">
    <a href="{{ route('panel.bank_recon.index') }}" class="btn-link !px-0 text-sm">← {{ __('bank_recons.title') }}</a>
    <h1 class="text-xl font-semibold mt-1 mb-4">{{ __('bank_recons.new') }}</h1>
    @if ($options === [])
        <p class="card text-gray-600">{{ __('bank_recons.no_account') }}</p>
    @else
        <form method="POST" action="{{ route('panel.bank_recon.store') }}" class="card max-w-2xl" novalidate>
            @csrf
            @include('bank_recon::bank_recons._form', ['recon' => null])
            <div class="flex gap-2 mt-6">
                <button type="submit" class="btn-primary">{{ __('bank_recons.go_on') }}</button>
                <a href="{{ route('panel.bank_recon.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
            </div>
        </form>
    @endif
</x-layouts.panel>
