{{-- M46.04 What was used, the latest first (/panel/press_stock/uses?job=…). Needs $uses, $job, $sees. Added by hand (batch 29). --}}
<x-layouts.panel :title="__('press_stock.nav.uses')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $job ? __('press_stock.uses.of_job', ['job' => $job->number()]) : __('press_stock.nav.uses') }}</h1>
        @allowed('service.press.stock.record')<a href="{{ route('panel.press_stock.uses.create', array_filter(['job' => $job?->getKey()])) }}" class="btn-primary !py-3 text-base">{{ __('press_stock.use_button') }}</a>@endallowed
    </div>
    @include('press_stock::partials.nav', ['at' => 'uses'])
    @if ($uses->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('press_stock.uses.none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($uses as $use)@include('press_stock::partials.use_row', ['with_job' => true])@endforeach</ul><div class="mt-4">{{ $uses->links() }}</div>@endif
</x-layouts.panel>
