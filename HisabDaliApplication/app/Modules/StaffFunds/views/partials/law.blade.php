{{-- M79.10 Whether anybody of the trade has confirmed the rules. Needs $part and $set (FundSettings::of). Added by hand (batch 26). --}}
@if ($set[$part.'_by'] && $set[$part.'_day'])<p class="mb-3 text-sm text-gray-600">{{ __('staff_funds.law_checked', ['name' => $set[$part.'_by'], 'day' => \App\Support\Display::date(\Illuminate\Support\Carbon::parse($set[$part.'_day']))]) }}</p>
@else<p class="card mb-3 !mt-0 border-amber-300 bg-amber-50 text-sm text-amber-900">{{ __('staff_funds.law_open') }}</p>@endif
