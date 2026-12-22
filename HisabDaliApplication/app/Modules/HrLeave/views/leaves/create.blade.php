{{-- M79.03 The office writes leave for an employee (/panel/hr_leave/create). Needs $kinds, $employees, $chosen, $day. Added by hand (batch 19). --}}
<x-layouts.panel :title="__('hr_leave.new')">
    <a href="{{ route('panel.hr_leave.index') }}" class="btn-link !px-0">← {{ __('hr_leave.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('hr_leave.new') }}</h1>
    @if ($kinds->isEmpty())<p class="card mb-3 max-w-3xl text-sm text-gray-700">{{ __('hr_leave.balance.no_kind') }}</p>@endif
    @error('leave')<p class="card error mb-3 !mt-0 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('panel.hr_leave.store') }}" enctype="multipart/form-data" class="card max-w-3xl" novalidate>
        @csrf
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="employee_id" :label="__('hr_leave.fields.employee_id')" :options="$employees" :value="$chosen" required />
            @include('hr_leave::partials.form')
            <x-form.checkbox name="approve_now" :label="__('hr_leave.fields.approve_now')" :checked="! $errors->any()" :help="__('hr_leave.help.approve_now')" />
            <x-form.checkbox name="paper_seen" :label="__('hr_leave.fields.paper_seen')" />
        </div>
        <button type="submit" class="btn-primary mt-6">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
