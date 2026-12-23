{{-- M79.10 Confirmed by whom, or not yet. Needs $salaryTaxYear. Added by hand (batch 26). --}}
@if ($salaryTaxYear->isConfirmed())<span class="text-emerald-800">{{ __('salary_tax.confirmed', ['name' => $salaryTaxYear->confirmed_by, 'day' => \App\Support\Display::date($salaryTaxYear->confirmed_on)]) }}</span>@else<span class="text-amber-800">{{ __('salary_tax.to_confirm') }}</span>@endif
