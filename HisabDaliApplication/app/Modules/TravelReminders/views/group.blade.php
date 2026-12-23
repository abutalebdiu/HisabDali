{{-- M44.06 What is still missing for whom in one group, to call from or to print. Needs $group, $rows (Ahead::missing), $people, $call. Added by hand (batch 28). --}}
@php use App\Modules\TravelReminders\Support\Gather; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('travel_reminders.missing.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travel_reminders.index') }}" class="btn-link !px-0">← {{ __('travel_reminders.title') }}</a></p>
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_reminders.missing.title') }}</h1><p class="text-sm text-gray-700">{{ $group->label() }}</p><p class="text-sm text-gray-600">{{ __('travel_reminders.gather') }}: {{ Gather::text($group) ?? __('travel_reminders.not_written') }}@if (! Gather::known($group) && ! $group->isOver() && Access::allows('service.travel.package.manage')) <a href="{{ route('panel.travel_packages.groups.edit', $group) }}#gather" class="underline">{{ __('travel_reminders.write_gather') }}</a>@endif</p></div>
        @if ($rows !== [])<a href="{{ route('panel.travel_reminders.group', ['travelGroup' => $group, 'print' => 1]) }}" class="btn-secondary">{{ __('travel_reminders.missing.print') }}</a>@endif
    </div>
    @if ($rows === [])<p class="card text-gray-600">{{ __('travel_reminders.missing.none') }}</p>
    @else
        <p class="mb-3 text-sm text-gray-600">{{ __('travel_reminders.missing.count', ['n' => Display::number($people)]) }} {{ __('travel_reminders.missing.help') }}</p>
        <ul class="space-y-3">
            @foreach ($rows as $item)
                @php $booking = $item['booking']; @endphp
                <li class="card !p-4">
                    <div class="flex items-start justify-between gap-3"><p class="min-w-0"><a href="{{ route('panel.travel_bookings.show', $booking) }}" class="font-medium hover:underline">{{ $booking->party?->name }}</a><span class="block text-xs text-gray-600">{{ Display::digits($booking->number()) }}</span></p>
                        @if ($call && $booking->party?->mobile)<a href="tel:{{ $booking->party->mobile }}" class="btn-primary shrink-0">{{ __('travel_reminders.call') }}</a>@endif</div>
                    <ul class="mt-2 divide-y divide-gray-100 border-t border-gray-100 text-sm">
                        @foreach ($item['rows'] as $row)<li class="py-2">@if ($row['traveller'])<a href="{{ route('panel.travellers.show', $row['traveller']) }}" class="hover:underline">{{ $row['name'] }}</a>@else{{ $row['name'] ?? __('travel_reminders.unnamed') }}@endif @foreach ($row['lacking'] as $paper)<span class="block text-amber-800">{{ $paper['text'] }}</span>@endforeach</li>@endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
