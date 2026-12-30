{{-- M80.02 Where an ad stands, as a small mark. Needs $ad. Added by hand (batch 19). --}}
@php $tone = ['draft' => 'bg-gray-100 text-gray-700', 'review' => 'bg-sky-50 text-sky-800', 'fix' => 'bg-amber-50 text-amber-800', 'live' => 'bg-emerald-50 text-emerald-700', 'rejected' => 'bg-red-50 text-red-700'][$ad->state] ?? 'bg-gray-100 text-gray-700'; @endphp
<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ __('classifieds.states.'.$ad->state) }}</span> @include('safe_deals::partials.reserved')
