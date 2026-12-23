{{-- M79.11 A new paper (/panel/staff_certificates/create, ?employee=, ?kind=). Needs $employee, $employees, $kinds, $kind, $values, $open. Added by hand (batch 26). --}}
<x-layouts.panel :title="__('staff_certificates.new')">
    <a href="{{ route('panel.staff_certificates.index') }}" class="btn-link !px-0">← {{ __('staff_certificates.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $employee ? $employee->displayName().' · '.__('staff_certificates.kinds.'.$kind) : __('staff_certificates.new') }}</h1>
    @if ($employee === null)
        <form method="GET" action="{{ route('panel.staff_certificates.create') }}" class="card max-w-xl space-y-4"><x-form.select name="employee" :label="__('staff_certificates.fields.employee_id')" :options="$employees" required /><button type="submit" class="btn-primary">{{ __('staff_certificates.choose') }}</button></form>
    @else
        @if (count($kinds) > 1)<nav class="mb-4 flex flex-wrap gap-2 text-sm">@foreach ($kinds as $one)<a href="{{ route('panel.staff_certificates.create', ['employee' => $employee->id, 'kind' => $one]) }}" @if ($one === $kind) aria-current="page" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $one === $kind, 'border-gray-200 bg-white text-gray-600' => $one !== $kind])>{{ __('staff_certificates.kinds.'.$one) }}</a>@endforeach</nav>@endif
        @if ($open)@include('staff_leaving::partials.open_dues')@endif
        @foreach (['leaving', 'kind', 'employee_id'] as $field) @error($field)<p class="card error mb-3 !mt-0 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
        <form method="POST" action="{{ route('panel.staff_certificates.store') }}" class="card max-w-3xl" novalidate>@csrf<input type="hidden" name="employee_id" value="{{ $employee->id }}"><input type="hidden" name="kind" value="{{ $kind }}">
            @include('staff_leaving::certificates._form')
            <button type="submit" class="btn-primary mt-6">{{ __('staff_certificates.new') }}</button></form>
    @endif
</x-layouts.panel>
