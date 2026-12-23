{{-- M27.03 One entry on paper (A4). Needs $entry, $business and what the reckoner needs. Added by hand (batch 25). --}}
@php use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => $entry->name(), 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.farm_knowledge.show', $entry) }}" class="btn-link !px-0">← {{ $entry->name() }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('farm_knowledge.panel.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><h1 class="text-lg font-semibold">{{ $entry->name() }}</h1><p class="text-sm">{{ $entry->kindLabel() }} · {{ $entry->forWhat() }} · {{ $business->name }} · {{ __('farm_knowledge.panel.printed', ['date' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        @include('farm_knowledge::partials.entry', ['entry' => $entry, 'dose' => true])
        @if ($reckon && $area !== null)@include('farm_knowledge::panel.reckoner', ['print' => true])@endif
    </main>
</body>
</html>
