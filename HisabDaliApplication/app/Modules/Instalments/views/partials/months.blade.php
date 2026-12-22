{{-- What is to pay and to come in each of the next months. Needs $sums and $seesLoans. Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $monthName = fn (string $m) => Display::digits(\Carbon\CarbonImmutable::parse($m.'-01')->locale(app()->getLocale())->translatedFormat('F Y'));
@endphp
<section class="card text-sm" aria-labelledby="months-title">
    <h2 id="months-title" class="mb-2 font-semibold">{{ __('instalments.sums.title') }}</h2>
    <table class="w-full">
        <thead><tr class="border-b border-gray-200 text-left text-gray-500"><th class="py-1.5 font-normal">{{ __('instalments.sums.month') }}</th><th class="py-1.5 text-right font-normal">{{ __('instalments.sums.pay') }}</th>@if ($seesLoans)<th class="py-1.5 text-right font-normal">{{ __('instalments.sums.get') }}</th>@endif</tr></thead>
        <tbody>
            @foreach ($sums['months'] as $month => $sum)
                <tr class="border-b border-gray-100 last:border-0"><td class="py-1.5">{{ $monthName($month) }}</td><td class="py-1.5 text-right">{{ $sum['pay'] ? Money::show($sum['pay']) : '' }}</td>@if ($seesLoans)<td class="py-1.5 text-right">{{ $sum['get'] ? Money::show($sum['get']) : '' }}</td>@endif</tr>
            @endforeach
        </tbody>
    </table>
    @if ($sums['late']['n'] > 0)<p class="help">{{ __('instalments.sums.help') }}</p>@endif
</section>
