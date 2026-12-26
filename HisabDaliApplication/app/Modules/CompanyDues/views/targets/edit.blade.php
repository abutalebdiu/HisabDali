{{-- M60.03 A target of a company: edit. Written by hand (batch 36). --}}
<x-layouts.panel :title="__('company_dues.target.edit')">
    <a href="{{ route('panel.company_dues.show', $company->party_id) }}" class="btn-link !px-0">← {{ $company->party->name }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('company_dues.target.edit') }}: {{ $company->party->name }}</h1>
    <form method="POST" action="{{ route('panel.company_dues.targets.update', [$company->party_id, $target]) }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        @method('PUT')
        
        @include('company_dues::targets._form')
        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.company_dues.show', $company->party_id) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
    <form method="POST" action="{{ route('panel.company_dues.targets.destroy', [$company->party_id, $target]) }}" class="mt-4 text-sm">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-link !px-0 text-rose-700">{{ __('company_dues.target.remove') }}</button>
    </form>
</x-layouts.panel>
