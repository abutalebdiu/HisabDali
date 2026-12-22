{{-- The instalments of one plan with their state. Needs $rows; $plain for paper. Added by hand (batch 21). --}}
@php
    use App\Modules\Ledger\Support\Money;
    use App\Support\Display;
    $plain ??= false;
    $withInterest = array_sum(array_column($rows, 'interest')) > 0;
    $tone = ['paid' => 'bg-emerald-50 text-emerald-700', 'part' => 'bg-sky-50 text-sky-700', 'late' => 'bg-amber-100 text-amber-800', 'due_soon' => 'bg-sky-50 text-sky-700', 'upcoming' => 'bg-gray-100 text-gray-700'];
@endphp
@unless ($plain)
    <ul class="divide-y divide-gray-100 text-sm sm:hidden">
        @foreach ($rows as $row)
            <li class="flex items-start justify-between gap-2 py-2.5">
                <span><span class="block font-medium">{{ Display::number($row['no']) }}. {{ Display::date(\Carbon\CarbonImmutable::parse($row['due_on'])) }}</span>
                    @if ($withInterest)<span class="block text-xs text-gray-500">{{ __('instalments.show.principal') }} {{ Money::show($row['principal']) }} · {{ __('instalments.show.interest') }} {{ Money::show($row['interest']) }}</span>@endif
                    @if ($row['paid'] > 0 && $row['left'] > 0)<span class="block text-xs text-gray-500">{{ __('instalments.show.part_paid', ['amount' => Money::show($row['paid'])]) }}</span>@endif</span>
                <span class="text-right"><span class="block font-medium">{{ Money::show($row['amount']) }}</span><span class="rounded-full px-2 py-0.5 text-xs {{ $tone[$row['state']] }}">{{ __('instalments.states.'.$row['state']) }}</span></span>
            </li>
        @endforeach
    </ul>
@endunless
<div @class(['overflow-x-auto', 'hidden sm:block' => ! $plain])>
    <table class="table">
        <thead><tr><th>{{ __('instalments.show.no') }}</th><th>{{ __('instalments.show.due_on') }}</th>@if ($withInterest)<th class="text-right">{{ __('instalments.show.principal') }}</th><th class="text-right">{{ __('instalments.show.interest') }}</th>@endif<th class="text-right">{{ __('instalments.show.amount') }}</th><th>{{ __('instalments.show.state') }}</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td>{{ Display::number($row['no']) }}</td><td class="whitespace-nowrap">{{ Display::date(\Carbon\CarbonImmutable::parse($row['due_on'])) }}</td>
                    @if ($withInterest)<td class="text-right">{{ Money::show($row['principal']) }}</td><td class="text-right">{{ Money::show($row['interest']) }}</td>@endif
                    <td class="text-right font-medium">{{ Money::show($row['amount']) }}</td>
                    <td><span class="rounded-full px-2 py-0.5 text-xs {{ $tone[$row['state']] }}">{{ __('instalments.states.'.$row['state']) }}</span>@if ($row['paid'] > 0 && $row['left'] > 0) <span class="text-xs text-gray-500">{{ __('instalments.show.part_paid', ['amount' => Money::show($row['paid'])]) }}</span>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
