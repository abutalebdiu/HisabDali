{{-- M77.02 On the page of a patient: days and numbers of his bills and where the papers are; the tests only for who has bill.view. Needs $bills (PatientBills::of). Added by hand (batch 45). --}}
@php use App\Support\Display; @endphp
<section class="card"><h2 class="font-semibold">{{ __('diag_patients.visits') }}</h2>
    @if ($bills === [])<p class="text-sm text-gray-600">{{ __('diag_patients.no_visits') }}</p>
    @else<ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($bills as $row)<li class="flex justify-between gap-3 py-1.5"><span>@if ($row['to'])<a href="{{ $row['to'] }}" class="btn-link !px-0">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif · {{ Display::date($row['day']) }}@if ($row['tests'])<span class="block text-gray-600">{{ implode(', ', $row['tests']) }}</span>@endif</span><span class="shrink-0 text-gray-600">{{ __('diag_ready.papers.'.$row['papers']) }}</span></li>@endforeach</ul>@endif</section>
