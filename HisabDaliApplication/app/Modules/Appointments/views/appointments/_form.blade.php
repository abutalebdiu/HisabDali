{{--
    M42.02 A booking in two parts that work without javascript: what, with
    whom and which day (asks for the free times), then the time and the
    customer. Needs $action, $method, $look (address of this page), $visit
    (null for a new one), $planned, and what AppointmentController::form
    gives; $party, $time, $weeks for a new one. Added by hand (batch 26).
--}}
@php
    use App\Modules\Appointments\Support\VisitWords; use App\Support\Display;
    $was = $visit !== null && $day === $visit->dayText() ? VisitWords::clock($visit->starts_at) : null;
    $chosen = (string) old('time', $time ?? $was);
    $clocks = collect($times ?? [])->map(fn (int $t) => VisitWords::clock($t));
    // The time it has now stays a choice.
    $was !== null && $clocks = $clocks->push($was)->unique()->sort()->values();
    $parts = $clocks->groupBy(fn (string $c) => $c < '12:00' ? 'morning' : ($c < '17:00' ? 'noon' : 'evening'));
    $typed = old('other_time') ?: ($chosen !== '' && ! $clocks->contains($chosen) ? $chosen : null);
    $hold = is_array(old('lines')) ? \App\Modules\Appointments\Requests\VisitRequest::picked(old('lines')) : $lines;
@endphp
@if ($planned)
    <form method="GET" action="{{ $look }}" class="card mb-4">
        <h2 class="font-semibold">{{ __('appointments.form.what') }}</h2>
        @include('appointments::partials.lines')
        <div class="mt-3 flex flex-wrap items-end gap-3">
            <div><label for="look_day" class="label">{{ __('appointments.fields.day') }}</label><input type="date" id="look_day" name="day" value="{{ $day }}" min="{{ $today }}" max="{{ max($last, $day) }}" class="input !w-auto">@error('day')<p class="error">{{ $message }}</p>@enderror</div>
            @if ($party ?? null)<input type="hidden" name="party" value="{{ $party->getKey() }}">@endif
            <button type="submit" class="{{ $times === null ? 'btn-primary' : 'btn-secondary' }}">{{ __('appointments.form.look') }}</button>
        </div>
        <p class="help">{{ $times === null ? __('appointments.form.pick_first') : __('appointments.form.look_again') }}@if ($minutes > 0) · {{ __('appointments.minutes_all', ['time' => \App\Modules\SalonServices\Models\SalonService::minutesShow($minutes)]) }}@endif</p>
    </form>
@endif
@if (! $planned || $times !== null || $errors->any())
    <form method="POST" action="{{ $action }}" class="space-y-4" novalidate>
        @csrf @if ($method === 'PUT') @method('PUT') @endif
        @if ($planned)
            @foreach ($hold as $i => $line)<input type="hidden" name="lines[{{ $i }}][service_id]" value="{{ $line['service_id'] }}"><input type="hidden" name="lines[{{ $i }}][staff_id]" value="{{ $line['staff_id'] }}">@endforeach
            <input type="hidden" name="day" value="{{ $day }}">
            <section class="card" aria-labelledby="when">
                <h2 id="when" class="font-semibold">{{ __('appointments.form.free', ['day' => VisitWords::day($day)]) }}</h2>
                @if ($clocks->isEmpty())<p class="mt-1 text-sm text-gray-700">{{ __('appointments.form.'.($works ? 'none_free' : 'not_open')) }}</p>@endif
                @foreach ($parts as $part => $of)
                    <fieldset class="mt-2"><legend class="text-sm text-gray-600">{{ __('appointments.form.'.$part) }}</legend>
                        <div class="flex flex-wrap gap-2">@foreach ($of as $clock)<label class="cursor-pointer rounded-lg border border-gray-300 px-3 py-2 text-sm has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="time" value="{{ $clock }}" class="mr-1" @checked($typed === null && $chosen === $clock)>{{ Display::digits($clock) }}</label>@endforeach</div>
                    </fieldset>
                @endforeach
                @error('time')<p class="error">{{ $message }}</p>@enderror
                <details class="mt-3" @if ($typed !== null || $clocks->isEmpty() || $errors->has('time')) open @endif><summary class="btn-link cursor-pointer !px-0">{{ __('appointments.form.other_time') }}</summary>
                    <div class="flex flex-wrap items-start gap-4"><div class="max-w-40"><x-form.text name="other_time" :label="__('appointments.fields.other_time')" :value="$typed" :help="__('appointments.form.other_time_help')" inputmode="numeric" maxlength="5" autocomplete="off" /></div><x-form.checkbox name="outside" :label="__('appointments.fields.outside')" :checked="(bool) $visit?->outside" /></div>
                </details>
            </section>
        @else
            <section class="card"><h2 class="font-semibold">{{ __('appointments.form.what') }}</h2>@include('appointments::partials.lines')</section>
        @endif
        <section class="card" aria-labelledby="who">
            <h2 id="who" class="mb-2 font-semibold">{{ __('appointments.form.who') }}</h2>
            @if ($party ?? null)
                <p>{{ __('appointments.form.customer', ['name' => $party->name]) }} <a href="{{ route('panel.appointments.create', ['day' => $day, 'lines' => $hold]) }}" class="btn-link">{{ __('appointments.form.other_customer') }}</a></p><input type="hidden" name="party_id" value="{{ $party->getKey() }}">
            @elseif ($visit !== null && $visit->party_id !== null && ! $planned)
                <p>{{ $visit->name() }}</p>
            @else
                <div class="grid gap-3 sm:grid-cols-2">
                    @if ($planned)<x-form.mobile name="mobile" :label="__('appointments.fields.mobile')" :value="$visit?->party?->mobile ?? $visit?->mobile" :help="__('appointments.form.mobile_help')" required />@endif
                    <x-form.text name="name" :label="__('appointments.fields.name')" :value="$visit?->customer_name" maxlength="100" />
                </div>
                @if ($errors->has('same_person') || old('same_person'))<x-form.checkbox name="same_person" :label="__('appointments.fields.same_person')" />@endif
            @endif
            @error('party_id')<p class="error">{{ $message }}</p>@enderror
            <div class="mt-3"><x-form.text name="note" :label="__('appointments.fields.note')" :value="$visit?->note" maxlength="250" /></div>
        </section>
        @if ($visit === null)
            <details class="card" @if (old('weeks', $weeks ?? null)) open @endif><summary class="cursor-pointer font-semibold">{{ __('appointments.form.repeat') }}</summary>
                <p class="mt-1 text-sm text-gray-600">{{ __('appointments.form.repeat_help') }}</p>
                <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.number name="weeks" :label="__('appointments.fields.weeks')" :value="$weeks ?? null" :decimals="0" /><x-form.number name="times" :label="__('appointments.fields.times')" :value="($weeks ?? null) ? 2 : null" :decimals="0" /></div>
            </details>
            <input type="hidden" name="key" value="{{ (string) Str::uuid() }}">
        @endif
        @error('visit')<p class="error">{{ $message }}</p>@enderror @error('key')<p class="error">{{ $message }}</p>@enderror
        <button type="submit" class="btn-primary">{{ __('appointments.form.'.($visit === null ? 'save' : 'change')) }}</button>
    </form>
@endif
