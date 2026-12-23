{{-- M79.10 On the page of one employee in a salary sheet (Payroll): how the tax was worked out, the provident fund, and the tax by hand. Needs $run, $line, $edit. Only with hr.fund.view. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\StaffFunds\Support\LineKept; use App\Support\Access\Access;
    $kept = $run->kind === 'salary' && Access::allows('hr.fund.view') ? LineKept::of($run, $line) : null;
@endphp
@if ($kept)
    <section class="card" aria-labelledby="kept-title">
        <h2 id="kept-title" class="mb-2 font-semibold">{{ __('salary_tax.kept_title') }}</h2>
        @if ($kept['pf_own'] + $kept['pf_business'] > 0)<p class="mb-2 text-sm">{{ __('salary_tax.pf_line', ['own' => Money::show($kept['pf_own']), 'business' => Money::show($kept['pf_business'])]) }}</p>@endif
        @if ($kept['taxed'])
            <p class="text-sm">{{ __('salary_tax.month_tax') }}: <span class="font-semibold">{{ Money::show($kept['tax']) }}</span> @if ($kept['typed'] !== null)<span class="text-gray-600">{{ __('salary_tax.month_typed', ['reason' => $kept['typed']]) }}</span>@endif</p>
            @unless ($kept['confirmed'])<p class="mt-1 text-xs text-amber-800">{{ __('salary_tax.rates_open') }}</p>@endunless
            @if ($kept['sums'])<details class="mt-2"><summary class="btn-link cursor-pointer !px-0">{{ __('salary_tax.sum.title') }}</summary>@include('staff_funds::partials.sums', ['sums' => $kept['sums']])</details>@endif
            @if ($edit && Access::allows('hr.fund.manage'))
                <form method="POST" action="{{ route('panel.staff_funds.tax.month', [$run, $line]) }}" class="mt-3 border-t border-gray-100 pt-3" novalidate>@csrf @method('PUT')
                    <h3 class="mb-2 text-sm font-semibold">{{ __('salary_tax.month_change') }}</h3>
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="tax" :label="__('salary_tax.month_tax')" :value="Money::toTaka($kept['tax'])" /><x-form.text name="tax_reason" :label="__('staff_funds.fields.reason')" maxlength="200" /></div>
                    <p class="help">{{ __('salary_tax.month_help') }}</p>
                    <div class="mt-2 flex flex-wrap gap-2"><button type="submit" class="btn-secondary">{{ __('salary_tax.month_change') }}</button>@if ($kept['typed'] !== null)<button type="submit" name="again" value="1" class="btn-link">{{ __('salary_tax.month_again') }}</button>@endif</div>
                </form>
            @endif
        @endif
    </section>
@endif
