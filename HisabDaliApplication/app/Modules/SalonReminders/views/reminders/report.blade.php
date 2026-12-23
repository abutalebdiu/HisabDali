{{-- M42.06 A month of reminders (/panel/salon_reminders/report?month=2026-12). Needs $rows, $sum, $open, $month, $today. Added by hand (batch 26). --}}
@php
    use App\Support\Display;
    $months = collect(range(0, 11))->mapWithKeys(fn ($i) => [($m = $today->startOfMonth()->subMonths($i))->format('Y-m') => Display::digits($m->format('m-Y'))])->all();
    $months += [$month => Display::digits(implode('-', array_reverse(explode('-', $month))))];
    $columns = ['sms', 'hand', 'parts', 'back'];
@endphp
<x-layouts.panel :title="__('salon_reminders.report.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('salon_reminders.report.title') }}</h1>
    @include('salon_reminders::partials.nav', ['at' => 'report'])
    <form method="GET" action="{{ route('panel.salon_reminders.report') }}" class="mb-4 flex items-end gap-2">
        <div><label for="month" class="label">{{ __('salon_reminders.report.month') }}</label><select id="month" name="month" class="input">@foreach ($months as $value => $label)<option value="{{ $value }}" @selected($value === $month)>{{ $label }}</option>@endforeach</select></div>
        <button type="submit" class="btn-secondary">{{ __('salon_reminders.report.show') }}</button>
    </form>
    @if ($rows === [])<p class="card text-gray-600">{{ __('salon_reminders.report.none') }}</p>
    @else
        <div class="card overflow-x-auto !p-0"><table class="w-full text-sm">
            <thead><tr class="border-b border-gray-200 text-left text-gray-600"><th scope="col" class="p-3">{{ __('salon_reminders.report.kind') }}</th>@foreach ($columns as $c)<th scope="col" class="p-3 text-right">{{ __('salon_reminders.report.'.$c) }}</th>@endforeach</tr></thead>
            <tbody>@foreach ($rows as $row)<tr class="border-b border-gray-100"><th scope="row" class="p-3 text-left font-normal">{{ __('salon_reminders.kinds.'.$row['kind']) }}</th>@foreach ($columns as $c)<td class="p-3 text-right">{{ Display::number($row[$c]) }}</td>@endforeach</tr>@endforeach</tbody>
            <tfoot><tr class="font-semibold"><th scope="row" class="p-3 text-left">{{ __('salon_reminders.report.total') }}</th>@foreach ($columns as $c)<td class="p-3 text-right">{{ Display::number($sum[$c]) }}</td>@endforeach</tr></tfoot>
        </table></div>
        <p class="mt-3 max-w-3xl text-xs text-gray-600">{{ __('salon_reminders.report.note') }}</p>
        @if ($open)<p class="mt-1 max-w-3xl text-xs text-gray-600">{{ __('salon_reminders.report.open') }}</p>@endif
    @endif
</x-layouts.panel>
