{{-- M44.01 Who travels with a group. Needs $group, $rows, $whole, $mayExport. Added by hand (batch 27). --}}
@php use App\Support\Display; $q = $whole ? ['whole' => 1] : []; @endphp
<x-layouts.panel :title="__('travel_packages.list.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travel_packages.groups.show', $group) }}" class="btn-link !px-0">← {{ $group->name }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_packages.list.title') }}</h1><p class="text-sm text-gray-600">{{ $group->label() }} · {{ __('travel_packages.list.people', ['n' => Display::number(count($rows))]) }}</p></div>
        <div class="flex flex-wrap gap-2"><a href="{{ route('panel.travel_packages.groups.people', ['travelGroup' => $group, 'print' => 1] + $q) }}" class="btn-secondary">{{ __('travel_packages.list.print') }}</a>
            @if ($mayExport)<a href="{{ route('panel.travel_packages.groups.people', ['travelGroup' => $group, 'export' => 'xlsx'] + $q) }}" class="btn-secondary">{{ __('travel_packages.list.excel') }}</a>@endif</div>
    </div>
    @allowed('service.travel.traveller.reveal')
        <p class="mb-3 text-sm text-gray-600"><a href="{{ route('panel.travel_packages.groups.people', ['travelGroup' => $group] + ($whole ? [] : ['whole' => 1])) }}" class="font-medium underline">{{ __('travel_packages.list.'.($whole ? 'last4' : 'whole')) }}</a>. {{ __('travel_packages.list.whole_help') }}</p>
    @endallowed
    @if ($rows === [])<p class="card text-gray-600">{{ __('travel_packages.list.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">
            @foreach ($rows as $i => $row)
                <li class="flex items-start justify-between gap-3 px-4 py-3">
                    <div class="min-w-0">
                        <p class="font-medium">{{ Display::number($i + 1) }}. @if ($row['traveller'])<a href="{{ route('panel.travellers.show', $row['traveller']) }}" class="text-emerald-800 hover:underline">{{ $row['name'] }}</a>@else{{ $row['name'] ?? __('travel_packages.list.unnamed') }}@endif @if ($row['name_bn'])<span class="font-normal text-gray-600">{{ $row['name_bn'] }}</span>@endif</p>
                        <p class="text-gray-700">{{ $row['price'] }} · {{ $row['age'] }}</p>
                        @if ($row['passport'])<p class="text-gray-700">{{ __('travel_packages.list.passport') }}: {{ $row['passport'] }}@if ($row['until']), {{ __('travel_packages.list.until') }} {{ $row['until'] }}@endif</p>@endif
                        @foreach ($row['lacking'] as $paper)<p class="text-xs text-amber-800">{{ $paper['text'] }}</p>@endforeach
                    </div>
                    <p class="shrink-0 text-right text-xs text-gray-600">{{ $row['party'] }}<br>{{ Display::digits($row['booking']) }}@if ($row['waiting'])<br><span class="text-amber-800">{{ __('travel_packages.waiting') }}</span>@endif</p>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
