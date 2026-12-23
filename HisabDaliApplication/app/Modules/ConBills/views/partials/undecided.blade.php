{{-- M45.05 Said on every page of deductions until the accountant's answer is written down. Needs $decided. Added by hand (batch 28). --}}
@unless ($decided)
    <p class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('con_bills.deduction.undecided') }}
        @if (Route::has('panel.con_projects.settings'))@allowed('service.contractor.project.manage')<a href="{{ route('panel.con_projects.settings') }}#bill-rules" class="underline">{{ __('con_bills.deduction.to_settings') }}</a>@endallowed @endif</p>
@endunless
