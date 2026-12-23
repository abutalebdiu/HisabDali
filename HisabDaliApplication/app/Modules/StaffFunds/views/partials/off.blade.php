{{-- M79.10 The part is off. Added by hand (batch 26). --}}
<p class="card mb-4 text-sm text-gray-700">{{ __('staff_funds.off_help') }} @allowed('hr.fund.manage')<a href="{{ route('panel.staff_funds.settings', ['part' => $part]) }}" class="btn-link !px-0">{{ __('staff_funds.to_settings') }}</a>@endallowed</p>
