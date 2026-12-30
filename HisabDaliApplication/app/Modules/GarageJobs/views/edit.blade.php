{{-- M84.02 The facts of a card changed: meter, what was left inside, marks, day, note. Needs $job, $last. Added by hand (batch 47). --}}
<x-layouts.panel :title="__('garage_jobs.edit.title', ['n' => $job->number()])">
    <a href="{{ route('panel.garage_jobs.show', $job) }}" class="btn-link !px-0">← {{ __('garage_jobs.one', ['n' => $job->number()]) }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('garage_jobs.edit.title', ['n' => $job->number()]) }} · {{ $job->vehicle?->label() }}</h1>
    <form method="POST" action="{{ route('panel.garage_jobs.update', $job) }}" class="card max-w-3xl" novalidate>@csrf @method('PUT')
        @include('garage_jobs::partials.came')
        <div class="mt-3"><x-form.textarea name="note" :label="__('garage_jobs.fields.note')" :value="$job->note" maxlength="500" rows="2" /></div>
        <button type="submit" class="btn-primary mt-4">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
