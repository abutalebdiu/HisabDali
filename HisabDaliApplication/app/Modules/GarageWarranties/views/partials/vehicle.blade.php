{{-- M84.05 What still runs for a vehicle: on its page, on the form of a new job card and on a job card. Needs $vehicle; $km (the meter now) and $but (id of the job the page is about) optional. Shows nothing when nothing runs. No sum and no name of a customer. Added by hand (batch 47). --}}
@php $running = \App\Modules\GarageWarranties\Support\Cover::running($vehicle, null, $km ?? null, $but ?? null); @endphp
@if ($running->isNotEmpty())
    <section class="card mt-4 border-emerald-200 bg-emerald-50 text-sm">
        <h2 class="font-semibold text-emerald-900">{{ __('garage_warranties.running.title') }}</h2>
        <ul class="mt-1 space-y-1">
            @foreach ($running as $warranty)<li><span class="font-medium">{{ $warranty->workText() }}</span>: {{ $warranty->untilText() }} · {{ $warranty->coversText() }}@if ($warranty->words) · {{ $warranty->words }}@endif <span class="text-gray-600">({{ __('garage_warranties.job', ['n' => $warranty->job->number()]) }})</span></li>@endforeach
        </ul>
        <p class="mt-1 text-gray-700">{{ __('garage_warranties.running.note') }}</p>
    </section>
@endif
