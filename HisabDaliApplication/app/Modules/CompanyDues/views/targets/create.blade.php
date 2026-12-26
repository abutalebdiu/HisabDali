{{-- M60.03 A target of a company: create. Written by hand (batch 36). --}}
<x-layouts.panel :title="__('company_dues.target.new')">
    <a href="{{ route('panel.company_dues.show', $company->party_id) }}" class="btn-link !px-0">← {{ $company->party->name }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('company_dues.target.new') }}: {{ $company->party->name }}</h1>
    <form method="POST" action="{{ route('panel.company_dues.targets.store', $company->party_id) }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ $formKey }}">
        @include('company_dues::targets._form')
        <div class="flex gap-2">
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            <a href="{{ route('panel.company_dues.show', $company->party_id) }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
        </div>
    </form>
</x-layouts.panel>
