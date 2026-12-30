{{-- M84.02 What is not done yet, for the mechanic (/panel/garage_work): his own first, late ones on top. No price, no name or mobile of the customer. Needs $mine, $others, $lines and $hands (by id), $more. Added by hand (batch 47). --}}
@php use App\Support\Display; $parts = $mine->isEmpty() ? ['all' => $others] : ['mine' => $mine, 'others' => $others]; @endphp
<x-layouts.panel :title="__('garage_jobs.work.title')">
    @include('garage_jobs::partials.nav', ['at' => 'work'])
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('garage_jobs.work.title') }}</h1>
    @if (\App\Modules\GarageMechanics\Support\Mechanics::ofUser(\App\Support\Access\CurrentBusiness::get(), (string) auth()->id()))<p class="mb-3"><a href="{{ route('panel.garage_mine.index') }}" class="btn-secondary">{{ __('garage_commission.mine.title') }}</a></p>@endif
    @if ($mine->isEmpty() && $others->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('garage_jobs.work.none') }}</p>@endif
    <div class="max-w-3xl space-y-5">
        @foreach ($parts as $key => $list) @continue($list->isEmpty())
            <section aria-labelledby="p_{{ $key }}"><h2 id="p_{{ $key }}" class="mb-2 font-semibold">{{ __('garage_jobs.work.'.$key) }} ({{ Display::number($list->count()) }})</h2>
                <ul class="space-y-3">@foreach ($list as $job)<li class="card !p-4">
                    <div class="flex items-start justify-between gap-3"><a href="{{ route('panel.garage_work.show', $job) }}" class="text-lg font-semibold underline decoration-gray-300">{{ $job->number() }} · {{ $job->vehicle?->label() }}</a>@include('garage_jobs::partials.state')</div>
                    <p class="text-sm text-gray-600">{{ $job->vehicle?->about() }}@if ($job->promised_on) · <span @class(['font-medium text-rose-700' => $job->isLate()])>{{ __('garage_jobs.promised', ['day' => Display::date($job->promised_on)]) }}</span>@endif</p>
                    @if ($job->problems->isNotEmpty())<p class="mt-1">{{ $job->problems->where('state', 'open')->pluck('words')->implode(', ') }}</p>@endif
                    @if ($job->wait_words)<p class="text-sm text-amber-900">{{ __('garage_jobs.show.waits_for', ['words' => $job->wait_words]) }}</p>@endif
                    @include('garage_jobs::partials.work_lines', ['lines' => $lines[(string) $job->getKey()]->reject(fn ($l) => $l->isDone())])
                    <p class="mt-2"><a href="{{ route('panel.garage_work.show', $job) }}" class="btn-secondary">{{ __('garage_jobs.work.open') }}</a></p></li>@endforeach</ul></section>
        @endforeach
        @if ($more > 0)<p class="help">{{ __('garage_jobs.work.more', ['n' => Display::number($more)]) }}</p>@endif
    </div>
</x-layouts.panel>
