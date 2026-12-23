{{-- M27.04 Questions to an expert (/panel/farm_cases): what waits for the farmer first. Needs $cases, $closed (reason or null). Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('farm_cases.title')">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('farm_cases.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('farm_cases.intro') }}</p></div>
        @if ($closed === null)@allowed('agri.advice.case.create')<a href="{{ route('panel.farm_cases.create') }}" class="btn-primary">+ {{ __('farm_cases.new') }}</a>@endallowed @endif
    </div>
    @if ($closed !== null)<p class="mb-4 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="status">{{ __('farm_cases.errors.'.$closed) }}</p>@endif
    @if ($cases->isEmpty())
        <p class="card max-w-2xl text-gray-600">{{ __('farm_cases.empty') }}</p>
    @else
        <ul class="max-w-3xl space-y-2">
            @foreach ($cases as $case)
                <li class="card !p-4 text-sm">
                    <div class="flex flex-wrap items-start justify-between gap-2"><a href="{{ route('panel.farm_cases.show', $case) }}" class="text-base font-semibold text-emerald-800 hover:underline">{{ $case->crop?->label() }}@if ($case->operation), {{ $case->operation->title }}@endif</a>@include('farm_cases::partials.state')</div>
                    <p class="text-gray-600"><span class="font-mono text-xs">{{ $case->number }}</span> · {{ Display::date($case->sent_at->copy()->timezone('Asia/Dhaka')) }}</p>
                    @if (in_array($case->state, ['asked_back', 'answered'], true))<p class="mt-1 font-medium">{{ __('farm_cases.your_turn.'.$case->state) }}</p>@endif
                    @if ($case->see_somebody && ! $case->hasEnded())<p class="mt-1 font-medium text-rose-800">{{ __('farm_cases.see_somebody') }}</p>@endif
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $cases->links() }}</div>
    @endif
</x-layouts.panel>
