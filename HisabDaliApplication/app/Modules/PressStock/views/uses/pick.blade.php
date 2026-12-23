{{-- M46.04 First: which job was it for? Needs $jobs. Added by hand (batch 29). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('press_stock.use_button')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.press_stock.index') }}" class="btn-link !px-0">← {{ __('press_stock.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('press_stock.pick.title') }}</h1>
    @if ($jobs->isEmpty())<p class="card max-w-xl text-gray-600">{{ __('press_stock.pick.none') }}</p>
    @else
        <form method="GET" action="{{ route('panel.press_stock.uses.create') }}" class="max-w-xl"><ul class="card divide-y divide-gray-100 !p-0">
            @foreach ($jobs as $job)<li><button type="submit" name="job" value="{{ $job->getKey() }}" class="flex w-full items-start justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50"><span class="min-w-0"><span class="block break-words font-medium">{{ $job->name }}</span><span class="block text-xs text-gray-600">{{ $job->number() }} · {{ $job->customer_name }} · {{ Display::quantity($job->quantity) }}</span></span><span class="shrink-0 text-sm text-gray-600">{{ $job->stateLabel() }}</span></button></li>@endforeach
        </ul></form>
    @endif
</x-layouts.panel>
