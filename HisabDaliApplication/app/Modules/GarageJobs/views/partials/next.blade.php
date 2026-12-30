{{-- M84.02 The next step of a job as one big button, "parts needed", one step back. Needs $job, $asks (the customer has to say yes first), $office (true: the page of the office). Added by hand (batch 47). --}}
@php $next = \App\Modules\GarageJobs\Support\Steps::next($job, $asks); @endphp
@if ($next !== null)
    <form method="POST" action="{{ route('panel.garage_work.step', $job) }}">@csrf<input type="hidden" name="step" value="{{ $job->step }}">
        <button type="submit" class="btn-primary w-full !py-3 text-base sm:w-auto">{{ __('garage_jobs.next.'.($job->step === 'waiting_parts' ? 'working_again' : $next)) }}</button>
        @if ($next === 'ready')<p class="help">{{ __('garage_jobs.next.ready_help') }}</p>@endif</form>
@elseif ($job->step === 'waiting_yes')<p class="text-sm text-amber-900">{{ __($office ? 'garage_jobs.next.yes_first' : 'garage_jobs.next.yes_office') }}</p>@endif
@if ($job->step === 'waiting_parts' && $job->wait_words)<p class="mt-2 text-sm text-amber-900">{{ __('garage_jobs.show.waits_for', ['words' => $job->wait_words]) }}</p>@endif
@if ($job->step === 'working')
    <details class="mt-3" @if ($errors->has('wait_words')) open @endif><summary class="cursor-pointer font-medium text-amber-900">{{ __('garage_jobs.next.parts') }}</summary>
        <form method="POST" action="{{ route('panel.garage_work.wait', $job) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.text name="wait_words" :label="__('garage_jobs.fields.wait_words')" maxlength="200" /></div><button type="submit" class="btn-secondary">{{ __('garage_jobs.work.wait_save') }}</button></form></details>
@endif
@if ($job->isOpen() && $job->step !== 'taken')<form method="POST" action="{{ route('panel.garage_work.back', $job) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0">{{ __('garage_jobs.next.back') }}</button></form>@endif
