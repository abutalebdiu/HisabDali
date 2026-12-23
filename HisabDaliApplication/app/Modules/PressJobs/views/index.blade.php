{{-- M46.01 The board of a press and the lists of its jobs (/panel/press_jobs?tab=…&q=…&party=…). Needs $board or $jobs, $words, $party, $tab, $tabs, $customers, $any. Added by hand (batch 28). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('press_jobs.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_jobs.title') }}</h1>
        @allowed('service.press.job.create')<a href="{{ route('panel.press_jobs.create') }}" class="btn-primary !py-3 text-base">+ {{ __('press_jobs.new') }}</a>@endallowed
    </div>
    @include('press_rates::partials.nav', ['at' => 'jobs'])
    <form method="GET" action="{{ route('panel.press_jobs.index') }}" class="mb-3 flex max-w-2xl flex-wrap gap-2" role="search">
        <input type="search" name="q" value="{{ $words }}" maxlength="60" class="input sm:!w-72" placeholder="{{ __('press_jobs.search') }}" aria-label="{{ __('press_jobs.search') }}">
        @if ($customers !== [])<select name="party" class="input !w-48" aria-label="{{ __('press_jobs.fields.party_id') }}"><option value="">{{ __('press_jobs.all_customers') }}</option>@foreach ($customers as $id => $name)<option value="{{ $id }}" @selected($party === (string) $id)>{{ $name }}</option>@endforeach</select>@endif
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('press_jobs.title') }}">@foreach ($tabs as $one)<a href="{{ route('panel.press_jobs.index', ['tab' => $one]) }}" @if ($one === $tab) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $one === $tab, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $one !== $tab])>{{ __('press_jobs.tabs.'.$one) }}</a>@endforeach</nav>
    @if (! $any)<p class="card max-w-3xl text-gray-600">{{ __('press_jobs.none_yet') }}</p>
    @elseif ($board !== null)
        @foreach ($board as $part => $rows)
            @if ($rows->isNotEmpty())<section class="mb-5 max-w-3xl" aria-labelledby="part-{{ $part }}"><h2 id="part-{{ $part }}" @class(['mb-2 font-semibold', 'text-red-700' => $part === 'late'])>{{ __('press_jobs.board.'.$part) }} ({{ Display::number($rows->count()) }})</h2><ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $job)@include('press_jobs::partials.row')@endforeach</ul></section>@endif
        @endforeach
        @if (collect($board)->every->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('press_jobs.board_empty') }}</p>@endif
    @elseif ($jobs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('press_jobs.none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($jobs as $job)@include('press_jobs::partials.row')@endforeach</ul><div class="mt-4">{{ $jobs->links() }}</div>@endif
</x-layouts.panel>
