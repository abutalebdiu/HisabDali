{{-- M38.05 The same on paper (A4, lying). Added by hand (batch 22). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => __('daily_backdated.title').' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 text-sm print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.daily_backdated.index', array_filter(['from' => $from, 'to' => $to, 'by' => $by])) }}" class="btn-link !px-0">← {{ __('daily_backdated.title') }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('daily_backdated.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p>{{ __('daily_backdated.title') }}: {{ Display::date(Carbon::parse($from)) }} – {{ Display::date(Carbon::parse($to)) }}@if ($by) · {{ $people[$by] }}@endif · {{ __('daily_arrears.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p>
            <p>@foreach ($sums as $kind => $s){{ __('daily_backdated.kinds.'.$kind) }}: {{ Money::show($s['paisa']) }} ({{ __('daily_backdated.count', ['count' => Display::number($s['count'])]) }})@if (! $loop->last), @endif @endforeach</p></header>
        @if ($sums === [])<p>{{ __('daily_backdated.none') }}</p>@else @include('daily_deposits::backdated._table', ['links' => false]) @endif
    </main>
</body>
</html>
