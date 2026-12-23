{{-- M79.05 The sheet on paper (A4, lying) with a place to sign for each. Needs $run, $lines, $business. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>@include('hr::attendance._paper', ['title' => $run->title().' · '.$business->name, 'landscape' => true])</head>
<body class="bg-white text-gray-900 antialiased" style="font-family: 'Noto Sans Bengali', sans-serif">
    <main class="p-4 print:p-0">
        <div class="mb-4 flex items-center justify-between gap-3 print:hidden"><a href="{{ route('panel.payroll.show', $run) }}" class="btn-link !px-0">← {{ $run->title() }}</a><button type="button" class="btn-primary" onclick="window.print()">{{ __('payroll.run.print') }}</button></div>
        <header class="mb-3 border-b border-gray-300 pb-2"><p class="text-lg font-semibold">{{ $business->name }}</p><p class="text-sm">{{ $run->title() }} · {{ __('payroll.states.'.$run->state) }} · {{ __('hr_attendance.printed', ['day' => Display::date(now('Asia/Dhaka'))]) }}</p></header>
        <table class="table">
            <thead><tr><th>{{ __('payroll.sheet.number') }}</th><th>{{ __('payroll.sheet.name') }}</th><th>{{ __('payroll.sheet.post') }}</th><th class="text-right">{{ __('payroll.sheet.gross') }}</th><th class="text-right">{{ __('payroll.sheet.cut') }}</th>@if ($run->kept_paisa)<th class="text-right">{{ __('payroll.sheet.kept') }}</th>@endif<th class="text-right">{{ __('payroll.sheet.advance') }}</th><th class="text-right">{{ __('payroll.sheet.net') }}</th><th class="w-40">{{ __('payroll.sheet.sign') }}</th></tr></thead>
            <tbody>
                @foreach ($lines as $line)<tr><td>{{ Display::digits($line->number) }}</td><td>{{ $line->name }}</td><td>{{ $line->post }}</td><td class="text-right">{{ Money::show($line->gross_paisa) }}</td><td class="text-right">{{ Money::show($line->cut_paisa) }}</td>@if ($run->kept_paisa)<td class="text-right">{{ Money::show($line->kept_paisa) }}</td>@endif<td class="text-right">{{ Money::show($line->advance_paisa) }}</td><td class="text-right font-medium">{{ Money::show($line->net_paisa) }}</td><td class="h-10"></td></tr>@endforeach
                <tr class="font-semibold"><td colspan="3">{{ __('payroll.sheet.total') }}</td><td class="text-right">{{ Money::show($run->gross_paisa) }}</td><td class="text-right">{{ Money::show($run->cut_paisa) }}</td>@if ($run->kept_paisa)<td class="text-right">{{ Money::show($run->kept_paisa) }}</td>@endif<td class="text-right">{{ Money::show($run->advance_paisa) }}</td><td class="text-right">{{ Money::show($run->net_paisa) }}</td><td></td></tr>
            </tbody>
        </table>
    </main>
</body>
</html>
