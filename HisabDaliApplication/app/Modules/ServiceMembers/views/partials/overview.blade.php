{{-- M81.16 One line on the fee overview (/admin/billing): what came in for memberships of services this month; nothing while there never was one. Needs $sums (MemberOrders::overview). Added by hand (batch 48). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.service_member.view'); @endphp
@if ($sums['count'] + $sums['waiting'] + $sums['back'] > 0 || $sums['back_paisa'] > 0)
<section class="card mb-4 flex flex-wrap items-center justify-between gap-3 text-sm">
    <div>
        <h2 class="font-semibold">{{ __('service_members.overview.title') }}</h2>
        <p class="text-gray-600">{{ __('service_members.overview.line', ['count' => Display::number($sums['count'])]) }}@if ($sums['back_paisa'] > 0) · {{ __('service_members.overview.back_sum', ['amount' => Money::show($sums['back_paisa'])]) }}@endif</p>
    </div>
    <p class="text-lg font-bold text-gray-900">{{ Money::show($sums['paisa']) }}</p>
    @if ($may)
        <p class="flex flex-wrap gap-2">
            <a href="{{ route('admin.service_members.index') }}" @class(['rounded-full px-3 py-1 ring-1 ring-inset', 'bg-amber-50 text-amber-900 ring-amber-200' => $sums['waiting'] > 0, 'bg-white text-gray-600 ring-gray-200' => $sums['waiting'] === 0])>{{ __('service_members.overview.waiting', ['count' => Display::number($sums['waiting'])]) }}</a>
            @if ($sums['back'] > 0)<a href="{{ route('admin.service_members.index', ['show' => 'back']) }}" class="rounded-full bg-rose-50 px-3 py-1 text-rose-800 ring-1 ring-inset ring-rose-200">{{ __('service_members.overview.back', ['count' => Display::number($sums['back'])]) }}</a>@endif
        </p>
    @endif
</section>
@endif
