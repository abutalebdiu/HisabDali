{{-- M84.03 The pages of the money of a garage beside each other. Needs $at (bills, outside, report). Added by hand (batch 47). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['bills' => ['garage_bills.index', 'bill.record'], 'outside' => ['garage_outside.index', 'bill.record'], 'report' => ['garage_report.index', 'report.view']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('garage_bills.nav.label') }}">
    @foreach ($tabs as $key => [$route, $right])
        @if (Access::allows('service.garage.'.$right))<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('garage_bills.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
