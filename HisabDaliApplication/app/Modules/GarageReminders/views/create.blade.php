{{-- M84.05 A next service of a vehicle: first the vehicle, then what for and when. Needs $vehicle (or null), $search, $found, $last, $key. Added by hand (batch 47). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('garage_reminders.new')">
    <a href="{{ route('panel.garage_reminders.index') }}" class="btn-link !px-0 text-sm">← {{ __('garage_reminders.title') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ __('garage_reminders.new') }}</h1>
    @if ($vehicle === null)
        <form method="GET" action="{{ route('panel.garage_reminders.create') }}" class="card max-w-xl" role="search"><label for="q" class="label">{{ __('garage_reminders.pick.title') }}</label><div class="flex gap-2"><input type="search" id="q" name="q" value="{{ $search }}" maxlength="80" class="input" placeholder="{{ __('garage_reminders.pick.search') }}"><button type="submit" class="btn-primary">{{ __('garage_reminders.pick.go') }}</button></div></form>
        @if ($found->isNotEmpty())<ul class="card mt-3 max-w-xl divide-y divide-gray-100 !py-1">@foreach ($found as $one)<li><a href="{{ route('panel.garage_reminders.create', ['vehicle' => $one->getKey()]) }}" class="block py-3"><span class="block font-medium">{{ $one->label() }}</span><span class="block text-sm text-gray-600">{{ $one->about() }} · {{ $one->party?->name }}</span></a></li>@endforeach</ul>
        @elseif ($search !== '')<p class="mt-3 text-sm text-gray-600">{{ __('garage_reminders.pick.none') }}@if (Access::allows('service.garage.vehicle.manage')) <a href="{{ route('panel.garage_vehicles.create') }}" class="underline">{{ __('garage_reminders.pick.add') }}</a>@endif</p>@endif
    @else
        <form method="POST" action="{{ route('panel.garage_reminders.store') }}" class="card max-w-xl space-y-3" novalidate>@csrf<input type="hidden" name="form_key" value="{{ old('form_key', $key) }}"><input type="hidden" name="vehicle_id" value="{{ $vehicle->getKey() }}">
            <p><span class="font-semibold">{{ $vehicle->label() }}</span> <span class="text-sm text-gray-600">{{ $vehicle->party?->name }}</span><span class="block text-sm text-gray-600">{{ $last === null ? __('garage_reminders.hints.no_meter') : __('garage_reminders.last_km', ['km' => Display::quantity($last['km']), 'day' => Display::date(\Carbon\CarbonImmutable::parse($last['day']))]) }}</span></p>
            <x-form.text name="work" :label="__('garage_reminders.fields.work')" required maxlength="120" :placeholder="__('garage_reminders.hints.work')" />
            <p class="help">{{ __('garage_reminders.hints.when') }}</p>
            <div class="grid grid-cols-2 gap-3"><x-form.number name="days" :label="__('garage_reminders.fields.days')" :decimals="0" /><x-form.date name="on" :label="__('garage_reminders.fields.on')" />
                @if ($last !== null)<x-form.number name="km" :label="__('garage_reminders.fields.km')" :decimals="0" />@endif<x-form.number name="at_km" :label="__('garage_reminders.fields.at_km')" :decimals="0" /></div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
