{{-- M42.02 A day on paper (A4). Needs $business, $day, $people, $staff (one person's part, or null), $mobiles, $visits. Added by hand (batch 26). --}}
@php
    use App\Modules\Appointments\Support\VisitWords; use App\Support\Display;
    $link = fn (array $q) => route('panel.appointments.print', array_filter($q + ['day' => $day, 'staff' => $staff?->getKey(), 'mobiles' => $mobiles ? 1 : null]));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('appointments.print.title').' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-3xl p-4 text-sm print:p-0">
        <div class="mb-3 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.appointments.index', ['day' => $day]) }}" class="btn-link !px-0">← {{ __('appointments.back_to_day') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('appointments.print.button') }}</button></div>
        <p class="mb-4 flex flex-wrap gap-2 print:hidden"><a href="{{ $link(['staff' => '']) }}" class="btn-secondary">{{ __('appointments.print.everybody') }}</a>@foreach ($people as $person)<a href="{{ $link(['staff' => $person->getKey()]) }}" class="btn-secondary">{{ $person->name }}</a>@endforeach<a href="{{ $link(['mobiles' => $mobiles ? '' : 1]) }}" class="btn-secondary">{{ __('appointments.print.'.($mobiles ? 'mobiles_off' : 'mobiles_on')) }}</a></p>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('appointments.print.title') }}: {{ VisitWords::day($day) }}@if ($staff) · {{ $staff->name }}@endif · {{ __('appointments.print.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @if ($visits->isEmpty())
            <p>{{ __('appointments.print.empty') }}</p>
        @else
            <table class="w-full border-collapse">
                <thead><tr class="border-b border-gray-400 text-left">@foreach (['time', 'customer', 'work', 'state', 'note'] as $col)<th class="py-1 pr-2">{{ __('appointments.print.'.$col) }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($visits as $visit)
                        <tr class="border-b border-gray-200 align-top"><td class="whitespace-nowrap py-1 pr-2">{{ VisitWords::time($visit->starts_at) }} – {{ VisitWords::time($visit->ends_at) }}</td><td class="py-1 pr-2">{{ $visit->name() }}@if ($visit->serial !== null) ({{ Display::number($visit->serial) }})@endif @if ($mobiles && $visit->mobile)<br>{{ Display::digits($visit->mobile) }}@endif</td><td class="py-1 pr-2">{{ VisitWords::lines($visit) }}</td><td class="py-1 pr-2">{{ VisitWords::state($visit->state) }}</td><td class="py-1">{{ $visit->note }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </main>
</body>
</html>
