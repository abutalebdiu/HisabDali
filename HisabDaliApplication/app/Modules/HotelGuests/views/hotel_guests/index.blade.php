{{-- M69.03 Who was here on some days (/panel/hotel_guests), also for an inspection. Needs what HotelGuestController::index gives. Started by hisab:crud hotel_guests, then by hand (batch 41). --}}
@php
    use App\Modules\HotelGuests\Support\GuestList; use App\Modules\HotelGuests\Support\Guests; use App\Support\Access\Access; use App\Support\Display;
    $w = fn (string $k, array $v = []) => __('hotel_guests.'.$k, $v); $f = fn (string $k) => __('hotel_guests.fields.'.$k); $n = $rows->total(); $stays = Access::allows('service.hotel.booking.view');
@endphp
<x-layouts.panel :title="$w('title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.hotel_desk.index') }}" class="btn-link !px-0">← {{ __('hotel_desk.title') }}</a></p>
    @php ob_start(); @endphp
        @if ($mayNumbers)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="numbers" value="1" @checked($numbers) class="h-5 w-5 rounded border-gray-300"> {{ $w('list.numbers') }}</label>@endif
    @php $boxes = trim((string) ob_get_clean()); @endphp
    @include('reports::partials.frame', ['filters' => $boxes === '' ? null : $boxes, 'keep' => []])
    <p class="mb-2 max-w-3xl text-sm text-gray-600">{{ $w('list.private') }} {{ $w('rule_police') }}@if ($numbers) {{ $w('list.numbers_help') }}@endif</p>
    @if ($long)<p class="card max-w-3xl">{{ $w('list.too_long', ['n' => Display::number($long)]) }}</p>
    @else
        <div class="mb-3 flex flex-wrap items-end gap-2">
            <form method="POST" action="{{ route('panel.hotel_guests.index', $period->query()) }}" class="flex flex-1 gap-2" role="search" autocomplete="off">@csrf<input type="search" name="q" value="{{ $words }}" maxlength="60" class="input min-w-0 max-w-sm" placeholder="{{ $w('list.search') }}" aria-label="{{ $w('list.search') }}"><button type="submit" class="btn-secondary shrink-0">{{ __('ui.search') }}</button></form>
            @if ($words === '' && $n > 0)<a href="{{ route('panel.hotel_guests.index', $period->query() + ['export' => 'print'] + ($numbers ? ['numbers' => 1] : [])) }}" class="btn-secondary" target="_blank" rel="noopener">{{ $w('list.print') }}</a>@endif
        </div>
        <p class="mb-2 text-sm text-gray-700">@if ($words !== ''){{ $w('list.found', ['words' => $words, 'n' => Display::number($n)]) }} <a href="{{ route('panel.hotel_guests.index', $period->query()) }}" class="btn-link !px-0">{{ $w('list.clear') }}</a>@else{{ $w('list.count', ['n' => Display::number($n)]) }}@endif</p>
        @if ($n === 0)<p class="card text-gray-600">{{ $w($words === '' ? 'list.none' : 'list.none_found') }}</p>
        @else
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $guest)
                @php $r = GuestList::row($guest, false); @endphp
                <li class="px-4 py-3"><p class="flex justify-between gap-3"><span class="min-w-0 break-words font-medium">{{ $r['name'] }}@if ($guest->age_group === 'child') <span class="font-normal text-gray-600">({{ $w('options.age_group.child') }})</span>@endif</span><span class="shrink-0">{{ __('hotel_desk.rooms', ['rooms' => $r['room']]) }}</span></p>
                    <p class="text-sm text-gray-700">@if ($r['from'] !== ''){{ $w('stay.road_from', ['from' => $r['from']]) }} · @endif{{ $f('in') }}: {{ $r['in'] }} · {{ $f('out') }}: {{ $r['out'] }}</p>
                    <p class="text-sm text-gray-600">{{ $r['nationality'] }}@if ($r['paper'] !== '') · {{ $w('stay.saw', ['paper' => $r['paper']]) }}@endif @if ($guest->paper) · {{ __('hotel_papers.paper.kept') }}@endif @if ($guest->formWaits()) · <span class="text-amber-800">{{ $w('form_d.waits') }}</span>@endif</p>
                    @if ($stays)<a href="{{ route('panel.hotel_stays.show', $guest->stay_id) }}" class="btn-link !px-0 text-sm">{{ Display::digits((string) $guest->stay?->code()) }}</a>@endif</li>@endforeach</ul>
            <div class="mt-3">{{ $rows->links() }}</div>
        @endif
    @endif
</x-layouts.panel>
