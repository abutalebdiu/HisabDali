{{-- M76.01 Who comes again and when; who was to come and did not. Needs $place (or null = all), $ahead (day => serials), $missed, $names. Added by hand (batch 44). --}}
@php use App\Modules\ChamberSerials\Support\Hours; use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Display; $w = fn (string $k, array $v = []) => __('chamber_serials.'.$k, $v);
    $line = fn ($s) => implode(' · ', array_filter([$place === null ? $s->placeName() : null, $s->from_time !== '' ? Hours::clock($s->from_time) : null, $s->follows ? $w('after', ['day' => Display::date($s->follows->day)]) : null, $w('states.'.$s->state), $names ? PeopleList::mobile($s->patient?->mobile()) : null])); @endphp
<x-layouts.panel :title="$w('nav.coming')">
    <h1 class="mb-2 text-xl font-semibold sm:text-2xl">{{ $w('nav.coming') }}</h1>
    @include('chamber_serials::partials.nav', ['at' => 'coming'])
    @include('chamber_places::partials.choose', ['all' => true])
    <div class="max-w-3xl space-y-4">
        @forelse ($ahead as $day => $list)<section class="card !p-0"><h2 class="px-4 py-2 font-semibold">{{ Hours::dayText($day) }}</h2><ul class="divide-y divide-gray-100 border-t border-gray-100">@foreach ($list as $s)<li><a href="{{ route('panel.chamber_serials.show', $s) }}" class="block px-4 py-2 hover:bg-gray-50"><span class="font-medium">{{ $s->label() }}@if ($names && $s->patient?->name()) · {{ $s->patient->name() }}@endif</span><span class="block text-sm text-gray-600">{{ $line($s) }}</span></a></li>@endforeach</ul></section>
        @empty<p class="card text-gray-600">{{ $w('none_coming') }}</p>@endforelse
        @if ($missed->isNotEmpty())<section class="card !p-0"><h2 class="px-4 py-2 font-semibold">{{ $w('missed') }}</h2><ul class="divide-y divide-gray-100 border-t border-gray-100">@foreach ($missed as $s)<li><a href="{{ route('panel.chamber_serials.show', $s) }}" class="block px-4 py-2 hover:bg-gray-50"><span class="font-medium">{{ $s->plain() }}@if ($names && $s->patient?->name()) · {{ $s->patient->name() }}@endif</span><span class="block text-sm text-gray-600">{{ $line($s) }}</span></a></li>@endforeach</ul></section>@endif
    </div>
</x-layouts.panel>
