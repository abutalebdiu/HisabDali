{{-- M44.03 The pages of bookings. Needs $at (list, payments, groups, months, settings). Added by hand (batch 27). --}}
@php
    use App\Support\Access\Access;
    $links = array_filter(['list' => 'panel.travel_bookings.index', 'payments' => 'panel.travel_payments.index', 'groups' => 'panel.travel_bookings.report.groups', 'months' => 'panel.travel_bookings.report.months', 'settings' => Access::allows('service.travel.package.manage') ? 'panel.travel_bookings.settings' : null]);
@endphp
<nav class="mb-4 flex gap-2 overflow-x-auto pb-1 print:hidden" aria-label="{{ __('travel_bookings.title') }}">
    @foreach ($links as $key => $to)<a href="{{ route($to) }}" @class(['shrink-0 rounded-full border px-3 py-1.5 text-sm', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === $key, 'border-gray-200 text-gray-700 hover:border-gray-300' => $at !== $key]) @if ($at === $key) aria-current="page" @endif>{{ __('travel_bookings.nav.'.$key) }}</a>@endforeach
</nav>
