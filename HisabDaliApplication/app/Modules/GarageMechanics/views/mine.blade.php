{{-- M84.04 A mechanic's own work and commission (/panel/garage_mine?month=): nobody else's name or sum. Needs $me, $month and what MechanicMonth::of gives. Added by hand (batch 47). --}}
<x-layouts.panel :title="__('garage_commission.mine.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('garage_commission.mine.title') }}</h1>
    @if ($me === null)<p class="card mt-3 max-w-3xl text-gray-600">{{ __('garage_commission.mine.nobody') }}</p>
    @else
        <p class="mb-3 text-sm text-gray-600">{{ $me->name }} · {{ __('garage_commission.mine.intro') }}</p>
        @if (\Illuminate\Support\Facades\Route::has('panel.garage_work.index') && \App\Support\Access\Access::allows('service.garage.work.record'))<p class="mb-3"><a href="{{ route('panel.garage_work.index') }}" class="btn-primary">{{ __('garage_commission.mine.work') }}</a></p>@endif
        <div class="max-w-3xl">@include('vehicle_costs::partials.month', ['go' => fn (string $m) => route('panel.garage_mine.index', ['month' => $m])])</div>
        @include('garage_mechanics::partials.month_sums')
        @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('garage_commission.none_month') }}</p>
        @else @include('garage_mechanics::partials.work_rows') @endif
    @endif
</x-layouts.panel>
