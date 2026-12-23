{{-- M44.01 The list of who travels on paper (A4, landscape). Needs $business, $group, $rows, $whole. Added by hand (batch 27). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('travel_packages.list.title').' · '.$group->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-6xl p-4 text-sm print:max-w-none print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.travel_packages.groups.people', $group) }}" class="btn-link !px-0">← {{ __('travel_packages.list.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('travel_packages.list.print') }}</button></div>
        <header class="mb-3 border-b-2 border-gray-800 pb-2"><p class="text-lg font-bold">{{ $business->name }}</p><p>{{ __('travel_packages.list.title') }}: {{ $group->name }} ({{ Display::digits($group->number()) }}), {{ $group->daysText() }}</p></header>
        <table class="w-full border-collapse">
            <thead><tr class="text-left">@foreach (['no', 'name', 'name_bn', 'passport', 'until', 'age', 'price', 'party', 'booking'] as $key)<th class="border border-gray-400 px-2 py-1">{{ __('travel_packages.list.'.$key) }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($rows as $i => $row)
                    <tr>@foreach ([Display::number($i + 1), $row['name'] ?? __('travel_packages.list.unnamed'), $row['name_bn'], $row['passport'], $row['until'], $row['age'], $row['price'], $row['party'], Display::digits($row['booking']).($row['waiting'] ? ' ('.__('travel_packages.waiting').')' : '')] as $cell)<td class="border border-gray-400 px-2 py-1">{{ $cell }}</td>@endforeach</tr>
                @empty<tr><td colspan="9" class="border border-gray-400 px-2 py-2">{{ __('travel_packages.list.none') }}</td></tr>@endforelse
            </tbody>
        </table>
    </main>
</body>
</html>
