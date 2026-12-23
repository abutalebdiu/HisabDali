{{-- M81.11 A month of services on paper (A4). Needs $business, $month, $figures, $services, $owed, $balance, $online. Added by hand (batch 23). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $name = Display::digits($month->locale(app()->getLocale())->translatedFormat('F Y'));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('service_books.title').' · '.$name.' · '.$business->name, 'landscape' => false])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="mx-auto max-w-2xl p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.service_money.index', ['month' => $month->format('Y-m')]) }}" class="btn-link !px-0">← {{ __('service_books.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('service_books.money.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('service_books.money.month_title', ['month' => $name]) }} · {{ __('service_books.money.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        <p class="mb-2">{{ __('service_books.money.jobs') }}: {{ Display::number($figures['jobs']) }} · {{ __('service_books.money.taken') }}: {{ Money::show($figures['taken_all']) }}</p>
        @include('service_books::partials.figures')
        @if ($services->isNotEmpty())<h2 class="mt-5 font-semibold">{{ __('service_books.money.by_service') }}</h2>@include('service_books::partials.services')@endif
        @if ($owed['count'] > 0)<h2 class="mt-5 font-semibold">{{ __('service_books.money.owed_title') }}: {{ Money::show($owed['paisa']) }}</h2>@include('service_books::partials.owed', ['links' => false])@endif
        <p class="mt-5">{{ __('service_books.money.balance.'.($balance > 0 ? 'due' : ($balance < 0 ? 'ahead' : 'none')), ['amount' => Money::show($balance)]) }}</p>
    </main>
</body>
</html>
