{{-- M76.01 When the doctor sits, days off and the rules of the SMS. Needs $several (chambers), $sittings, $changes (day => sittings), $settings, $open (gate), $today. Added by hand (batch 44). --}}
@php use App\Modules\ChamberPlaces\Support\Places; use App\Modules\ChamberSerials\Support\Hours; use App\Modules\ChamberPatients\Support\ChamberSettings; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_hours.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <div class="mb-3 flex max-w-3xl flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><a href="{{ route('panel.chamber_hours.create') }}" class="btn-primary">+ {{ $w('new') }}</a></div>
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @error('from')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    <div class="max-w-3xl space-y-4">
        <section class="card"><h2 class="font-semibold">{{ $w('week') }}</h2>
            @if ($sittings->isEmpty())<p class="text-sm text-gray-600">{{ $w('none') }}</p>
            @else<ul class="mt-1 divide-y divide-gray-100">@foreach ($sittings as $s)@php $a = Hours::more($s); @endphp<li class="py-3"><div class="flex items-start justify-between gap-3"><div>@if ($several)<p class="text-sm font-medium text-emerald-800">{{ Places::name($s->business_id, Hours::place($s)) }}</p>@endif<p class="font-medium">{{ Hours::text($s) }}</p>
                <p class="text-sm text-gray-600">{{ implode(' · ', array_filter([isset($a['max']) ? $w('max_n', ['n' => Display::number($a['max'])]) : $w('no_max'), isset($a['minutes']) ? $w('minutes_n', ['n' => Display::number($a['minutes'])]) : null, $s->starts_on->toDateString() > $today ? $w('from_day', ['day' => Display::date($s->starts_on)]) : null, $s->ends_on ? $w('until_day', ['day' => Display::date($s->ends_on)]) : null])) }}</p></div>
                <a href="{{ route('panel.chamber_hours.edit', $s) }}" class="btn-link shrink-0 !px-0">{{ __('ui.edit') }}</a></div></li>@endforeach</ul>@endif</section>
        <section class="card"><div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">{{ $w('days') }}</h2>@if ($sittings->isNotEmpty())<a href="{{ route('panel.chamber_hours.day') }}" class="btn-secondary">{{ $w('day_off') }}</a>@endif</div>
            @if ($changes === [])<p class="text-sm text-gray-600">{{ $w('no_days') }}</p>
            @else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($changes as $day => $list)@foreach ($list as $x)<li class="flex items-start justify-between gap-3 py-2"><span><span class="font-medium">{{ Hours::dayText((string) $day) }}</span><span class="block text-gray-600">@if ($several){{ Places::name($x->schedule->business_id, $x->place) }} · @endif{{ $x->off ? $w('is_off', ['time' => Hours::clock($x->usual)]) : $w('is_moved', ['time' => Hours::span($x->from, $x->until)]) }}@if ($x->why) · {{ $x->why }}@endif</span></span>
                <form method="POST" action="{{ route('panel.chamber_hours.back', $x->schedule) }}">@csrf<input type="hidden" name="day" value="{{ $day }}"><button type="submit" class="btn-link !px-0">{{ $w('back') }}</button></form></li>@endforeach @endforeach</ul>@endif</section>
        <form method="POST" action="{{ route('panel.chamber_hours.settings') }}" class="card space-y-3" novalidate>@csrf @method('PUT')
            <h2 class="font-semibold">{{ $w('sms.title') }}</h2><p class="text-sm text-gray-600">{{ $w('sms.help') }}</p>
            @unless ($open)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('sms.shut') }}</p>@endunless
            <x-form.text name="sms_name" :label="$w('fields.sms_name')" :value="$settings['sms_name']" :help="$w('help.sms_name')" maxlength="25" />
            @if ($several)<p class="text-sm text-gray-600">{{ $w('sms.places') }} @allowed('health.chamber.place.manage')<a href="{{ route('panel.chamber_places.index') }}" class="underline">{{ __('chamber_places.title') }}</a>@endallowed</p>@endif
            @foreach (['given', 'near', 'before'] as $k)<x-form.checkbox :name="'sms_'.$k" :label="$w('sms.'.$k)" :checked="$settings['sms_'.$k]" :help="$w('sms.'.$k.'_help')" />
                @if ($k === 'near')<div class="max-w-40 pl-6"><x-form.number name="near" :label="$w('fields.near')" :value="$settings['near']" :decimals="0" /></div>@endif @endforeach
            <h2 class="border-t border-gray-100 pt-3 font-semibold">{{ $w('screen') }}</h2>
            <div class="max-w-60"><x-form.number name="screen_seconds" :label="$w('fields.screen_seconds')" :value="$settings['screen_seconds']" :decimals="0" /></div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
        </form>
    </div>
</x-layouts.panel>
