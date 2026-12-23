{{-- M42.02 One day of the salon (/panel/appointments?day=): who is in the chair, waits, comes, is done. Needs what AppointmentController::index gives. Added by hand (batch 26). --}}
@php
    use App\Modules\Appointments\Support\VisitWords; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $isToday = $day === $today; $at = CarbonImmutable::parse($day);
    $ready = $services->isNotEmpty() && $staff->isNotEmpty();
    $queueErrors = $errors->hasAny(['lines', 'name', 'mobile', 'same_person', 'note', 'key', 'time']) || $errors->get('lines.*') !== [];
@endphp
<x-layouts.panel :title="__('appointments.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('appointments.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('appointments.intro') }}</p></div>
        @if ($may && $ready && $day >= $today)<a href="{{ route('panel.appointments.create', ['day' => $day]) }}" class="btn-primary">+ {{ __('appointments.new') }}</a>@endif
    </div>
    @include('appointments::partials.nav', ['at' => 'day'])
    @error('visit')<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @error('by')<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror

    @unless ($ready)
        <div class="card mb-4 text-gray-700">
            <p>{{ __('appointments.setup.'.($services->isEmpty() ? 'services' : 'staff')) }}</p>
            @if (Access::allows('service.salon.service.manage') && Route::has('panel.salon_services.index'))<p class="mt-2"><a href="{{ $services->isEmpty() || ! Route::has('panel.salon_services.staff.index') ? route('panel.salon_services.index') : route('panel.salon_services.staff.index') }}" class="btn-secondary">{{ __('appointments.setup.go') }}</a></p>@endif
        </div>
    @endunless

    <form method="GET" action="{{ route('panel.appointments.index') }}" class="mb-4 flex flex-wrap items-center gap-2 text-sm">
        <a href="{{ route('panel.appointments.index', ['day' => $at->subDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('appointments.day.before') }}">‹</a>
        <span class="font-medium">{{ VisitWords::day($day) }}</span>
        <a href="{{ route('panel.appointments.index', ['day' => $at->addDay()->toDateString()]) }}" class="btn-secondary" aria-label="{{ __('appointments.day.after') }}">›</a>
        @unless ($isToday)<a href="{{ route('panel.appointments.index') }}" class="btn-secondary">{{ __('appointments.day.today') }}</a>@endunless
        <input type="date" name="day" value="{{ $day }}" class="input !w-auto" aria-label="{{ __('appointments.day.pick') }}"><button type="submit" class="btn-secondary">{{ __('appointments.day.go') }}</button>
    </form>

    @if ($clashes > 0)<p class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">{{ __('appointments.clashes.short', ['count' => Display::number($clashes)]) }} <a href="{{ route('panel.appointments.clashes') }}" class="btn-link">{{ __('appointments.clashes.look') }}</a></p>@endif
    @if ($open === null)<p class="card mb-4 text-sm text-gray-700">{{ __('appointments.day.closed') }}</p>@endif

    @if ($isToday && $may && $ready)
        <details id="walk-in" class="card mb-4" @if ($queueErrors || $groups['waiting']->isEmpty()) open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('appointments.walk_in.title') }}</summary>
            <p class="mt-1 text-sm text-gray-600">{{ __('appointments.walk_in.help') }}</p>
            <form method="POST" action="{{ route('panel.appointments.walk_in') }}" class="mt-2 space-y-3" novalidate>
                @csrf <input type="hidden" name="key" value="{{ (string) Str::uuid() }}">
                @include('appointments::partials.lines', ['lines' => []])
                <details @if ($errors->hasAny(['name', 'mobile', 'same_person', 'note']) || old('name') || old('mobile')) open @endif>
                    <summary class="btn-link cursor-pointer !px-0">{{ __('appointments.walk_in.more') }}</summary>
                    <div class="mt-2 grid gap-3 sm:grid-cols-3">
                        <x-form.text name="name" :label="__('appointments.fields.name')" maxlength="100" />
                        <x-form.mobile name="mobile" :label="__('appointments.fields.mobile')" />
                        <x-form.text name="note" :label="__('appointments.fields.note')" maxlength="250" />
                    </div>
                    @if ($errors->has('same_person') || old('same_person'))<x-form.checkbox name="same_person" :label="__('appointments.fields.same_person')" />@endif
                </details>
                @error('time')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" class="btn-primary">{{ __('appointments.walk_in.button') }}</button>
            </form>
        </details>
    @endif

    @if ($visits->isEmpty())
        <p class="card text-gray-600">{{ __('appointments.day.empty') }}</p>
    @else
        @if ($grid !== null)@include('appointments::partials.grid')@endif
        @foreach (['active', 'waiting', 'planned', 'done', 'off'] as $key)
            @php $list = $groups[$key]; @endphp
            @continue ($list->isEmpty())
            <details class="mb-4" @unless ($key === 'off' || ($key === 'done' && $isToday)) open @endunless>
                <summary class="mb-1 cursor-pointer font-semibold">{{ __('appointments.groups.'.$key) }} ({{ Display::number($list->count()) }})</summary>
                <ul class="card divide-y divide-gray-100 !p-0">@foreach ($list as $visit)@include('appointments::partials.item', ['visit' => $visit, 'turn' => $plan->turns[(string) $visit->getKey()] ?? null])@endforeach</ul>
            </details>
        @endforeach
    @endif

    @if ($unbilled->isNotEmpty())
        <section class="mb-4" aria-labelledby="unbilled">
            <h2 id="unbilled" class="font-semibold">{{ __('appointments.unbilled.title') }} ({{ Display::number($unbilled->count()) }})</h2>
            <p class="mb-1 text-sm text-gray-600">{{ __('appointments.unbilled.help', ['days' => Display::number(VisitWords::limit('unbilled_days'))]) }}</p>
            <ul class="card divide-y divide-gray-100 !p-0">
                @foreach ($unbilled as $visit)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 sm:px-4"><a href="{{ route('panel.appointments.show', $visit) }}" class="min-w-0 hover:underline"><span class="block font-medium">{{ $visit->name() }}</span><span class="block text-sm text-gray-700">{{ Display::date($visit->day) }} · {{ VisitWords::lines($visit) }}</span></a>@include('appointments::partials.steps', ['to' => 'day'])</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.panel>
