{{--
    M37.03 One duty (/panel/vehicle_duties/{id}): what it says, substitutes,
    change from a day on, end. Needs $duty, $today, $over, $warnings,
    $vehicles, $drivers, $settings. Added by hand (batch 21).
--}}
@php
    use App\Modules\Vehicles\Support\Vehicles; use App\Support\Display;
    $label = Vehicles::label($duty->vehicle);
    $start = max($today, $duty->from_on->toDateString());
@endphp
<x-layouts.panel :title="$label.' · '.$duty->driver->displayName()">
    <a href="{{ route('panel.vehicle_duties.index') }}" class="btn-link !px-0">← {{ __('vehicle_duties.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $label }}</h1>
    <p class="mb-4 text-sm text-gray-700">@allowed('transport.vehicle.driver.view')<a href="{{ route('panel.drivers.show', $duty->driver) }}" class="btn-link !px-0 font-medium">{{ $duty->driver->displayName() }}</a>@else<span class="font-medium">{{ $duty->driver->displayName() }}</span>@endallowed · @include('drivers::partials.when', ['duty' => $duty])@if ($over) · {{ __('vehicle_duties.past') }}@endif</p>
    @foreach ($warnings as $warning)<p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $warning }}</p>@endforeach
    @if ($duty->is_substitute && $duty->replaces)<p class="mb-3 text-sm"><a href="{{ route('panel.vehicle_duties.show', $duty->replaces) }}" class="btn-link !px-0">{{ __('vehicle_duties.substitute_for', ['name' => $duty->replaces->driver->displayName()]) }}</a></p>@endif
    @if ($duty->note)<p class="mb-3 text-sm text-gray-700">{{ $duty->note }}</p>@endif
    @if ($duty->creator)<p class="mb-3 text-xs text-gray-500">{{ __('vehicle_duties.given_by', ['name' => $duty->creator->name]) }} · {{ Display::date($duty->created_at->timezone('Asia/Dhaka')) }}</p>@endif

    <div class="max-w-3xl space-y-4">
        @unless ($duty->is_substitute)
            <section class="card" aria-labelledby="subs-title">
                <h2 id="subs-title" class="font-semibold">{{ __('vehicle_duties.substitutes') }}</h2>
                @if ($duty->substitutes->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('vehicle_duties.no_substitutes') }}</p>@else @include('drivers::partials.duty_list', ['duties' => $duty->substitutes, 'warnings' => [], 'show' => 'driver'])@endif
                @unless ($over)
                    @allowed('transport.vehicle.duty.manage')
                        <details class="mt-3" @if ($errors->hasAny(['sub_driver_id', 'sub_from_on', 'sub_to_on', 'sub_note', 'sub_asset_id'])) open @endif>
                            <summary class="btn-secondary cursor-pointer">{{ __('vehicle_duties.substitute') }}</summary>
                            <form method="POST" action="{{ route('panel.vehicle_duties.substitute', $duty) }}" class="mt-3 space-y-3" novalidate>
                                @csrf
                                @error('sub_asset_id')<p class="error">{{ $message }}</p>@enderror
                                <x-form.select name="sub_driver_id" :label="__('vehicle_duties.fields.driver_id')" :options="array_diff_key($drivers, [(string) $duty->driver_id => 1])" required />
                                <div class="grid grid-cols-2 gap-3">
                                    <x-form.date name="sub_from_on" :label="__('vehicle_duties.fields.from_on')" :value="$start" required />
                                    <x-form.date name="sub_to_on" :label="__('vehicle_duties.fields.to_on')" :value="$start" required />
                                </div>
                                <x-form.text name="sub_note" :label="__('vehicle_duties.fields.note')" maxlength="200" />
                                <p class="help">{{ __('vehicle_duties.help.substitute') }}</p>
                                <button type="submit" class="btn-primary">{{ __('vehicle_duties.save_substitute') }}</button>
                            </form>
                        </details>
                    @endallowed
                @endunless
            </section>
        @endunless

        @unless ($over)
            @allowed('transport.vehicle.duty.manage')
                @unless ($duty->is_substitute)
                    <details class="card" @if ($errors->hasAny(['asset_id', 'driver_id', 'shift', 'starts_at', 'ends_at', 'weekdays', 'from_on', 'to_on', 'note'])) open @endif>
                        <summary class="cursor-pointer font-semibold">{{ __('vehicle_duties.change') }}</summary>
                        <p class="help mb-3">{{ __('vehicle_duties.help.change') }}@if ($duty->substitutes->isNotEmpty()) {{ __('vehicle_duties.help.change_subs') }}@endif</p>
                        <form method="POST" action="{{ route('panel.vehicle_duties.change', $duty) }}" novalidate>
                            @csrf @method('PUT')
                            @include('drivers::duties._fields', ['from' => $start, 'fromLabel' => __('vehicle_duties.fields.change_from')])
                            <button type="submit" class="btn-primary mt-4">{{ __('vehicle_duties.save_change') }}</button>
                        </form>
                    </details>
                @endunless
                <details class="card" @error('day') open @enderror>
                    <summary class="cursor-pointer font-semibold">{{ $duty->is_substitute ? __('vehicle_duties.remove') : __('vehicle_duties.end') }}</summary>
                    <form method="POST" action="{{ route('panel.vehicle_duties.end', $duty) }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <x-form.date name="day" :label="__('vehicle_duties.fields.day')" :value="$duty->is_substitute ? $duty->from_on->copy()->subDay()->toDateString() : $today" :help="__('vehicle_duties.help.end')" required />
                        <button type="submit" class="btn-secondary">{{ __('vehicle_duties.save_end') }}</button>
                    </form>
                </details>
            @endallowed
        @endunless
    </div>
</x-layouts.panel>
