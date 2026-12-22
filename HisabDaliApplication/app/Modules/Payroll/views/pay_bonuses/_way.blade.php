{{-- M79.08 How much a bonus is, in words. Needs $bonus. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
{{ $bonus->way === 'fixed' ? __('payroll.bonus.ways.fixed').': '.Money::show($bonus->value) : Display::number(rtrim(rtrim(Money::toTaka($bonus->value), '0'), '.')).__('payroll.bonus.ways.'.$bonus->way) }}
