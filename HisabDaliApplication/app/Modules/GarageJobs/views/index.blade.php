{{-- M84.02 Job cards (/panel/garage_jobs?tab=…&step=…&q=…): the board of the office. Needs $jobs, $words, $tab, $tabs, $step, $steps, $late. Added by hand (batch 47). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('garage_jobs.title')">
    @include('garage_jobs::partials.nav', ['at' => 'jobs'])
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('garage_jobs.title') }}</h1>
        @if (Access::allows('service.garage.job.record'))<a href="{{ route('panel.garage_jobs.create') }}" class="btn-primary !py-3 text-base">+ {{ __('garage_jobs.new') }}</a>@endif</div>
    <form method="GET" action="{{ route('panel.garage_jobs.index') }}" class="mb-3 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input" placeholder="{{ __('garage_jobs.search') }}" aria-label="{{ __('garage_jobs.search') }}"><button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @if ($words !== '')<p class="mb-3 text-sm">{{ __('garage_jobs.found', ['q' => $words]) }} · <a href="{{ route('panel.garage_jobs.index') }}" class="btn-link !px-0">{{ __('ui.clear') }}</a></p>
    @else
        <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('garage_jobs.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.garage_jobs.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-lg px-3 py-2', 'bg-gray-800 text-white' => $one === $tab, 'bg-gray-100 text-gray-700' => $one !== $tab])>{{ __('garage_jobs.tabs.'.$one) }}</a>@endforeach</nav>
        @if ($tab === 'open')<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('garage_jobs.tabs.open') }}">@foreach ($steps as $key => $n) @continue($n === 0 && $key !== $step)<a href="{{ route('panel.garage_jobs.index', $key === $step ? [] : ['step' => $key]) }}" @if ($key === $step) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800' => $key === $step, 'border-gray-200 text-gray-700' => $key !== $step])>{{ __('garage_jobs.steps.'.$key) }} <span class="font-semibold">{{ Display::number($n) }}</span></a>@endforeach</nav>@endif
    @endif
    @if ($late > 0 && $words === '')<p class="mb-3 max-w-3xl rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-800">{{ __('garage_jobs.late_link', ['n' => Display::number($late)]) }}</p>@endif
    @if ($jobs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('garage_jobs.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($jobs as $job)
            <li><a href="{{ route('panel.garage_jobs.show', $job) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                <span class="min-w-0"><span class="block font-medium">{{ $job->number() }} · {{ $job->vehicle?->label() }}</span><span class="block text-sm text-gray-600">{{ $job->name() }} · {{ $job->vehicle?->about() }}</span>
                    @if ($job->problems->isNotEmpty())<span class="block truncate text-sm text-gray-600">{{ $job->problems->pluck('words')->implode(', ') }}</span>@endif
                    @if ($job->isOpen())<span @class(['block text-sm', 'font-medium text-rose-700' => $job->isLate(), 'text-gray-600' => ! $job->isLate()])>{{ $job->promised_on ? __('garage_jobs.promised', ['day' => Display::date($job->promised_on)]) : __('garage_jobs.no_promise') }}@if ($job->isLate()) · {{ __('garage_jobs.late') }}@endif</span>@endif</span>
                <span class="shrink-0 text-right text-sm">@include('garage_jobs::partials.state')<span class="mt-1 block text-gray-600">{{ $job->isOpen() ? __('garage_jobs.days', ['n' => Display::number($job->days())]) : Display::date($job->delivered_on ?? $job->cancelled_at) }}</span></span></a></li>
        @endforeach</ul>
        <div class="mt-4 max-w-3xl">{{ $jobs->links() }}</div>
    @endif
</x-layouts.panel>
