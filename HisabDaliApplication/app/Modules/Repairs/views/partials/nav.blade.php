{{-- M63.03 The pages of the repairs beside each other. Needs $at (tickets, work, sms, faults, report, settings). Added by hand (batch 38). --}}
@php
    use App\Support\Access\Access;
    $tabs = ['tickets' => ['repairs.index', 'repair.view'], 'work' => ['repair_work.index', 'repair.work'], 'sms' => ['repair_sms.index', 'repair.view'], 'faults' => ['repair_faults.index', 'repair.view'], 'report' => ['repairs.report', 'repair.view'], 'settings' => ['repairs.settings', 'repair.manage']];
@endphp
<nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('repairs.nav.label') }}">
    @foreach ($tabs as $key => [$route, $right])
        @if (Access::allows('commerce.phone_shop.'.$right))<a href="{{ route('panel.'.$route) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 text-emerald-800 font-medium' => $key === $at, 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50' => $key !== $at])>{{ __('repairs.nav.'.$key) }}</a>@endif
    @endforeach
</nav>
