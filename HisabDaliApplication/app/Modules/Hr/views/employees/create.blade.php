{{-- M79.01 Add an employee. Added by hand (batch 18). --}}
<x-layouts.panel :title="__('hr.new')">
    <a href="{{ route('panel.employees.index') }}" class="btn-link !px-0">← {{ __('hr.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('hr.new') }}</h1>
    <form method="POST" action="{{ route('panel.employees.store') }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf
        @include('hr::employees._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.employees.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
