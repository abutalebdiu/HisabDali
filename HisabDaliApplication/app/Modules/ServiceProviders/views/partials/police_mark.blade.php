{{-- M81.10 HisabDali saw a police clearance; the month is the one on the paper, never the paper itself. Needs $policeOn. Added by hand (batch 23). --}}
@php $month = App\Support\Display::digits($policeOn->locale(app()->getLocale())->translatedFormat('F Y')); @endphp
<span class="inline-flex items-center rounded-full bg-sky-50 px-1.5 py-0.5 align-middle text-xs font-medium text-sky-800" title="{{ __('service_provider_checks.mark.police_means', ['month' => $month]) }}">{{ __('service_provider_checks.mark.police', ['month' => $month]) }}</span>
