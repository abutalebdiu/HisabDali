{{-- M45.03 Work given to a gang for a fixed price. Needs $projects, $project, $leaders, $leader, $today, $formKey. Added by hand (batch 28). --}}
<x-layouts.panel :title="__('con_labour.buttons.job')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.jobs') }}" class="btn-link !px-0">← {{ __('con_labour.jobs.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_labour.buttons.job') }}</h1>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    @if ($projects === [])<p class="card text-sm">{{ __('con_labour.no_site') }}</p>
    @elseif ($leaders === [])<p class="card text-sm">{{ __('con_labour.no_workers') }} <a href="{{ route('panel.con_labour.workers') }}#add" class="btn-link">{{ __('con_labour.nav.workers') }}</a></p>
    @else
    <form method="POST" action="{{ route('panel.con_labour.job.store') }}" class="card max-w-3xl space-y-3" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <x-form.select name="project_id" :label="__('con_labour.fields.project_id')" :options="$projects" :value="$project" required />
        <x-form.select name="party_id" :label="__('con_labour.fields.leader')" :options="$leaders" :value="$leader" required />
        <x-form.text name="what" :label="__('con_labour.fields.what')" maxlength="120" :help="__('con_labour.jobs.what_hint')" required />
        <p class="text-sm text-gray-600">{{ __('con_labour.jobs.price_help') }}</p>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
            <x-form.number name="quantity" :label="__('con_labour.fields.quantity')" />
            <x-form.text name="unit" :label="__('con_labour.fields.unit')" maxlength="30" :help="__('con_labour.jobs.units_hint')" />
            <x-form.number name="rate" :label="__('con_labour.fields.job_rate')" />
            <x-form.number name="total" :label="__('con_labour.fields.total')" />
            <x-form.date name="day" :label="__('con_labour.fields.day')" :value="$today" required />
        </div>
        <x-form.text name="note" :label="__('con_labour.fields.note')" maxlength="250" />
        <button type="submit" class="btn-primary">{{ __('con_labour.buttons.job_save') }}</button>
    </form>
    @endif
</x-layouts.panel>
