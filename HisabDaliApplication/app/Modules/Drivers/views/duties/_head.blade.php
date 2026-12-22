{{-- M37.03 Title, new button and the two ways to look. Needs $view: week or list. Added by hand (batch 21). --}}
<div class="mb-3 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('vehicle_duties.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('vehicle_duties.intro') }}</p></div>
    @allowed('transport.vehicle.duty.manage')<a href="{{ route('panel.vehicle_duties.create') }}" class="btn-primary">+ {{ __('vehicle_duties.new') }}</a>@endallowed
</div>
@include('vehicles::partials.nav', ['at' => 'duties'])
<div class="mb-4 flex gap-2 text-sm">
    @foreach (['week' => 'panel.vehicle_duties.index', 'list' => 'panel.vehicle_duties.list'] as $key => $route)
        <a href="{{ route($route) }}" @if ($view === $key) aria-current="true" @endif @class(['rounded-lg px-3 py-1.5', 'bg-emerald-600 text-white' => $view === $key, 'border border-gray-200 bg-white text-gray-700' => $view !== $key])>{{ __('vehicle_duties.'.$key) }}</a>
    @endforeach
</div>
