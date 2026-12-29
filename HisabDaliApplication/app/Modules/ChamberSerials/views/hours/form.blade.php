{{-- M76.01 A sitting of every week: new, or another one from a day on. Needs $sitting (or null), $places (to choose from), $place, $first (day proposed). Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\Hours; use App\Modules\Operations\Support\ScheduleRules; $w = fn (string $k, array $v = []) => __('chamber_hours.'.$k, $v); $a = $sitting ? Hours::more($sitting) : []; $title = $w($sitting ? 'change' : 'new'); $days = []; foreach (ScheduleRules::WEEKDAYS as $d) { $days[$d] = $w('weekdays.'.$d); } @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ route('panel.chamber_hours.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($sitting)<p class="mb-3 text-gray-600">@if ($place){{ $place->name }} · @endif{{ Hours::text($sitting) }}</p>@endif
    <form method="POST" action="{{ $sitting ? route('panel.chamber_hours.update', $sitting) : route('panel.chamber_hours.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf @if ($sitting)@method('PUT')@endif
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if ($places !== [])<x-form.select name="place" :label="__('chamber_places.which')" :options="$places" :value="(string) $place?->getKey()" required />@endif
        <x-form.checkboxes name="weekdays" :label="$w('fields.weekdays')" :options="$days" :value="$sitting ? Hours::weekdays($sitting) : []" required />
        <div class="grid grid-cols-2 gap-4"><x-form.text type="time" name="from" :label="$w('fields.from')" :value="$a['from'] ?? null" class="!py-3 text-lg" required /><x-form.text type="time" name="until" :label="$w('fields.until')" :value="$a['until'] ?? null" class="!py-3 text-lg" required /></div>
        <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="max" :label="$w('fields.max')" :value="$a['max'] ?? null" :decimals="0" :help="$w('help.max')" /><x-form.number name="minutes" :label="$w('fields.minutes')" :value="$a['minutes'] ?? null" :decimals="0" :help="$w('help.minutes')" /></div>
        <div class="grid gap-4 sm:grid-cols-2"><x-form.date name="starts_on" :label="$w('fields.starts_on')" :value="$first" :help="$sitting ? $w('help.change') : null" required /><x-form.date name="ends_on" :label="$w('fields.ends_on')" :value="$sitting?->ends_on?->format('Y-m-d')" :help="$w('help.ends_on')" /></div>
        @if (old('last') === null)@include('chamber_serials::partials.sure')@endif
        <div class="flex gap-2"><button type="submit" class="btn-primary !py-3">{{ __('ui.save') }}</button><a href="{{ route('panel.chamber_hours.index') }}" class="btn-secondary !py-3">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($sitting)<details class="card mt-4 max-w-2xl" @if (old('last') !== null || $errors->has('last')) open @endif><summary class="cursor-pointer text-red-700">{{ $w('stop') }}</summary>
        <form method="POST" action="{{ route('panel.chamber_hours.stop', $sitting) }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf<x-form.date name="last" :label="$w('fields.last')" :value="$first" :help="$w('help.last')" required />@if (old('last') !== null)@include('chamber_serials::partials.sure')@endif<button type="submit" class="btn-secondary">{{ $w('stop') }}</button></form></details>@endif
</x-layouts.panel>
