{{-- M44.06 What is still missing in a group, on paper (A4), with room to tick. No mobile and no number of a paper on it. Needs $business, $group, $rows. Added by hand (batch 28). --}}
@php use App\Modules\TravelReminders\Support\Gather; use App\Support\Display; $n = 0; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('travel_reminders.missing.title').' · '.$group->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-4xl p-4 text-sm print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.travel_reminders.group', $group) }}" class="btn-link !px-0">← {{ __('travel_reminders.missing.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('travel_reminders.missing.print') }}</button></div>
        <header class="mb-3 border-b-2 border-gray-800 pb-2"><p class="text-lg font-bold">{{ $business->name }}</p><p>{{ __('travel_reminders.missing.title') }}: {{ $group->name }} ({{ Display::digits($group->number()) }}), {{ $group->daysText() }}</p>@if (Gather::text($group))<p>{{ __('travel_reminders.gather') }}: {{ Gather::text($group) }}</p>@endif</header>
        <table class="w-full border-collapse">
            <thead><tr class="text-left">@foreach (['no', 'name', 'party', 'what', 'got'] as $key)<th class="border border-gray-400 px-2 py-1">{{ __('travel_reminders.missing.columns.'.$key) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($rows as $item)
                    @foreach ($item['rows'] as $row)<tr class="align-top"><td class="border border-gray-400 px-2 py-1">{{ Display::number(++$n) }}</td><td class="border border-gray-400 px-2 py-1">{{ $row['name'] ?? __('travel_reminders.unnamed') }}</td><td class="border border-gray-400 px-2 py-1">{{ $item['booking']->party?->name }}<br>{{ Display::digits($item['booking']->number()) }}</td><td class="border border-gray-400 px-2 py-1">@foreach ($row['lacking'] as $paper){{ $paper['text'] }}@unless ($loop->last)<br>@endunless @endforeach</td><td class="w-16 border border-gray-400 px-2 py-1"></td></tr>@endforeach
                @empty<tr><td colspan="5" class="border border-gray-400 px-2 py-2">{{ __('travel_reminders.missing.none') }}</td></tr>@endforelse
            </tbody>
        </table>
    </main>
</body>
</html>
