{{-- M81.04 When the provider is free (/panel/service_times). Needs $provider (or null), $slots, $next, $off, $booked (by day). Added by hand (batch 22). --}}
@php
    use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceCatalog\Support\Slots; use App\Modules\ServiceProviders\Support\Availability; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable;
    $may = Access::allows('commerce.service.profile.manage');
    $t = fn (string $key, array $v = []) => __('service_providers.times.'.$key, $v);
    $date = fn ($day) => Display::date(CarbonImmutable::parse($day)).' ('.$t('days.'.CarbonImmutable::parse($day)->dayOfWeek).')';
@endphp
<x-layouts.panel :title="$t('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $t('title') }}</h1>
    <p class="mt-1 mb-3 max-w-3xl text-sm text-gray-600">{{ $t('intro') }}</p>
    @include('service_providers::partials.nav', ['at' => 'times'])

    @if ($provider === null)
        @include('service_providers::partials.profile_first')
    @else
        <p class="mb-4 text-sm text-gray-700">{{ $next === null ? $t('next_none', ['days' => Display::number(ServiceSettings::get('days_ahead'))]) : $t('next', ['day' => $date($next['day']), 'slot' => Slots::label($next['slot'])]) }}</p>
        <section class="card mb-4" aria-labelledby="week-title">
            <h2 id="week-title" class="font-semibold">{{ $t('week') }}</h2>
            <form method="POST" action="{{ route('panel.service_times.week') }}" class="mt-3">
                @csrf @method('PUT')
                <fieldset @disabled(! $may)>
                    {{-- Enter in the form saves the ticks, not a quick button. --}}
                    <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ $t('save') }}</button>
                    @if ($may)<div class="mb-4 flex flex-wrap gap-2"><button type="submit" name="quick" value="all" class="btn-secondary">{{ $t('quick_all') }}</button><button type="submit" name="quick" value="none" class="btn-secondary">{{ $t('quick_none') }}</button></div>@endif
                    <div class="divide-y divide-gray-100">
                        @foreach ([6, 0, 1, 2, 3, 4, 5] as $day)
                            <fieldset class="py-3 sm:flex sm:items-center sm:gap-4">
                                <legend class="mb-2 font-medium sm:float-left sm:mb-0 sm:w-32">{{ $t('days.'.$day) }}</legend>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($slots as $slot)
                                        <label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm"><input type="checkbox" name="week[{{ $day }}][]" value="{{ $slot }}" @checked(in_array($slot, (array) ($provider->week[$day] ?? []), true)) class="size-4 rounded border-gray-300 text-emerald-600">{{ Slots::label($slot) }}</label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                    @error('week.*')<p class="error">{{ $message }}</p>@enderror
                    @if ($may)<button type="submit" class="btn-primary mt-3">{{ $t('save') }}</button>@endif
                </fieldset>
            </form>
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <section id="off" class="card" aria-labelledby="off-title">
                <h2 id="off-title" class="font-semibold">{{ $t('off_title') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ $t('off_help') }}</p>
                @if ($off->isEmpty())<p class="mt-3 text-sm text-gray-600">{{ $t('off_none') }}</p>@else
                    <ul class="mt-3 divide-y divide-gray-100">
                        @foreach ($off as $row)
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm">
                                <span class="min-w-0 flex-1"><span class="font-medium">{{ $date($row->day) }}</span> · {{ $row->slots === null ? $t('off_whole') : collect($row->slots)->map(fn ($s) => Slots::label($s))->join(', ') }}@if ($row->note)<span class="block text-gray-500">{{ $row->note }}</span>@endif</span>
                                @if ($may)<form method="POST" action="{{ route('panel.service_times.day_back', $row->id) }}">@csrf @method('DELETE')<button type="submit" class="text-rose-700 hover:underline">{{ $t('off_remove') }}</button></form>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($may)
                    <form method="POST" action="{{ route('panel.service_times.day_off') }}" class="mt-4 space-y-3 border-t border-gray-100 pt-4" novalidate>
                        @csrf
                        <x-form.date name="day" :label="__('service_providers.fields.day')" :min="Availability::firstDay()" required />
                        <div class="flex flex-wrap gap-2">
                            @foreach ($slots as $slot)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm"><input type="checkbox" name="slots[]" value="{{ $slot }}" @checked(in_array($slot, (array) old('slots', []), true)) class="size-4 rounded border-gray-300 text-emerald-600">{{ Slots::label($slot) }}</label>@endforeach
                        </div>
                        <x-form.text name="note" :label="$t('off_note')" maxlength="150" />
                        <button type="submit" class="btn-secondary">{{ $t('off_add') }}</button>
                    </form>
                @endif
            </section>
            <section class="card" aria-labelledby="booked-title">
                <h2 id="booked-title" class="font-semibold">{{ $t('booked_title') }}</h2>
                @if ($booked->isEmpty())<p class="mt-3 text-sm text-gray-600">{{ $t('booked_none') }}</p>@else
                    <ul class="mt-3 divide-y divide-gray-100">
                        @foreach ($booked as $day => $rows)
                            <li class="py-2 text-sm">
                                <p class="font-medium">{{ $date($day) }} · {{ $t('booked_count', ['count' => Display::number($rows->count())]) }}</p>
                                <ul class="mt-1 space-y-0.5 text-gray-600">@foreach ($rows as $row)<li>{{ Slots::label($row->slot) }}: {{ $row->words() }} <span class="font-mono text-xs">{{ $row->number }}</span> ({{ $t($row->state === 'confirmed' ? 'confirmed' : 'waiting') }})</li>@endforeach</ul>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if (Access::allows('commerce.service.booking.view') && Route::has('panel.service_bookings.index'))<a href="{{ route('panel.service_bookings.index') }}" class="mt-3 inline-block text-sm text-emerald-700 hover:underline">{{ $t('booked_link') }}</a>@endif
            </section>
        </div>
    @endif
</x-layouts.panel>
