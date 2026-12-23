{{-- M79.10 Tax on salary of everybody (/panel/staff_funds/tax?year=). Needs $on, $year, $years, $month, $rules, $kept, $rows, $more. Added by hand (batch 26). --}}
@php use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Support\Display; $c = fn (string $k) => __('salary_tax.columns.'.$k); @endphp
<x-layouts.panel :title="__('salary_tax.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('salary_tax.title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ __('salary_tax.intro') }}</p>
    @include('staff_funds::partials.nav', ['at' => 'tax'])
    @unless ($on)@include('staff_funds::partials.off', ['part' => 'tax'])@endunless
    <form method="GET" action="{{ route('panel.staff_funds.tax.index') }}" class="mb-4 flex flex-wrap items-end gap-2"><div><label for="year" class="label">{{ __('salary_tax.year') }}</label><select id="year" name="year" class="input">@foreach ($years as $y)<option value="{{ $y }}" @selected($y === $year)>{{ Display::digits($y) }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('salary_tax.show') }}</button></form>
    @if (! $rules)<p class="card mb-4 text-sm text-amber-900">{{ __('salary_tax.no_year') }}</p>@elseif (! $rules->isConfirmed())<p class="card mb-4 border-amber-300 bg-amber-50 text-sm text-amber-900">{{ __('salary_tax.rates_open') }}</p>@endif
    @if ($rows)<p class="mb-2 text-sm text-gray-600">{{ __('salary_tax.month', ['month' => MonthClose::label($month)]) }} · {{ __('salary_tax.guess') }}</p>@endif
    @if ($rows === [] && $more->isEmpty())<p class="card text-gray-600">{{ __('salary_tax.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('staff_funds.columns.name') }}</th><th class="text-right">{{ $c('income') }}</th><th class="text-right">{{ $c('tax') }}</th><th class="text-right">{{ $c('kept') }}</th><th class="text-right">{{ $c('month') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($rows as $id => $row)
                    @php $s = $row['sums']; $isOn = (bool) $row['card']?->is_on; @endphp
                    <tr @class(['text-gray-500' => ! $isOn])>
                        <td><a href="{{ route('panel.staff_funds.tax.show', $row['employee']) }}" class="font-medium text-emerald-700 hover:underline">{{ $row['employee']->displayName() }}</a><span class="block text-xs text-gray-500">{{ Display::digits($row['employee']->number) }} · {{ __('salary_tax.'.($row['card'] === null ? 'no_card' : ($isOn ? 'card_on' : 'card_off'))) }}</span></td>
                        <td class="whitespace-nowrap text-right">{{ $s ? Money::show($s['income']) : '—' }}</td><td class="whitespace-nowrap text-right">{{ $s ? Money::show($s['tax']) : '—' }}</td><td class="whitespace-nowrap text-right">{{ Money::show((int) ($kept[$id]->tax ?? 0)) }}</td><td class="whitespace-nowrap text-right font-medium">{{ $s && $isOn ? Money::show($s['month']) : '—' }}</td>
                        <td class="text-right"><a href="{{ route('panel.staff_funds.tax.certificate', [$row['employee'], 'year' => $year]) }}" class="btn-link">{{ __('salary_tax.certificate.open') }}</a></td>
                    </tr>
                @endforeach
                @foreach ($more as $employee)
                    <tr><td><a href="{{ route('panel.staff_funds.tax.show', $employee) }}" class="font-medium text-emerald-700 hover:underline">{{ $employee->displayName() }}</a><span class="block text-xs text-gray-500">{{ Display::digits($employee->number) }}</span></td><td class="whitespace-nowrap text-right">{{ Money::show((int) $kept[$employee->id]->pay) }}</td><td class="text-right">—</td><td class="whitespace-nowrap text-right">{{ Money::show((int) $kept[$employee->id]->tax) }}</td><td class="text-right">—</td>
                        <td class="text-right"><a href="{{ route('panel.staff_funds.tax.certificate', [$employee, 'year' => $year]) }}" class="btn-link">{{ __('salary_tax.certificate.open') }}</a></td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</x-layouts.panel>
