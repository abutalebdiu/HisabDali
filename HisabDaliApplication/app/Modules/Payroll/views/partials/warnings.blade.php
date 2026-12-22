{{-- M79.05 What to look at on a line. Needs $line. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\Payroll\Support\PayRuns; use App\Modules\Payroll\Support\Payslips; use App\Support\Display; @endphp
@foreach ((array) $line->warnings as $w)
    <p @class(['text-xs', 'text-amber-800' => in_array($w['key'], PayRuns::LOOK, true), 'text-gray-600' => ! in_array($w['key'], PayRuns::LOOK, true)])>{{ __('payroll.warnings.'.$w['key'], ['count' => Display::number($w['key'] === 'unnamed_leave' ? intdiv($w['count'], 2).($w['count'] % 2 ? '.5' : '') : ($w['count'] ?? 0)), 'amount' => Money::show((int) ($w['paisa'] ?? 0))]) }}</p>
@endforeach
