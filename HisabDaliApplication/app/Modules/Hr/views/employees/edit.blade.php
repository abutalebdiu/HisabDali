{{-- M79.01 Change an employee. Added by hand (batch 18). --}}
<x-layouts.panel :title="__('hr.edit', ['name' => $employee->displayName()])">
    <a href="{{ route('panel.employees.show', $employee) }}" class="btn-link !px-0">← {{ $employee->displayName() }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('hr.edit', ['name' => $employee->displayName()]) }}</h1>
    <form method="POST" action="{{ route('panel.employees.update', $employee) }}" enctype="multipart/form-data" class="max-w-4xl" novalidate>
        @csrf
        @method('PUT')
        @include('hr::employees._form')
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.employees.show', $employee) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
