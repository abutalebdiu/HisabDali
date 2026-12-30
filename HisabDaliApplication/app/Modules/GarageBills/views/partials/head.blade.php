{{-- M84.03 Which card and vehicle this is about. Needs $job with vehicle and party. Added by hand (batch 47). --}}
<p class="mb-1 text-sm"><a href="{{ route('panel.garage_jobs.show', $job) }}" class="btn-link !px-0">← {{ __('garage_bills.show.job') }} {{ $job->number() }}</a></p>
<h1 class="text-xl font-semibold sm:text-2xl">{{ $heading }}</h1>
<p class="mb-3 text-gray-700">{{ $job->vehicle?->label() }} · {{ $job->vehicle?->about() }} · {{ $job->name() }}</p>
