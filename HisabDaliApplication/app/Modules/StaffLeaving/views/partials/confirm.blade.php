{{-- M79.11 Nobody has checked the rules, or who did. Needs $confirmed. Added by hand (batch 26). --}}
@php $rules = \App\Modules\StaffLeaving\Support\LeavingSettings::of(\App\Support\Access\CurrentBusiness::get()); @endphp
@if ($confirmed)<p class="mb-4 text-xs text-gray-600">{{ __('staff_leaving.confirmed', ['name' => $rules['confirmed_by'], 'day' => \App\Support\Display::date(\Illuminate\Support\Carbon::parse($rules['confirmed_on']))]) }}</p>
@else<p class="mb-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('staff_leaving.not_confirmed') }}</p>@endif
