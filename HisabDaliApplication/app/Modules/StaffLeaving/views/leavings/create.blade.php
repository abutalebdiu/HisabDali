{{-- M79.11 A new settlement (/panel/staff_leaving/create, ?employee=). Needs $employee, $employees, $today, $key. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('staff_leaving.new')">
    <a href="{{ route('panel.staff_leaving.index') }}" class="btn-link !px-0">← {{ __('staff_leaving.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $employee ? $employee->displayName().' · '.__('staff_leaving.new') : __('staff_leaving.new') }}</h1>
    @if ($employee === null)
        <form method="GET" action="{{ route('panel.staff_leaving.create') }}" class="card max-w-xl space-y-4"><x-form.select name="employee" :label="__('staff_leaving.fields.employee_id')" :options="$employees" required /><button type="submit" class="btn-primary">{{ __('staff_leaving.new') }}</button></form>
    @else
        @foreach (['leaving', 'employee_id', 'key'] as $field) @error($field)<p class="card error mb-3 !mt-0 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
        <form method="POST" action="{{ route('panel.staff_leaving.store') }}" class="card max-w-3xl" novalidate>
            @csrf<input type="hidden" name="key" value="{{ old('key', $key) }}"><input type="hidden" name="employee_id" value="{{ $employee->id }}">
            <div class="grid gap-4 sm:grid-cols-2">@include('staff_leaving::partials.fields', ['values' => ['last_day' => $today], 'new' => true])</div>
            <button type="submit" class="btn-primary mt-6">{{ __('staff_leaving.make') }}</button>
        </form>
    @endif
</x-layouts.panel>
