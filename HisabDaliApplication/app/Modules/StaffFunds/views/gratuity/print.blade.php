{{-- M79.10 Gratuity of everybody on paper (A4). Added by hand (batch 26). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('staff_funds.gratuity.title').' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.staff_funds.gratuity.index', ['day' => $day]) }}" class="btn-link !px-0">← {{ __('staff_funds.gratuity.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('staff_funds.pf.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('staff_funds.gratuity.title') }} · {{ Display::date(Carbon::parse($day)) }}</p></header>
        @include('staff_funds::gratuity._table', ['pick' => false])
        <p class="mt-2 text-xs text-gray-600">{{ __('staff_funds.help.daily') }}</p>
    </main>
</body>
</html>
