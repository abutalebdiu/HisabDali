{{-- M44.01 One group: seats, prices, the next step, a copy for another day. Needs $group, $count, $standing, $steps, $mayCancel, $warnings, $today, $copyKey. Added by hand (batch 27). --}}
@php
    use App\Support\Display; $package = $group->package; $prices = $group->prices->where('active', true);
    $words = ['active' => $group->state === 'travelling' ? 'back_active' : 'active', 'travelling' => $group->state === 'completed' ? 'back_travelling' : 'travelling'];
    $onward = ['planned' => 'active', 'active' => 'travelling', 'travelling' => 'completed'][$group->state] ?? null;
@endphp
<x-layouts.panel :title="$group->name">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travel_packages.show', $package) }}" class="btn-link !px-0">← {{ $package->name }}</a></p>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $group->name }}</h1><p class="text-gray-700">{{ $group->daysText() }}</p><p class="text-sm text-gray-600">{{ Display::digits($group->number()) }} · {{ $package->kindLabel() }} · {{ $group->stateLabel() }}</p></div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('panel.travel_packages.groups.paper', $group) }}" class="btn-secondary">{{ __('travel_packages.paper.open') }}</a>
            @allowed('service.travel.traveller.view')<a href="{{ route('panel.travel_packages.groups.people', $group) }}" class="btn-secondary">{{ __('travel_packages.list.open') }}</a>@endallowed
            @unless ($group->isOver())@allowed('service.travel.package.manage')<a href="{{ route('panel.travel_packages.groups.edit', $group) }}" class="btn-secondary">{{ __('travel_packages.groups.edit') }}</a>@endallowed @endunless
            @if ($group->takesBookings() && Route::has('panel.travel_bookings.create'))@allowed('service.travel.booking.manage')<a href="{{ route('panel.travel_bookings.create', ['group' => $group->getKey()]) }}" class="btn-primary">+ {{ __('travel_packages.nav.bookings') }}</a>@endallowed @endif
        </div>
    </div>
    @include('travel_packages::partials.warnings')
    <section class="card mb-4">
        <dl class="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            @foreach (['total' => 'seats', 'taken' => 'taken', 'left' => 'left', 'waiting' => 'waiting'] as $word => $key)<div><dt class="text-gray-600">{{ __('travel_packages.seats.'.$word) }}</dt><dd class="text-lg font-semibold">{{ Display::number($count[$key]) }}</dd></div>@endforeach
        </dl>
        @if ($group->state === 'active')<p class="mt-3 text-sm text-gray-700">@if (! $group->takesBookings($today)){{ __('travel_packages.closed_now') }}@elseif ($group->book_until){{ __('travel_packages.paper.book_until', ['date' => Display::date($group->book_until)]) }}@endif</p>@endif
        @if ($group->notes)<p class="mt-3 text-sm text-gray-700">{{ $group->notes }}</p>@endif
        @include('travel_reminders::partials.group')
        @if ($standing > 0 && Route::has('panel.travel_bookings.index'))@allowed('service.travel.booking.view')<p class="mt-3 text-sm"><a href="{{ route('panel.travel_bookings.index', ['group' => $group->getKey()]) }}" class="underline">{{ __('travel_packages.nav.bookings') }} ({{ Display::number($standing) }})</a></p>@endallowed @endif
    </section>
    @allowed('service.travel.cost.view')@include('travel_costs::partials.group', ['group' => $group])@endallowed
    <section class="card mb-4"><h2 class="font-semibold">{{ __('travel_packages.prices_title') }}</h2>
        @if ($prices->isEmpty())<p class="mt-1 text-sm text-amber-800">{{ __('travel_packages.no_prices') }}</p>
        @else<ul class="divide-y divide-gray-100">@foreach ($prices as $price)<li class="flex justify-between gap-3 py-2"><span>{{ $price->label() }}</span><span class="font-semibold tabular-nums">{{ $price->priceText() }}</span></li>@endforeach</ul>@endif
    </section>
    @allowed('service.travel.package.manage')
        <section class="card mb-4"><h2 class="font-semibold">{{ __('travel_packages.move.title') }}: {{ $group->stateLabel() }}</h2>
            @if (in_array('travelling', $steps, true) && $group->state === 'active')<p class="help">{{ __('travel_packages.move.travelling_help') }}</p>@endif
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($steps as $to)<form method="POST" action="{{ route('panel.travel_packages.groups.move', $group) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $to === $onward ? 'btn-primary' : 'btn-secondary' }}">{{ __('travel_packages.move.'.($words[$to] ?? $to)) }}</button></form>@endforeach
            </div>
            @if ($mayCancel)
                <details class="mt-4" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer text-sm text-red-700">{{ __('travel_packages.move.cancelled') }}</summary>
                    <p class="help">{{ __('travel_packages.move.cancel_help') }}</p>
                    @allowed('service.travel.cost.manage')<p class="mt-2"><a href="{{ route('panel.travel_costs.cancel', $group) }}" class="btn-secondary">{{ __('travel_packages.cancel_steps') }}</a></p><p class="help">{{ __('travel_packages.cancel_steps_help') }}</p>@endallowed
                    <form method="POST" action="{{ route('panel.travel_packages.groups.move', $group) }}" class="mt-2 max-w-md space-y-3">@csrf<input type="hidden" name="to" value="cancelled"><x-form.text name="reason" :label="__('travel_packages.move.reason')" maxlength="250" required /><button type="submit" class="btn-danger">{{ __('travel_packages.move.cancelled') }}</button></form>
                </details>
            @endif
        </section>
        @if ($package->active)
            <details class="card" @if ($errors->hasAny(['copy_day', 'copy_name'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('travel_packages.copy.title') }}</summary><p class="help">{{ __('travel_packages.copy.help') }}</p>
                <form method="POST" action="{{ route('panel.travel_packages.groups.copy', $group) }}" class="mt-3 grid max-w-xl gap-3 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $copyKey }}">
                    <x-form.date name="copy_day" :label="__('travel_packages.copy.day')" required /><x-form.text name="copy_name" :label="__('travel_packages.group_fields.name')" :value="$group->name" maxlength="120" required />
                    <div class="sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('travel_packages.copy.save') }}</button></div></form>
            </details>
        @endif
    @endallowed
</x-layouts.panel>
