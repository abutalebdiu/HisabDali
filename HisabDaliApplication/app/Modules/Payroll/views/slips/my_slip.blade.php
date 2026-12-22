{{-- M79.07 One payslip of mine. Needs $line, $slip. Added by hand (batch 19). --}}
<x-layouts.panel :title="$slip['title']">
    <a href="{{ route('panel.my_payslips.index') }}" class="btn-link !px-0">← {{ __('payroll.slip.mine') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $slip['title'] }}</h1>
        <a href="{{ route('panel.my_payslips.print', $line) }}" class="btn-secondary">{{ __('payroll.slip.print') }}</a>
    </div>
    <section class="card max-w-3xl overflow-x-auto">@include('payroll::slips._slip')</section>
    <p class="help">{{ __('payroll.slip.wrong') }}</p>
</x-layouts.panel>
